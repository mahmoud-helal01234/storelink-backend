<?php

namespace App\Http\Controllers;

use App\Http\Traits\ResponsesTrait;
use App\Mail\OTPMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

class PasswordRecoveryController extends Controller
{
    use ResponsesTrait;

    private const TABLE = 'mobile_password_recoveries';

    private function eligible($email)
    {
        return User::where('email', $email)->whereIn('role', ['client', 'store'])
            ->whereNull('deleted_at')->where('is_social', 0);
    }

    private function digest(string $value): string
    {
        return hash_hmac('sha256', $value, config('app.key'));
    }

    private function allowed(string $scope, string $email, int $limit, int $seconds): bool
    {
        $key = 'mobile-recovery:'.$scope.':'.hash('sha256', mb_strtolower(trim($email)));
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return false;
        }
        RateLimiter::hit($key, $seconds);
        return true;
    }

    public function requestCode(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:254']);
        if (!$this->allowed('send', $data['email'], 3, 900)) {
            return $this->apiResponse(null, false, __('Too many attempts. Try again later.'), 429);
        }
        $mail = DB::transaction(function () use ($data) {
            $user = $this->eligible($data['email'])->lockForUpdate()->first();
            if (!$user) {
                return null;
            }
            $row = DB::table(self::TABLE)->where('user_id', $user->id)->first();
            if ($row && Carbon::parse($row->sent_at)->addSeconds(60)->isFuture()) {
                return null;
            }
            $code = (string) random_int(100000, 999999);
            DB::table(self::TABLE)->updateOrInsert(['user_id' => $user->id], [
                'code_hash' => $this->digest($user->id.':'.$code),
                'token_hash' => null,
                'password_hash' => $this->digest((string) $user->password),
                'attempts' => 0,
                'sent_at' => now(),
                'expires_at' => now()->addMinutes(5),
            ]);
            return [$user->email, $code];
        });
        if ($mail) {
            Mail::to($mail[0])->send(new OTPMail($mail[1]));
        }
        // The same response for missing, social-only and eligible accounts.
        return $this->apiResponse(null, true, __('success.otp_sent'));
    }

    public function verifyCode(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:254', 'otp' => 'required|digits:6']);
        if (!$this->allowed('verify', $data['email'], 10, 900)) {
            return $this->apiResponse(null, false, __('Too many attempts. Try again later.'), 429);
        }
        $token = DB::transaction(function () use ($data) {
            $user = $this->eligible($data['email'])->lockForUpdate()->first();
            if (!$user) return null;
            $row = DB::table(self::TABLE)->where('user_id', $user->id)->lockForUpdate()->first();
            if (!$row || !$row->code_hash || $row->attempts >= 5
                || Carbon::parse($row->expires_at)->isPast()
                || !hash_equals($row->password_hash, $this->digest((string) $user->password))) return null;
            if (!hash_equals($row->code_hash, $this->digest($user->id.':'.$data['otp']))) {
                DB::table(self::TABLE)->where('user_id', $user->id)->increment('attempts');
                return null;
            }
            $token = bin2hex(random_bytes(32));
            DB::table(self::TABLE)->where('user_id', $user->id)->update([
                'code_hash' => null,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes(10),
            ]);
            return $token;
        });
        if (!$token) return $this->apiResponse(null, false, __('invalid otp'), 422);
        // This opaque token is not a JWT and grants no access to other routes.
        return $this->apiResponse(['reset_token' => $token]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'reset_token' => 'required|string|size:64|regex:/^[a-f0-9]+$/D',
            'password' => 'required|string|min:8|max:72|confirmed',
        ]);
        $digest = hash('sha256', $data['reset_token']);
        $success = DB::transaction(function () use ($data, $digest) {
            $candidate = DB::table(self::TABLE)->where('token_hash', $digest)->first();
            if (!$candidate) return false;
            // Acquire locks in the same order as request/verify.
            $user = User::whereKey($candidate->user_id)->whereIn('role', ['client','store'])
                ->whereNull('deleted_at')->where('is_social', 0)->lockForUpdate()->first();
            if (!$user) return false;
            $row = DB::table(self::TABLE)->where('user_id', $user->id)->lockForUpdate()->first();
            if (!$row || !$row->token_hash || !hash_equals($row->token_hash, $digest)
                || Carbon::parse($row->expires_at)->isPast()
                || !hash_equals($row->password_hash, $this->digest((string) $user->password))) return false;
            $user->password = $data['password'];
            $user->save();
            DB::table(self::TABLE)->where('user_id', $user->id)->delete();
            return true;
        });
        return $success
            ? $this->apiResponse(null, true, __('success.updated'))
            : $this->apiResponse(null, false, __('Invalid or expired reset token.'), 422);
    }
}
