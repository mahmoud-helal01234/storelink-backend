<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreBranch extends Model
{
    protected $fillable = ['store_id', 'name_ar', 'name_en', 'lat', 'long', 'address_ar', 'address_en', 'phone'];

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id', 'user_id');
    }
}
