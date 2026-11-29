<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreActivityEvent extends Model
{
    protected $fillable = ['store_id', 'client_id', 'visitor_id', 'event'];
}
