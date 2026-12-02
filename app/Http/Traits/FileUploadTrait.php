<?php

namespace App\Http\Traits;

use Illuminate\Support\Facades\File;

trait FileUploadTrait
{
    protected function uploadFile($file, $location, $imagePath = null)
    {

        $file_original_name = $file->getClientOriginalName();
        $file_original_extension = strtolower($file->extension());
        $file_unique_name = (string) \Illuminate\Support\Str::uuid() . '.' . $file_original_extension;
        $new_path = $location;
        $folder_path = public_path($new_path);
        if (!File::isDirectory($folder_path)) {
            File::ensureDirectoryExists($folder_path);
        }

        // Compress images, otherwise upload normally
        if (in_array($file_original_extension, ['jpg', 'jpeg', 'png', 'webp'])) {

            $manager = new \Intervention\Image\ImageManager(
                new \Intervention\Image\Drivers\Gd\Driver()
            );

            $image = $manager->read($file);

             $image->scaleDown(
                width: 512,
                height: 512
            );

            $path = $folder_path . DIRECTORY_SEPARATOR . $file_unique_name;

            match ($file_original_extension) {
                'jpg', 'jpeg' => $image->toJpeg(70)->save($path),
                'png'         => $image->toPng()->save($path),
                'webp'        => $image->toWebp(70)->save($path),
            };
        } else {
            $file->move($folder_path, $file_unique_name);
        }
        if ($imagePath) {
            File::delete(public_path($imagePath));
        }
        return $new_path . '/' . $file_unique_name;
    }

    public function deleteFile($filePath)
    {
        if ($filePath) {
            $img = public_path($filePath);
            File::delete($img);
        }
    }
}
