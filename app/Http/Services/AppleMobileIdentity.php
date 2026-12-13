<?php

namespace App\Http\Services;

use App\Http\Traits\ResponsesTrait;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\User as SocialiteUser;

class AppleMobileIdentity
{
    use ResponsesTrait;

    public static function audiences(): array
    {
        $configured = config('services.apple.mobile_client_ids', []);
        $audiences = is_array($configured) ? $configured : [];
        $serviceId = config('services.apple.client_id');
        if (is_string($serviceId) && trim($serviceId) !== '') {
            $audiences[] = trim($serviceId);
        }

        return array_values(array_unique(array_filter($audiences, static fn ($value) =>
            is_string($value) && trim($value) !== ''
        )));
    }

    public function verify($token): SocialiteUser
    {
        if (!is_string($token) || trim($token) === '' || strlen($token) > 16384
            || substr_count($token, '.') !== 2 || self::audiences() === []) {
            $this->reject();
        }

        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)
                ->get('https://appleid.apple.com/auth/keys');
            if (!$response->successful()) {
                $this->unavailable();
            }

            $keySet = $response->json();
            if (!is_array($keySet) || !is_array($keySet['keys'] ?? null)) {
                $this->unavailable();
            }

            // Apple signs native identity tokens with its published RS256 keys.
            $keySet['keys'] = array_values(array_filter($keySet['keys'], static fn ($key) =>
                is_array($key) && ($key['kty'] ?? null) === 'RSA' && ($key['alg'] ?? null) === 'RS256'
            ));
            if ($keySet['keys'] === []) {
                $this->unavailable();
            }

            $claims = (array) JWT::decode($token, JWK::parseKeySet($keySet));
        } catch (HttpResponseException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            // Never disclose upstream errors, identity tokens or provider keys.
            $this->reject();
        }

        $audienceClaim = $claims['aud'] ?? null;
        $tokenAudiences = is_array($audienceClaim) ? $audienceClaim : [$audienceClaim];
        $audienceMatches = count(array_intersect(self::audiences(), $tokenAudiences)) > 0;
        $email = $claims['email'] ?? null;
        $emailVerified = in_array($claims['email_verified'] ?? null, [true, 1, '1', 'true'], true);

        if (($claims['iss'] ?? null) !== 'https://appleid.apple.com'
            || !$audienceMatches
            || !is_numeric($claims['exp'] ?? null) || (int) $claims['exp'] <= time()
            || !is_string($claims['sub'] ?? null) || trim($claims['sub']) === ''
            || ($email !== null && $email !== '' && (
                !is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$emailVerified
            ))) {
            $this->reject();
        }

        return (new SocialiteUser())->setRaw($claims)->map([
            'id' => $claims['sub'],
            'email' => is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null,
            'name' => null,
        ]);
    }

    private function reject(): never
    {
        throw new HttpResponseException($this->apiResponse(null, false, __('auth.failed'), 422));
    }

    private function unavailable(): never
    {
        throw new HttpResponseException($this->apiResponse(null, false, __('auth.social_provider_unavailable'), 503));
    }
}
