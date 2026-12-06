<?php

namespace App\Http\Services;

use App\Http\Traits\ResponsesTrait;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\User;

class FacebookMobileIdentity
{
    use ResponsesTrait;

    public const MOBILE_APP_ID = '1224400833044331';

    public static function appId(): string
    {
        return (string) (config('services.facebook.mobile_app_id') ?: self::MOBILE_APP_ID);
    }

    public function verify($token): User
    {
        if (!is_string($token) || trim($token) === '' || strlen($token) > 16384) {
            $this->reject();
        }
        $appId = self::appId();
        $secret = config('services.facebook.client_secret');
        if ($appId === '' || !is_string($secret) || $secret === '') {
            $this->unavailable();
        }
        try {
            $debug = Http::acceptJson()->connectTimeout(3)->timeout(8)
                ->withToken($appId.'|'.$secret)
                ->get('https://graph.facebook.com/debug_token', ['input_token' => $token]);
            if ($debug->serverError() || $debug->status() === 429) {
                $this->unavailable();
            }
            $claims = $debug->json('data');
            if (!$debug->successful() || !is_array($claims)
                || ($claims['is_valid'] ?? false) !== true
                || (string) ($claims['app_id'] ?? '') !== $appId
                || ($claims['type'] ?? '') !== 'USER'
                || !is_string($claims['user_id'] ?? null) || $claims['user_id'] === ''
                || ((int) ($claims['expires_at'] ?? 0) > 0 && (int) $claims['expires_at'] <= time())
                || ((int) ($claims['data_access_expires_at'] ?? 0) > 0 && (int) $claims['data_access_expires_at'] <= time())) {
                $this->reject();
            }
            $profile = Http::acceptJson()->connectTimeout(3)->timeout(8)->withToken($token)
                ->get('https://graph.facebook.com/me', [
                    'fields' => 'id,name,email',
                    'appsecret_proof' => hash_hmac('sha256', $token, $secret),
                ]);
            if ($profile->serverError() || $profile->status() === 429) {
                $this->unavailable();
            }
            $data = $profile->json();
            if (!$profile->successful() || !is_array($data) || ($data['id'] ?? null) !== $claims['user_id']) {
                $this->reject();
            }
        } catch (HttpResponseException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Do not disclose upstream exceptions, tokens or app credentials.
            $this->unavailable();
        }

        return (new User())->setRaw($data)->map([
            'id' => $data['id'],
            'name' => is_string($data['name'] ?? null) ? $data['name'] : null,
            'email' => is_string($data['email'] ?? null) && filter_var($data['email'], FILTER_VALIDATE_EMAIL)
                ? $data['email'] : null,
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
