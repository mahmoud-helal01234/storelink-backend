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

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'store_category', 'store_id', 'category_id');
    }

    public function branches()
    {
        return $this->hasMany(StoreBranch::class, 'store_id', 'user_id');
    }

    public function interiorImages()
    {
        return $this->hasMany(StoreInteriorImage::class, 'store_id', 'user_id')->orderBy('sort_order')->orderBy('id');
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'store_follows', 'store_id', 'client_id')->withTimestamps();
    }

    public function reviews()
    {
        return $this->hasMany(StoreReview::class, 'store_id', 'user_id');
    }

    public function scopeWithClientEngagement($query, ?int $clientId)
    {
        if ($clientId === null) {
            $query->selectRaw('0 as is_following, NULL as my_rating');
        } else {
            $query->withExists(['followers as is_following' => function ($followers) use ($clientId) {
                $followers->where('users.id', $clientId);
            }])->addSelect([
                'my_rating' => StoreReview::query()
                    ->select('rating')
                    ->whereColumn('store_reviews.store_id', 'stores.user_id')
                    ->where('client_id', $clientId)
                    ->limit(1),
            ]);
        }

        return $query->withCasts(['is_following' => 'boolean', 'my_rating' => 'integer']);
    }

    // Public customer payload: only currently available offers, with the
    // same category and participating branch metadata as /client/offers.
    public function scopeWithCustomerOffers($query)
    {
        $now = now();
        return $query->with(['offers' => fn ($offers) => $offers
            ->whereHas('store.user', fn ($user) => $user->where('active', 1))
            ->where('starts_at', '<=', $now)
            ->where('ends_at', '>=', $now)
            ->with(['category', 'branches', 'store:user_id,name_en,name_ar,first_phone_number,whatsapp_number'])
            ->orderBy('ends_at')->orderBy('id')]);
    }

    public function offers()
    {
        return $this->hasMany(StoreOffer::class, 'store_id', 'user_id');
    }
}
