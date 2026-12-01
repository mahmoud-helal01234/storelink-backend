<?php

namespace App\Http\Services\Users;

use App\Models\User;
use App\Mail\OTPMail;
use App\Models\Client;
use Illuminate\Support\Str;
use App\Models\UserPasswordReset;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Http\Traits\ResponsesTrait;
use App\Models\ClientPasswordReset;
use App\Http\Traits\ArraySliceTrait;
use App\Http\Traits\FileUploadTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Mail\ResetPasswordTokenEmail;
use App\Http\Traits\LoggedInUserTrait;
use App\Models\DriversApp\UserDeviceToken;
use App\Http\Resources\Auth\ClientLoginResource;
use App\Models\ConfirmationCode;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Cache;

class AuthService
{

    use ResponsesTrait;
    use FileUploadTrait;
    use ArraySliceTrait;
    use LoggedInUserTrait;
    public function me()
    {

        $user = $this->getLoggedInUser();
        if( $this->isLoggedInUserStore()){
            $user->store;
        } elseif($this->isLoggedInUserClient()){
            $user->client;
        }
        return $user;
    }

    public function oneSignalDeviceIdStore($data)
    {

        $userId = $this->getLoggedInUser()->id;
        $device = $data['one_signal_device_id'];
        // One subscription belongs to only one account at a time, including
        // after an offline logout followed by sign-in to a different account.
        return Cache::lock('push-subscription:'.hash('sha256', $device), 10)->block(3, function () use ($userId, $device) {
            return DB::transaction(function () use ($userId, $device) {
                User::where('one_signal_device_id', $device)->where('id', '<>', $userId)
                    ->update(['one_signal_device_id' => null]);
                $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
                $user->one_signal_device_id = $device;
                $user->save();
                return $user;
            }, 3);
        });
    }

