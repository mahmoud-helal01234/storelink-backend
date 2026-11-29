<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreReview extends Model
{
    protected $fillable = ['store_id', 'client_id', 'rating', 'comment'];

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id', 'user_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id', 'user_id');
    }
}ء
