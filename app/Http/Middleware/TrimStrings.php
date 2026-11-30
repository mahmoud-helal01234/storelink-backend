<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TrimStrings as Middleware;

class TrimStrings extends Middleware
{
    /**
     * The names of the attributes that should not be trimmed.
     *
     * @var array<int, string>
     */
    protected $except = [
        'current_password',
        'password',
        'password_confirmation',
        'old_password',
        'new_password',
        'token',
        'id_token',
        'access_token',
        'identity_token',
        'refresh_token',
        'reset_token',
        'authorization_code',
        'one_signal_device_id',
        'device_token',
        'otp',
    ];
}
