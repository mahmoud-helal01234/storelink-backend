<?php

namespace Tests\Feature;

use App\Http\Services\GoogleMobileIdentity;
use Firebase\JWT\JWT;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleMobileIdentityTest extends TestCase
{
    private $privateKey;
    private array $claims;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.mobile_web_client_id' => 'expected-web-client']);
        $this->privateKey = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
        $rsa = openssl_pkey_get_details($this->privateKey)['rsa'];
        $b64 = static fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        Http::fake(['https://www.googleapis.com/oauth2/v3/certs' => Http::response(['keys' => [[
            'kid' => 'test-key', 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig',
            'n' => $b64($rsa['n']), 'e' => $b64($rsa['e']),
        ]]], 200)]);
        $this->claims = ['iss' => 'https://accounts.google.com', 'aud' => 'expected-web-client',
            'exp' => time() + 300, 'iat' => time() - 5, 'sub' => 'synthetic-google-id',
            'email' => 'qa@example.com', 'email_verified' => true, 'name' => 'Synthetic QA'];
    }

    private function token(array $overrides = []): string
    {
        return JWT::encode(array_replace($this->claims, $overrides), $this->privateKey, 'RS256', 'test-key');
    }

    public function test_valid_signed_google_identity(): void
    {
        $identity = app(GoogleMobileIdentity::class)->verify($this->token());
        $this->assertSame('synthetic-google-id', $identity->getId());
        $this->assertSame('qa@example.com', $identity->getEmail());
    }

    public function test_invalid_claims_are_rejected(): void
    {
        foreach ([['aud' => 'wrong'], ['iss' => 'https://wrong.example'], ['exp' => time() - 60],
            ['email_verified' => false], ['sub' => ''], ['email' => 'invalid']] as $claims) {
            try {
                app(GoogleMobileIdentity::class)->verify($this->token($claims));
                $this->fail('Invalid claims accepted');
            } catch (HttpResponseException $e) {
                $this->assertSame(422, $e->getResponse()->getStatusCode());
            }
        }
    }

    public function test_invalid_tokens_are_rejected_on_both_routes(): void
    {
        foreach (['client', 'store'] as $role) {
            $this->postJson('/api/'.$role.'/social_login', ['provider' => 'google', 'access_token' => 'invalid'])
                ->assertStatus(422)->assertJsonPath('status', false);
            $this->postJson('/api/'.$role.'/social_login', ['provider' => 'google', 'access_token' => $this->token(['aud' => 'wrong'])])
                ->assertStatus(422)->assertJsonPath('status', false);
        }
    }
}
