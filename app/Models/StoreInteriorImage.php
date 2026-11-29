<?php

namespace App\Models;

use App\Http\Traits\FileUploadTrait;
use Illuminate\Database\Eloquent\Model;

class StoreInteriorImage extends Model
{
    use FileUploadTrait;

    protected $fillable = ['store_id', 'image_path'];

    public function setImagePathAttribute($value)
    {
        $this->attributes['image_path'] = $this->uploadFile($value, 'images/stores/interior');
    }

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id', 'user_id');
    }
}
