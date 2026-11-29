<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreFollower extends Model
{
    protected $table = 'store_follows';
    protected $fillable = ['store_id', 'client_id'];

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id', 'user_id');
    }

    public function client()
    {
        return $this->belongsTo(User::class, 'client_id');
    }
}
