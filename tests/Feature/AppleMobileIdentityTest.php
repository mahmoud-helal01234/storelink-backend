<?php

namespace Tests\Feature;

use App\Http\Services\AppleMobileIdentity;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppleMobileIdentityTest extends TestCase
{
    private $privateKey;
    private array $rsa;
    private string $audience = 'com.storelink.client';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.apple.mobile_client_ids' => ['com.storelink.client', 'com.storelink.business'],
            'services.apple.client_id' => null,
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
            'cache.default' => 'array',
            'jwt.secret' => bin2hex(random_bytes(32)),
        ]);
        DB::purge('sqlite');
        Auth::forgetGuards();

        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE NULL, apple_id TEXT UNIQUE NULL, facebook_id TEXT UNIQUE NULL, role TEXT, active INTEGER, is_verified INTEGER, is_social INTEGER, is_profile_completed INTEGER, auth_session_version TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE clients (user_id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE stores (user_id INTEGER PRIMARY KEY, created_at TEXT, updated_at TEXT)');

        $this->privateKey = openssl_pkey_new([
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'private_key_bits' => 2048,
        ]);
        $details = openssl_pkey_get_details($this->privateKey);
        $this->rsa = $details['rsa'];
        $b64 = static fn ($value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

        Http::fake([
            'https://appleid.apple.com/auth/keys' => Http::response(['keys' => [[
                'kid' => 'apple-test-key',
                'kty' => 'RSA',
                'alg' => 'RS256',
                'use' => 'sig',
                'n' => $b64($this->rsa['n']),
                'e' => $b64($this->rsa['e']),
            ]]], 200),
        ]);
    }

    private function token(array $overrides = [], bool $includeEmail = true): string
    {
        $claims = [
            'iss' => 'https://appleid.apple.com',
            'aud' => $this->audience,
            'exp' => time() + 300,
            'iat' => time() - 5,
            'sub' => 'synthetic-apple-subject',
            'email' => 'apple-user@privaterelay.appleid.com',
            'email_verified' => 'true',
        ];
        if (!$includeEmail) {
            unset($claims['email'], $claims['email_verified']);
        }

        return JWT::encode(array_replace($claims, $overrides), $this->privateKey, 'RS256', 'apple-test-key');
    }

    public function test_signed_apple_identity_is_verified_and_email_can_be_absent(): void
    {
        $identity = app(AppleMobileIdentity::class)->verify($this->token());
        $this->assertSame('synthetic-apple-subject', $identity->getId());
        $this->assertSame('apple-user@privaterelay.appleid.com', $identity->getEmail());

        $withoutEmail = app(AppleMobileIdentity::class)->verify($this->token([], false));
        $this->assertSame('synthetic-apple-subject', $withoutEmail->getId());
        $this->assertNull($withoutEmail->getEmail());
    }

    public function test_apple_registration_can_be_abandoned_and_resumed_for_both_roles(): void
    {
        foreach (['client', 'store'] as $role) {
            $first = $this->postJson('/api/'.$role.'/social_login', [
                'provider' => 'apple',
                'access_token' => $this->token(['sub' => $role.'-apple-subject']),
            ])->assertOk()
                ->assertJsonPath('status', true)
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.is_profile_completed', 0)
                ->assertJsonPath('data.is_verified', 1);

            $userId = $first->json('data.id');
            $this->assertNotEmpty($first->json('data.token'));
            $this->assertDatabaseHas($role === 'client' ? 'clients' : 'stores', ['user_id' => $userId]);
            Auth::forgetGuards();

            // Apple can omit email after the first authorization. The stable
            // subject must still find the original incomplete account.
            $second = $this->postJson('/api/'.$role.'/social_login', [
                'provider' => 'apple',
                'access_token' => $this->token(['sub' => $role.'-apple-subject'], false),
            ])->assertOk()
                ->assertJsonPath('status', true)
                ->assertJsonPath('data.id', $userId)
                ->assertJsonPath('data.role', $role)
                ->assertJsonPath('data.is_profile_completed', 0);

            $this->assertNotEmpty($second->json('data.token'));
            Auth::forgetGuards();
        }

        $this->assertDatabaseCount('users', 2);
    }

    public function test_apple_links_a_verified_existing_email_account_without_creating_a_duplicate(): void
    {
        $existingId = DB::table('users')->insertGetId([
            'email' => 'apple-user@privaterelay.appleid.com',
            'role' => 'client',
            'active' => 1,
            'is_verified' => 1,
            'is_social' => 0,
            'is_profile_completed' => 1,
        ]);
        DB::table('clients')->insert(['user_id' => $existingId, 'name' => 'Existing']);

        $response = $this->postJson('/api/client/social_login', [
            'provider' => 'apple',
            'access_token' => $this->token(),
        ])->assertOk()->assertJsonPath('data.id', $existingId);

        $this->assertDatabaseHas('users', ['id' => $existingId, 'apple_id' => 'synthetic-apple-subject']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_apple_identity_claims_are_rejected_for_both_roles(): void
    {
        foreach ([
            ['aud' => 'com.untrusted.app'],
            ['iss' => 'https://untrusted.example'],
            ['exp' => time() - 60],
            ['sub' => ''],
            ['email_verified' => 'false'],
        ] as $claims) {
            foreach (['client', 'store'] as $role) {
                $this->postJson('/api/'.$role.'/social_login', [
                    'provider' => 'apple',
                    'access_token' => $this->token($claims),
                ])->assertStatus(422)->assertJsonPath('status', false);
            }
        }

        $this->assertDatabaseCount('users', 0);
    }
}
