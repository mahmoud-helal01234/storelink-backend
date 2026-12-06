<?php

namespace App\Http\Services;

use App\Http\Traits\ResponsesTrait;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\User;

class GoogleMobileIdentity
{
    use ResponsesTrait;

    // Production preserves its older local config files; the mobile audience
    // must still match the public OAuth web client used by both apps.
    public const WEB_CLIENT_ID = '875564294273-7fu09me173puo32toi8esclnuk8sqvjt.apps.googleusercontent.com';

    public static function audience(): string
    {
        return (string) (config('services.google.mobile_web_client_id') ?: self::WEB_CLIENT_ID);
    }

    public function verify($token): User
    {
        $audience = self::audience();
        if (!is_string($token) || strlen($token) > 16384 || substr_count($token, '.') !== 2
            || !is_string($audience) || $audience === '') {
            $this->reject();
        }

        try {
            $keys = Http::acceptJson()->connectTimeout(3)->timeout(8)
                ->get('https://www.googleapis.com/oauth2/v3/certs')->throw()->json();
            // Only accept Google's asymmetric signing keys.
            $keys['keys'] = array_values(array_filter($keys['keys'], static fn ($key) =>
                ($key['kty'] ?? null) === 'RSA' && ($key['alg'] ?? null) === 'RS256'));
            $claims = (array) JWT::decode($token, JWK::parseKeySet($keys));
        } catch (\Throwable $e) {
            // Never return or log tokens or raw upstream errors.
            $this->reject();
        }

        if (!in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)
            || ($claims['aud'] ?? null) !== $audience
            || !is_int($claims['exp'] ?? null) || $claims['exp'] <= time()
            || ($claims['email_verified'] ?? null) !== true
            || !is_string($claims['sub'] ?? null) || trim($claims['sub']) === ''
            || !is_string($claims['email'] ?? null) || !filter_var($claims['email'], FILTER_VALIDATE_EMAIL)) {
            $this->reject();
        }

        return (new User())->setRaw($claims)->map([
            'id' => $claims['sub'],
            'email' => $claims['email'],
            'name' => is_string($claims['name'] ?? null) ? $claims['name'] : null,
        ]);
    }

    private function reject(): never
    {
        throw new HttpResponseException($this->apiResponse(null, false, __('auth.failed'), 422));
    }
}
