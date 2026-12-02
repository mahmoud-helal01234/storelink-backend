<?php

namespace Tests\Feature;

use App\Models\StoreOffer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class OfferImageUploadTest extends TestCase
{
    public function test_offer_upload_creates_missing_directory_and_stores_real_images(): void
    {
        $original = public_path();
        $root = sys_get_temp_dir() . '/offer-upload-' . bin2hex(random_bytes(8));
        $this->app->instance('path.public', $root);
        try {
            foreach (['png', 'jpg'] as $extension) {
                $offer = new StoreOffer();
                $offer->image = UploadedFile::fake()->image('offer.' . $extension, 1200, 600);
                $path = $offer->image;
                $this->assertStringStartsWith('images/store_offers/', $path);
                $this->assertFileExists(public_path($path));
                $size = getimagesize(public_path($path));
                $this->assertSame(512, $size[0]);
                $this->assertSame(256, $size[1]);
            }
            $offer = new StoreOffer();
            $this->assertNull($offer->image);
        } finally {
            $this->app->instance('path.public', $original);
            File::deleteDirectory($root);
        }
    }
}
