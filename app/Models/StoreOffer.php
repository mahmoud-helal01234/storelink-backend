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
            // Keep offer uploads independent of the image encoder's path handling.
            $directory = public_path('images/store_offers');
            $filename = (string) \Illuminate\Support\Str::uuid() . '.' . strtolower($value->extension());
            $relativePath = 'images/store_offers/' . $filename;
            $previous = $this->attributes['image'] ?? null;
            try {
                \Illuminate\Support\Facades\File::ensureDirectoryExists($directory, 0755, true);
                if (!is_dir($directory) || !is_writable($directory)) {
                    throw new \RuntimeException('Offer image directory is not writable.');
                }
                $manager = new \Intervention\Image\ImageManager(new \Intervention\Image\Drivers\Gd\Driver());
                $image = $manager->read($value->getPathname());
                $image->scaleDown(width: 512, height: 512);
                $encoded = match (strtolower($value->extension())) {
                    'jpg', 'jpeg' => $image->toJpeg(70),
                    'png' => $image->toPng(),
                    default => throw new \RuntimeException('Unsupported offer image format.'),
                };
                $path = $directory . DIRECTORY_SEPARATOR . $filename;
                if (\Illuminate\Support\Facades\File::put($path, (string) $encoded) !== strlen((string) $encoded)) {
                    throw new \RuntimeException('Offer image could not be written.');
                }
                $this->attributes['image'] = $relativePath;
            } catch (\Throwable $exception) {
                \Illuminate\Support\Facades\File::delete($directory . DIRECTORY_SEPARATOR . $filename);
                report($exception);
                throw new \Illuminate\Http\Exceptions\HttpResponseException(
                    response()->json(['status' => false, 'data' => null, 'message' => 'Unable to store offer image. Please try again.'], 503)
                );
            }
            if ($previous) {
                $this->deleteFile($previous);
            }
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
