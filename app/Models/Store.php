<?php

namespace App\Models;

use App\Http\Traits\FileUploadTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Store extends Model
{
    use HasFactory;
    use FileUploadTrait;
    protected $primaryKey = 'user_id';

    protected $fillable = [

        'user_id',
        'name_en',
        'name_ar',
        'logo_image',
        'cover_image',
        'delivery_charge',
        'lat',
        'long',
        'first_phone_number',
        'second_phone_number',
        'whatsapp_number',
        'telegram_number',
        'delivery_type',
        'address_ar',
        'address_en',
        'description_ar',
        'description_en',
        'facebook_url',
        'instagram_url',
        'website_url'
    ];

    public function setLogoImageAttribute($value)
    {
        $this->attributes['logo_image'] = $this->uploadFile($value, 'images/products', $this->attributes['logo_image'] ?? "");
    }

    public function setCoverImageAttribute($value)
    {
        $this->attributes['cover_image'] = $this->uploadFile($value, 'images/products', $this->attributes['cover_image'] ?? "");
    }

    public function user()
    {

        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function branches()
    {
        return $this->hasMany(StoreBranch::class, 'store_id', 'user_id');
    }

    public function interiorImages()
    {
        return $this->hasMany(StoreInteriorImage::class, 'store_id', 'user_id');
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'store_follows', 'store_id', 'client_id')->withTimestamps();
    }

    public function reviews()
    {
        return $this->hasMany(StoreReview::class, 'store_id', 'user_id');
    }

    public function offers()
    {
        return $this->hasMany(StoreOffer::class, 'store_id', 'user_id');
    }
}
