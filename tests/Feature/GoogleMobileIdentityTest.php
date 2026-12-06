<?php

namespace Tests\Feature;

use App\Http\Services\GoogleMobileIdentity;
use Firebase\JWT\JWT;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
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

    public function test_legacy_server_config_still_accepts_the_mobile_audience(): void
    {
        config(['services.google.mobile_web_client_id' => null]);
        $identity = app(GoogleMobileIdentity::class)->verify($this->token(['aud' => GoogleMobileIdentity::WEB_CLIENT_ID]));
        $this->assertSame('qa@example.com', $identity->getEmail());
    }

    public function test_valid_signed_google_identity(): void
    {
        $identity = app(GoogleMobileIdentity::class)->verify($this->token());
        $this->assertSame('synthetic-google-id', $identity->getId());
        $this->assertSame('qa@example.com', $identity->getEmail());
    }

    public function test_google_creates_and_reuses_accounts_for_both_roles(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'cache.default' => 'array',
            'jwt.secret' => bin2hex(random_bytes(32))]);
        DB::purge('sqlite');
        Auth::forgetGuards();
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, role TEXT, active INTEGER, is_verified INTEGER, is_social INTEGER, is_profile_completed INTEGER, auth_session_version TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE clients (user_id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE stores (user_id INTEGER PRIMARY KEY, created_at TEXT, updated_at TEXT)');
        foreach (['client', 'store'] as $role) {
            $email = $role.'@example.com';
            $token = $this->token(['email' => $email, 'sub' => $role.'-synthetic']);
            $first = $this->postJson('/api/'.$role.'/social_login', ['provider' => 'google', 'access_token' => $token])
                ->assertOk()->assertJsonPath('status', true)->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.is_profile_completed', 0)->assertJsonPath('data.is_verified', 1);
            $this->assertNotEmpty($first->json('data.token'));
            Auth::forgetGuards();
            $this->postJson('/api/'.$role.'/social_login', ['provider' => 'google', 'access_token' => $token])
                ->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
            $this->assertDatabaseHas($role === 'client' ? 'clients' : 'stores', ['user_id' => $first->json('data.id')]);
            Auth::forgetGuards();
        }
        $this->assertDatabaseCount('users', 2);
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
