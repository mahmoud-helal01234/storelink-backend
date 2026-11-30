<?php

namespace App\Http\Controllers;

use App\Http\Traits\LoggedInUserTrait;
use App\Models\Store;
use App\Models\StoreInteriorImage;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class StoreGalleryController extends Controller
{
    use LoggedInUserTrait;

    public function update(Request $request)
    {
        $user = $this->getLoggedInUser();
        abort_unless($user && $user->role === 'store', 403);
        $data = $request->validate([
            'base_image_ids' => 'required|string|max:4096',
            'manifest' => 'required|string|max:4096',
            'new_images' => 'sometimes|array|max:10',
            'new_images.*' => 'required|file|image|mimes:jpg,jpeg,png|max:10000',
        ]);
        $baseIds = $this->decodeList($data['base_image_ids'], 'base_image_ids');
        $manifest = $this->decodeList($data['manifest'], 'manifest');
        $uploads = array_values($data['new_images'] ?? []);
        if (count($baseIds) > 100 || count($manifest) < 5 || count($manifest) > 10) {
            throw ValidationException::withMessages(['manifest' => 'Gallery must contain 5 to 10 images.']);
        }
        $seenBase = [];
        foreach ($baseIds as $id) {
            if (!is_int($id) || $id < 1 || isset($seenBase[$id])) {
                throw ValidationException::withMessages(['base_image_ids' => 'Invalid image IDs.']);
            }
            $seenBase[$id] = true;
        }
        $retained = [];
        $usedUploads = [];
        foreach ($manifest as $entry) {
            $fields = is_object($entry) ? get_object_vars($entry) : [];
            if (count($fields) === 1 && isset($fields['id']) && is_int($fields['id'])
                && isset($seenBase[$fields['id']]) && !isset($retained[$fields['id']])) {
                $retained[$fields['id']] = true;
            } elseif (count($fields) === 1 && isset($fields['upload_index']) && is_int($fields['upload_index'])
                && isset($uploads[$fields['upload_index']]) && !isset($usedUploads[$fields['upload_index']])) {
                $usedUploads[$fields['upload_index']] = true;
            } else {
                throw ValidationException::withMessages(['manifest' => 'Invalid or duplicate gallery entry.']);
            }
        }
        if (count($usedUploads) !== count($uploads)) {
            throw ValidationException::withMessages(['manifest' => 'Every upload must appear exactly once.']);
        }

        $newPaths = [];
        try {
            $images = DB::transaction(function () use ($user, $baseIds, $manifest, $uploads, $retained, &$newPaths) {
                $store = Store::whereKey($user->id)->lockForUpdate()->firstOrFail();
                // Serialize updates with the legacy replacement operation as well.
                $existing = $store->interiorImages()->get();
                $currentIds = $existing->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ($currentIds !== $baseIds) {
                    throw new HttpResponseException($this->apiResponse(null, false, 'Gallery changed. Reload and try again.', 409));
                }
                $old = $existing->reject(fn ($image) => isset($retained[(int) $image->id]));
                foreach ($manifest as $position => $entry) {
                    if (isset($entry->id)) {
                        DB::table('store_interior_images')->where('store_id', $store->user_id)
                            ->where('id', $entry->id)->update(['sort_order' => $position, 'updated_at' => now()]);
                        continue;
                    }
                    $file = $uploads[$entry->upload_index];
                    // Never use the caller's filename or extension for a public file.
                    $extension = $file->getMimeType() === 'image/png' ? 'png' : 'jpg';
                    $path = 'images/stores/interior/'.Str::uuid().'.'.$extension;
                    $newPaths[] = $path;
                    File::ensureDirectoryExists(public_path('images/stores/interior'));
                    $image = (new ImageManager(new Driver()))->read($file)->scaleDown(width: 512, height: 512);
                    ($extension === 'png' ? $image->toPng() : $image->toJpeg(70))->save(public_path($path));
                    DB::table('store_interior_images')->insert([
                        'store_id' => $store->user_id, 'image_path' => $path,
                        'sort_order' => $position, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                if ($old->isNotEmpty()) {
                    StoreInteriorImage::where('store_id', $store->user_id)->whereIn('id', $old->modelKeys())->delete();
                    DB::afterCommit(function () use ($old) {
                        foreach ($old as $image) {
                            $this->deleteUnreferencedImage($image->image_path);
                        }
                    });
                }
                return $store->interiorImages()->get();
            });
        } catch (\Throwable $error) {
            foreach ($newPaths as $path) {
                $this->deleteUnreferencedImage($path);
            }
            throw $error;
        }
        return $this->apiResponse($images);
    }

    private function decodeList(string $json, string $field): array
    {
        try {
            $list = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            $list = null;
        }
        if (!is_array($list)) {
            throw ValidationException::withMessages([$field => 'Invalid gallery list.']);
        }
        return $list;
    }

    private function deleteUnreferencedImage($path): void
    {
        try {
            // Legacy paths outside the managed gallery directory are retained.
            if (is_string($path) && preg_match('#\Aimages/stores/interior/[a-zA-Z0-9_-]+\.(?:png|jpe?g)\z#iD', $path)
                && !StoreInteriorImage::where('image_path', $path)->exists()) {
                File::delete(public_path($path));
            }
        } catch (\Throwable $error) {
            Log::warning('Unable to remove unreferenced gallery image');
        }
    }
}
