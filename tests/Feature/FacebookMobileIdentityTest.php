<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacebookMobileIdentityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['services.facebook.mobile_app_id' => 'expected-app', 'services.facebook.client_secret' => 'test-only-secret',
            'database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'cache.default' => 'array',
            'jwt.secret' => bin2hex(random_bytes(32))]);
        DB::purge('sqlite');
        Auth::forgetGuards();
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, facebook_id TEXT UNIQUE, role TEXT, active INTEGER, is_verified INTEGER, is_social INTEGER, is_profile_completed INTEGER, auth_session_version TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE clients (user_id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE stores (user_id INTEGER PRIMARY KEY, created_at TEXT, updated_at TEXT)');
    }

    private function provider(array $claims = [], array $profile = ['id' => 'qa-facebook-id', 'name' => 'QA']): void
    {
        // Each scenario must replace, not append to, previous fake responses.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://graph.facebook.com/debug_token*' => Http::response(['data' => array_replace([
                'is_valid' => true, 'app_id' => 'expected-app', 'type' => 'USER', 'user_id' => 'qa-facebook-id',
                'expires_at' => time() + 300,
            ], $claims)]),
            'https://graph.facebook.com/me*' => Http::response($profile),
        ]);
    }

    public function test_verified_facebook_accounts_without_email_can_sign_in_to_both_apps(): void
    {
        foreach (['client', 'store'] as $role) {
            $this->provider(['user_id' => $role.'-facebook-id'], ['id' => $role.'-facebook-id', 'name' => 'QA']);
            $payload = ['provider' => 'facebook', 'access_token' => 'synthetic-token'];
            $first = $this->postJson('/api/'.$role.'/social_login', $payload)
                ->assertOk()->assertJsonPath('status', true)->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.email', '')->assertJsonPath('data.is_profile_completed', 0);
            $this->assertNotEmpty($first->json('data.token'));
            Auth::forgetGuards();
            $this->postJson('/api/'.$role.'/social_login', $payload)
                ->assertOk()->assertJsonPath('data.id', $first->json('data.id'));
            Auth::forgetGuards();
        }
        $this->assertDatabaseCount('users', 2);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/me?')
            && $request['appsecret_proof'] === hash_hmac('sha256', 'synthetic-token', 'test-only-secret'));
    }

    public function test_other_app_expired_or_invalid_tokens_do_not_create_accounts(): void
    {
        foreach ([['app_id' => 'other-app'], ['is_valid' => false], ['expires_at' => time() - 60],
            ['user_id' => 'different-user'], ['type' => 'APP']] as $claims) {
            $this->provider($claims);
            foreach (['client', 'store'] as $role) {
                $this->postJson('/api/'.$role.'/social_login', ['provider' => 'facebook', 'access_token' => 'synthetic-token'])
                    ->assertStatus(422)->assertJsonPath('status', false);
            }
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_legacy_server_config_uses_the_mobile_app_id(): void
    {
        config(['services.facebook.mobile_app_id' => null]);
        $this->provider(['app_id' => \App\Http\Services\FacebookMobileIdentity::MOBILE_APP_ID]);
        $this->postJson('/api/client/social_login', ['provider' => 'facebook', 'access_token' => 'synthetic-token'])
            ->assertOk()->assertJsonPath('status', true);
    }

    public function test_missing_configuration_returns_controlled_error(): void
    {
        config(['services.facebook.client_secret' => null]);
        Http::fake();
        $this->postJson('/api/client/social_login', ['provider' => 'facebook', 'access_token' => 'synthetic-token'])
            ->assertStatus(503)->assertJsonPath('status', false);
        Http::assertNothingSent();
    }
}
