<?php

namespace Tests\Feature;

use App\Mail\OTPMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'cache.default' => 'array',
            'jwt.secret' => bin2hex(random_bytes(32))]);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT UNIQUE, password TEXT, role TEXT, active INTEGER, is_social INTEGER, is_verified INTEGER, is_profile_completed INTEGER, one_signal_device_id TEXT, deleted_at TEXT, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/2026_12_01_000001_create_mobile_password_recoveries.php'))->up();
        (require database_path('migrations/2026_12_01_000002_add_auth_session_version_to_users.php'))->up();
        DB::table('users')->insert(['id'=>1,'email'=>'qa@example.test','password'=>Hash::make('Original123'),'role'=>'client','active'=>1,'is_social'=>0,'is_verified'=>1,'is_profile_completed'=>1]);
        Mail::fake();
    }

    private function issueCode(): string
    {
        $this->postJson('/api/password/recovery/request', ['email'=>'qa@example.test'])->assertOk()->assertJsonPath('status',true);
        $otp = null;
        Mail::assertQueued(OTPMail::class, function ($mail) use (&$otp) {
            $otp = (string) $mail->otp;
            return true;
        });
        return $otp;
    }

    public function test_recovery_uses_single_use_opaque_token_not_jwt(): void
    {
        $otp = $this->issueCode();
        $this->assertNotSame($otp, DB::table('mobile_password_recoveries')->value('code_hash'));
        $response = $this->postJson('/api/password/recovery/verify', ['email'=>'qa@example.test','otp'=>$otp])
            ->assertOk()->assertJsonPath('status', true)->assertJsonMissingPath('data.token');
        $token = $response->json('data.reset_token');
        $this->assertSame(64, strlen($token));
        $this->assertNotSame($token, DB::table('mobile_password_recoveries')->value('token_hash'));
        $this->withToken($token)->getJson('/api/client/following')->assertUnauthorized();
        $this->flushHeaders();
        $this->postJson('/api/password/recovery/verify', ['email'=>'qa@example.test','otp'=>$otp])->assertStatus(422);
        $payload = ['reset_token'=>$token,'password'=>'Replacement123','password_confirmation'=>'Wrong123'];
        $this->postJson('/api/password/recovery/reset',$payload)->assertStatus(422);
        $payload['password_confirmation'] = 'Replacement123';
        $this->postJson('/api/password/recovery/reset',$payload)->assertOk()->assertJsonPath('status',true);
        $this->assertTrue(Hash::check('Replacement123', User::findOrFail(1)->password));
        $this->postJson('/api/password/recovery/reset',$payload)->assertStatus(422);
    }

    public function test_old_login_jwt_is_revoked_after_password_change(): void
    {
        config(['auth.guards.authenticate.driver'=>'jwt','auth.guards.authenticate-clients.driver'=>'jwt']);
        Auth::forgetGuards();
        $old = Auth::guard('authenticate')->login(User::findOrFail(1));
        Auth::forgetGuards();
        $otp = $this->issueCode();
        $token = $this->postJson('/api/password/recovery/verify',['email'=>'qa@example.test','otp'=>$otp])->assertOk()->json('data.reset_token');
        $this->postJson('/api/password/recovery/reset', ['reset_token'=>$token,'password'=>'Replacement123','password_confirmation'=>'Replacement123'])->assertOk();
        Auth::forgetGuards();
        // Both active and deactivated-profile middleware must reject the old JWT.
        $this->withToken($old)->postJson('/api/user/update-onesignal-device-id',['one_signal_device_id'=>'qa-device'])->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($old)->postJson('/api/client/updateProfile',['name'=>'QA'])->assertUnauthorized();
        Auth::forgetGuards();
        $fresh = Auth::guard('authenticate')->login(User::findOrFail(1));
        Auth::forgetGuards();
        $this->withToken($fresh)->postJson('/api/user/update-onesignal-device-id',['one_signal_device_id'=>'qa-device'])->assertOk();
        $this->assertDatabaseHas('users',['id'=>1,'one_signal_device_id'=>'qa-device']);
    }

    public function test_push_registration_unbinds_previous_account_only(): void
    {
        DB::table('users')->insert(['id'=>2,'email'=>'second@example.test','password'=>Hash::make('Original123'),'role'=>'client','active'=>1,'is_social'=>0,'is_verified'=>1,'is_profile_completed'=>1,'one_signal_device_id'=>'qa-device']);
        DB::table('users')->insert(['id'=>3,'email'=>'third@example.test','password'=>Hash::make('Original123'),'role'=>'client','active'=>1,'is_social'=>0,'is_verified'=>1,'is_profile_completed'=>1,'one_signal_device_id'=>'other-device']);
        config(['auth.guards.authenticate.driver'=>'session','auth.guards.authenticate-clients.driver'=>'session']);
        Auth::forgetGuards();
        $this->actingAs(User::findOrFail(1),'authenticate');
        $this->postJson('/api/user/update-onesignal-device-id',['one_signal_device_id'=>'qa-device'])->assertOk();
        $this->assertDatabaseHas('users',['id'=>1,'one_signal_device_id'=>'qa-device']);
        $this->assertDatabaseHas('users',['id'=>2,'one_signal_device_id'=>null]);
        $this->assertDatabaseHas('users',['id'=>3,'one_signal_device_id'=>'other-device']);
    }

    public function test_wrong_attempts_lock_code_and_unknown_email_does_not_send_mail(): void
    {
        $this->postJson('/api/password/recovery/request',['email'=>'missing@example.test'])->assertOk()->assertJsonPath('status',true);
        Mail::assertNothingQueued();
        $otp = $this->issueCode();
        $wrong = $otp === '100000' ? '100001' : '100000';
        for ($i=0;$i<5;$i++) {
            $this->postJson('/api/password/recovery/verify',['email'=>'qa@example.test','otp'=>$wrong])->assertStatus(422);
        }
        $this->postJson('/api/password/recovery/verify',['email'=>'qa@example.test','otp'=>$otp])->assertStatus(422);
        $this->assertDatabaseHas('mobile_password_recoveries',['user_id'=>1,'attempts'=>5]);
    }

    public function test_expired_code_and_changed_password_cannot_be_used(): void
    {
        $otp = $this->issueCode();
        DB::table('mobile_password_recoveries')->update(['expires_at'=>now()->subMinute()]);
        $this->postJson('/api/password/recovery/verify',['email'=>'qa@example.test','otp'=>$otp])->assertStatus(422);
        DB::table('mobile_password_recoveries')->update(['expires_at'=>now()->addMinute()]);
        User::findOrFail(1)->update(['password'=>'OtherPassword123']);
        $this->postJson('/api/password/recovery/verify',['email'=>'qa@example.test','otp'=>$otp])->assertStatus(422);
    }
}