    public function verifyOTP($request)
    {
        $email = $request['email'];
        $key = 'registration-otp:verify:'.hash('sha256', mb_strtolower(trim($email)));
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw new HttpResponseException($this->apiResponse(null, false, __('Too many attempts. Try again later.'), 429));
        }
        RateLimiter::hit($key, 300);
        return DB::transaction(function () use ($request, $email) {
            $user = User::where('email', $email)->whereIn('role', ['client','store'])
                ->whereNull('deleted_at')->where('is_verified', 0)->lockForUpdate()->first();
            if (!$user) {
                throw new HttpResponseException($this->apiResponse(null, false, __('invalid otp'), 422));
            }
            $code = ConfirmationCode::where(['email' => $email, 'code' => $request['otp'], 'active' => 1])
                ->lockForUpdate()->first();
            if (!$code || $code->created_at->copy()->addMinutes(5)->isPast()) {
                throw new HttpResponseException($this->apiResponse(null, false, __('invalid otp'), 422));
            }
            $code->active = 0;
            $code->save();
            $user->is_verified = 1;
            $user->save();
            $user['token'] = JWTAuth::fromUser($user);
            return $user;
        });
    }

    public function resetPassword($request)
    {
        $user = $this->getLoggedInUser();

        if (!Hash::check($request['current_password'], $user->password)) {
            throw new HttpResponseException($this->apiResponse(
                null,
                false,
                __('validation.current_password'),
                422
            ));
        }

        $user->password = $request['password'];
        $user->save();
    }

    public function deleteMyAccountAuthenticated(){
        $userId = $this->getLoggedInUser()->id;
        $user = User::find($userId);
        $user->delete();
        return;
    }

    public function deleteMyAccount($request)
    {
        throw new HttpResponseException($this->apiResponse(null, false, __('Sign in to delete your account.'), 410));
    }

    public function sendOTP($email){
        $key = 'registration-otp:send:'.hash('sha256', mb_strtolower(trim($email)));
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw new HttpResponseException($this->apiResponse(null, false, __('Too many attempts. Try again later.'), 429));
        }
        RateLimiter::hit($key, 900);
        $otp = random_int(100000, 999999);
        ConfirmationCode::updateOrCreate(
            ['email' => $email],
            ['code' => $otp,'active' => 1, 'created_at' => now()]
        );
        
        Mail::to($email)
            ->send(new OTPMail($otp));
        // return $otp; // for testing purposes only
    }

    public function sendOTPRequest($request)
    {
        $user = User::where('email', $request['email'])->whereIn('role',['client','store'])
            ->whereNull('deleted_at')->where('is_verified', 0)->first();
        if (!$user) {
            throw new HttpResponseException($this->apiResponse(null, false, __('invalid otp'), 422));
        }
        return $this->sendOTP($user->email);
    }

    public function socialLogin() {}

    public function clientLogin($user)
    {

        // Config::set('jwt.user', 'App\Models\Client');
        // Config::set('auth.providers.users.model', \App\Models\Client::class);

        $credentials = $this->array_slice_assoc($user, ['email', 'password']);

        $token = Auth::guard('authenticate-clients')->attempt($credentials);

        if (!$token) {

            throw new HttpResponseException($this->apiResponse(null, false, __('validation.failed.failed')));
        }
        $user = Auth::guard('authenticate-clients')->user();
        $user['token'] = $token;
        return $user;
        //return ClientLoginResource::make($user);
    }

    public function clientRegister($client)
    {

        // Config::set('jwt.user', 'App\Models\User');
        // Config::set('auth.providers.users.model', \App\Models\User::class);

        $password = $client['password'];
        $createdClient = Client::create($client);

        $credentials =  ['email' => $client['email'], 'password' => $password];
        // $token = Auth::guard('authenticate-clients')->attempt($credentials);
        $token = JWTAuth::fromUser($createdClient);
        // $token = Auth::guard('authenticate-clients')->attempt($credentials);
        $createdClient['token'] = $token;

        return ClientLoginResource::make($createdClient);
    }

    public function sendPasswordResetTokenUsers($email)
    {

        $user = User::where('email', $email)->first();
        if ($user != null) {
            UserPasswordReset::where(["user_id" => $user->id])->delete();
            $token = Str::random(5);
            UserPasswordReset::create(["user_id" => $user->id, "token" => $token]);
            Mail::to($email)->send(new ResetPasswordTokenEmail($token));
        }
    }

    public function sendPasswordResetTokenClients($email)
    {

        $client = Client::where('email', $email)->first();
        if ($client != null) {
            ClientPasswordReset::where(["client_id" => $client->id])->delete();
            $token = Str::random(5);
            ClientPasswordReset::create(["client_id" => $client->id, "token" => $token]);
            Mail::to($email)->send(new ResetPasswordTokenEmail($token));
        }
    }

    public function resetPasswordClients($data)
    {

        $email = $data['email'];
        $clientPasswordReset = ClientPasswordReset::where(["token" => $data['token']])->whereHas('client', function ($q) use ($email) {
            $q->where('email', $email);
        })->first();

        if ($clientPasswordReset == null)
            throw new HttpResponseException($this->apiResponse(null, false, __("auth.failed")));
        Client::where('id', $clientPasswordReset->client_id)->update(['password' => Hash::make($data['password'])]);
        $clientPasswordReset->delete();
    }

    public function login($user)
    {

        // Config::set('jwt.user', 'App\Models\User');
        // Config::set('auth.providers.users.model', \App\Models\User::class);
        $credentials = $this->array_slice_assoc($user, ['email', 'password']);

        $token = Auth::guard('authenticate')->attempt($credentials);

        if (!$token) {

            throw new HttpResponseException($this->apiResponse(null, false, __('wrong email or password')));
        }

        $authUser = Auth::guard('authenticate')->user();
        if (isset($user['device_token']) &&  $user['device_token'] != null) {
            UserDeviceToken::create([

                'user_id' => $authUser->id,
                'device_token' => $user['device_token'],
            ]);
        }
        $authUser['token'] = $token;
        return $authUser;
    }
}
