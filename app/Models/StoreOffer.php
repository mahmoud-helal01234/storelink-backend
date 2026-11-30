<?php

namespace App\Models;

use App\Http\Traits\FileUploadTrait;
use Illuminate\Database\Eloquent\Model;

class StoreOffer extends Model
{
    use FileUploadTrait;

    protected $fillable = [
        'store_id', 'category_id', 'name_ar', 'name_en', 'image', 'details_ar', 'details_en', 'starts_at', 'ends_at', 'offer_type', 'display_value', 'buy_quantity', 'free_quantity'
    ];

    protected $attributes = [
        'buy_quantity' => null,
        'free_quantity' => null,
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'buy_quantity' => 'integer',
        'free_quantity' => 'integer',
    ];

    protected $appends = ['status'];

    public function getStatusAttribute(): string
    {
        $now = now();
        if ($this->ends_at !== null && $this->ends_at->lt($now)) {
            return 'expired';
        }
        if ($this->starts_at !== null && $this->starts_at->gt($now)) {
            return 'scheduled';
        }
        return 'active';
    }

    public function setImageAttribute($value)
    {
        if ($value !== null && !is_string($value)) {
            $this->attributes['image'] = $this->uploadFile($value, 'images/store_offers', $this->attributes['image'] ?? null);
        } else {
            $this->attributes['image'] = $value;
        }
    }

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id', 'user_id');
    }

    public function branches()
    {
        return $this->belongsToMany(StoreBranch::class, 'store_offer_branches');
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
