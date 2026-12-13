<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Models\Driver;
use App\Models\Company;
use App\Models\CountryManager;
use Laravel\Sanctum\HasApiTokens;
use App\Http\Traits\ResponsesTrait;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Exceptions\HttpResponseException;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable implements JWTSubject
{
    use HasApiTokens, HasFactory, Notifiable;
    use ResponsesTrait;
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [

        'id',
        'email',
        'facebook_id',
        'apple_id',
        'password',
        'role',
        'active',
        'is_verified',
        'is_profile_completed',
        'one_signal_device_id',
        'is_social'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'facebook_id',
        'apple_id',
        'password',
        'remember_token',
        'auth_session_version'
    ];

   

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function attributesToArray()
    {
        $attributes = parent::attributesToArray();
        // Mobile auth models require a string even when Facebook has no email.
        if (array_key_exists('email', $attributes) && $attributes['email'] === null) {
            $attributes['email'] = '';
        }
        return $attributes;
    }

    /**
     * Return a key value array, containing any custom claims to be added to the JWT.
     *
     * @return array
     */
    public function getJWTCustomClaims()
    {
        $version = $this->auth_session_version;
        return $version === null ? [] : ['sv' => $version];
    }

    public function setPasswordAttribute($value)
    {
        if (!is_null($value)) {
            $this->attributes['password'] = Hash::make($value);
            // A new password invalidates all previous JWTs for this user.
            // Random version avoids collision between concurrent changes.
            if ($this->exists) {
                $this->attributes['auth_session_version'] = bin2hex(random_bytes(16));
            }
        }
    }

    public function deviceTokens()
    {

        return $this->hasMany(UserDeviceToken::class, "user_id", 'id');
    }

    public function store()
    {

        return $this->hasOne(Store::class, "user_id", "id");
    }

    public function client()
    {

        return $this->hasOne(Client::class, "user_id", "id");
    }

    public static function boot()
    {
        parent::boot();

        static::deleting(function ($data) {
            if ($data->getRawOriginal('role') === 'admin') {
                throw new HttpResponseException($data->apiResponse(null, false, __('validation.admin_cannot_delete'), 403));
            }
            // invalidate tokens for user id
        });
    }
}
