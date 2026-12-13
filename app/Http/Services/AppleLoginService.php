<?php

namespace App\Http\Services;

use App\Http\Traits\ResponsesTrait;
use App\Models\Client;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AppleLoginService
{
    use ResponsesTrait;

    public function login($providerUser, string $role)
    {
        $appleId = $providerUser->getId();
        if ((!is_string($appleId) && !is_int($appleId)) || trim((string) $appleId) === '') {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.failed'), 422));
        }

        $email = $providerUser->getEmail();
        $email = is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null;

        $user = DB::transaction(function () use ($providerUser, $role, $appleId, $email) {
            // Apple may omit its email on later authorizations; its stable subject
            // is the primary key for returning users.
            $user = User::where('apple_id', (string) $appleId)->lockForUpdate()->first();

            // Link an existing account only when Apple supplies its verified email.
            if (!$user && $email !== null) {
                $user = User::where('email', $email)->lockForUpdate()->first();
                if ($user && $user->apple_id !== null && $user->apple_id !== (string) $appleId) {
                    throw new HttpResponseException($this->apiResponse(null, false, __('auth.failed'), 422));
                }
            }

            if ($user && $user->role !== $role) {
                $message = $role === 'client' ? 'auth.email_registered_as_store' : 'auth.email_registered_as_client';
                throw new HttpResponseException($this->apiResponse(null, false, __($message), 422));
            }

            if (!$user) {
                $user = User::create([
                    'email' => $email,
                    'apple_id' => (string) $appleId,
                    'role' => $role,
                    'active' => $role === 'client' ? 1 : 0,
                    'is_verified' => 1,
                    'is_social' => 1,
                    'is_profile_completed' => 0,
                ]);

                if ($role === 'client') {
                    Client::create(['name' => 'User', 'user_id' => $user->id]);
                } else {
                    Store::create(['user_id' => $user->id]);
                }
            } else {
                $changed = false;
                if ($user->apple_id === null) {
                    $user->apple_id = (string) $appleId;
                    $changed = true;
                }
                if (!$user->is_verified) {
                    $user->is_verified = 1;
                    $changed = true;
                }
                if ($changed) {
                    $user->save();
                }
            }

            return $user;
        }, 3);

        $user->token = Auth::guard('authenticate')->login($user);
        return $user;
    }
}
