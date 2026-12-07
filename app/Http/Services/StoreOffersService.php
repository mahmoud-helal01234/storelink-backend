<?php

namespace App\Http\Services;

use App\Http\Traits\FileUploadTrait;
use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\NotificationTrait;
use App\Http\Traits\ResponsesTrait;
use App\Models\Store;
use App\Models\StoreFollower;
use App\Models\StoreOffer;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class StoreOffersService
{
    use FileUploadTrait, LoggedInUserTrait, NotificationTrait, ResponsesTrait;

    public function listActive($categoryId = null, array $filters = [])
    {
        $offers = StoreOffer::with(['store:user_id,name_en,name_ar', 'category', 'branches'])
            ->whereHas('store.user', fn ($query) => $query->where('active', 1))
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->when($categoryId !== null, fn ($query) => $query->where('category_id', $categoryId))
            ->when(isset($filters['store_id']), fn ($query) => $query->where('store_id', $filters['store_id']))
            ->when(isset($filters['branch_id']), fn ($query) => $query->whereHas('branches', fn ($branches) =>
                $branches->where('store_branches.id', $filters['branch_id'])))
            ->when(isset($filters['search']) && trim($filters['search']) !== '', function ($query) use ($filters) {
                $term = '%' . trim($filters['search']) . '%';
                $query->where(function ($matches) use ($term) {
                    $matches->where('name_ar', 'like', $term)->orWhere('name_en', 'like', $term)
                        ->orWhere('details_ar', 'like', $term)->orWhere('details_en', 'like', $term)
                        ->orWhereHas('store', fn ($store) => $store->where('name_ar', 'like', $term)->orWhere('name_en', 'like', $term));
                });
            })
            ->orderBy('ends_at')->orderBy('id')
            ->get(['id', 'store_id', 'category_id', 'name_ar', 'name_en', 'image', 'details_ar', 'details_en', 'starts_at', 'ends_at', 'offer_type', 'display_value', 'buy_quantity', 'free_quantity']);

        $hasLocation = isset($filters['lat'], $filters['long']);
        foreach ($offers as $offer) {
            $nearest = null;
            $distance = null;
            if ($hasLocation) {
                foreach ($offer->branches as $branch) {
                    if (isset($filters['branch_id']) && (int) $branch->id !== (int) $filters['branch_id']) {
                        continue;
                    }
                    if (!is_numeric($branch->lat) || !is_numeric($branch->long)
                        || abs((float) $branch->lat) > 90 || abs((float) $branch->long) > 180) {
                        continue;
                    }
                    $km = $this->distanceKm((float) $filters['lat'], (float) $filters['long'], (float) $branch->lat, (float) $branch->long);
                    if ($distance === null || $km < $distance || ($km === $distance && $branch->id < $nearest->id)) {
                        $distance = $km;
                        $nearest = $branch;
                    }
                }
            }
            $offer->setAttribute('distance', $distance === null ? null : round($distance, 3));
            $offer->setAttribute('nearest_branch', $nearest);
        }
        return $hasLocation
            ? $offers->sortBy(fn ($offer) => $offer->distance ?? INF)->values()
            : $offers;
    }

    private function distanceKm(float $lat, float $long, float $branchLat, float $branchLong): float
    {
        $a = sin(deg2rad($branchLat - $lat) / 2) ** 2
            + cos(deg2rad($lat)) * cos(deg2rad($branchLat)) * sin(deg2rad($branchLong - $long) / 2) ** 2;
        return 6371 * 2 * asin(sqrt(max(0, min(1, $a))));
    }

    public function listMine()
    {
        $storeId = $this->requireStore()->id;
        return StoreOffer::with(['branches', 'category'])
            ->where('store_id', $storeId)
            ->orderByDesc('created_at')
            ->get();
    }

    public function getForClient($id)
    {
        $user = $this->requireClient();
        $offer = StoreOffer::with(['store:user_id,name_en,name_ar,first_phone_number,whatsapp_number', 'branches', 'category'])
            ->whereHas('store.user', fn ($query) => $query->where('active', 1))
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->find($id);
        if ($offer === null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
        }

        $this->recordInteraction($offer, $user->id, 'view');

        return [
            'id' => $offer->id,
            'name_ar' => $offer->name_ar,
            'name_en' => $offer->name_en,
            'image' => $offer->image,
            'details_ar' => $offer->details_ar,
            'details_en' => $offer->details_en,
            'starts_at' => $offer->starts_at,
            'ends_at' => $offer->ends_at,
            'offer_type' => $offer->offer_type,
            'display_value' => $offer->display_value,
            'category' => $offer->category,
            'store' => [
                'id' => $offer->store->user_id,
                'name_en' => $offer->store->name_en,
                'name_ar' => $offer->store->name_ar,
                'phone' => $offer->store->first_phone_number,
                'whatsapp_number' => $offer->store->whatsapp_number,
            ],
            'participating_branches' => $offer->branches,
            'status' => $offer->status,
            'buy_quantity' => $offer->buy_quantity,
            'free_quantity' => $offer->free_quantity,
        ];
    }

    public function create(array $data)
    {
        $storeId = $this->requireStore()->id;
        $branchIds = $data['branches'] ?? [];
        unset($data['branches']);
        $this->assertCategoryBelongsToStore($data['category_id'], $storeId);
        $data['store_id'] = $storeId;

        $data = $this->normalizeOfferQuantities($data);
        $this->assertOfferValue($data['offer_type'], $data['display_value']);

        return DB::transaction(function () use ($data, $branchIds, $storeId) {
            Store::whereKey($storeId)->lockForUpdate()->firstOrFail();
            $this->assertBranchesBelongToStore($branchIds, $storeId);
            $offer = StoreOffer::create($data);
            $offer->branches()->sync($branchIds);
            return $offer->load(['branches', 'category']);
        });
    }

    public function update($id, array $data)
    {
        $storeId = $this->requireStore()->id;

        return DB::transaction(function () use ($id, $data, $storeId) {
            Store::whereKey($storeId)->lockForUpdate()->firstOrFail();
            $offer = $this->getOwnedOffer($id, $storeId);
            $branchIds = $data['branches'] ?? null;
            $categoryId = $data['category_id'] ?? null;
            unset($data['branches']);

            $startsAt = $data['starts_at'] ?? $offer->starts_at;
            $endsAt = $data['ends_at'] ?? $offer->ends_at;
            if (Carbon::parse($endsAt)->lessThanOrEqualTo(Carbon::parse($startsAt))) {
                throw new HttpResponseException($this->apiResponse(null, false, 'The end date must be after the start date.', 422));
            }

            if ($branchIds !== null) {
                $this->assertBranchesBelongToStore($branchIds, $storeId);
            }
            if ($categoryId !== null) {
                $this->assertCategoryBelongsToStore($categoryId, $storeId);
            }

            $data = $this->normalizeOfferQuantities($data, $offer);
            $this->assertOfferValue($data['offer_type'] ?? $offer->offer_type, $data['display_value'] ?? $offer->display_value);
            $offer->update($data);
            if ($branchIds !== null) {
                $offer->branches()->sync($branchIds);
            }
            return $offer->fresh()->load(['branches', 'category']);
        });
    }

    public function delete($id)
    {
        $offer = $this->getOwnedOffer($id, $this->requireStore()->id);
        $this->deleteFile($offer->image);
        $offer->delete();
    }

    public function recordClick($id)
    {
        $user = $this->requireClient();
        $offer = $this->getActiveOffer($id);
        $this->recordInteraction($offer, $user->id, 'click');
        return ['recorded' => true];
    }

    public function notifyFollowers($id)
    {
        $storeId = $this->requireStore()->id;

        // Serialize requests for the same offer; retry only recipients not recorded as sent.
        return DB::transaction(function () use ($id, $storeId) {
            $offer = StoreOffer::where('store_id', $storeId)->lockForUpdate()->find($id);
            if ($offer === null) {
                throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
            }

            $recipients = User::join('store_follows', 'store_follows.client_id', '=', 'users.id')
                ->where('store_follows.store_id', $storeId)
                ->where('users.active', 1)
                ->where('users.role', 'client')
                ->whereNotExists(function ($query) use ($offer) {
                    $query->selectRaw('1')->from('store_offer_notification_recipients')
                        ->where('store_offer_id', $offer->id)
                        ->whereColumn('client_id', 'users.id');
                })
                ->select('users.id', 'users.one_signal_device_id')
                ->get();

            if ($recipients->isNotEmpty()) {
                $payload = [
                    'title_en' => mb_substr($offer->name_en, 0, 50),
                    'title_ar' => mb_substr($offer->name_ar, 0, 50),
                    'body_en' => mb_substr($offer->details_en, 0, 150),
                    'body_ar' => mb_substr($offer->details_ar, 0, 150),
                    'notification_type' => 'store_offer',
                    'store_offer_id' => $offer->id,
                    'store_id' => $storeId,
                ];
                // Inbox entries exist even for followers without push permission.
                $subscriptions = $recipients->pluck('one_signal_device_id')
                    ->filter(fn ($id) => is_string($id) && trim($id) !== '')
                    ->unique()->values()->all();
                $createdAt = now();
                foreach ($recipients->chunk(500) as $chunk) {
                    DB::table('notifications')->insert($chunk->map(fn ($recipient) => [
                        'user_id' => $recipient->id,
                        'title_en' => $payload['title_en'], 'title_ar' => $payload['title_ar'],
                        'body_en' => $payload['body_en'], 'body_ar' => $payload['body_ar'],
                        'created_at' => $createdAt, 'updated_at' => $createdAt, 'read_at' => null,
                    ])->all());
                }
                // Never send to All when no eligible subscription exists.
                // A provider failure rolls back inbox and deduplication records for retry.
                if ($subscriptions !== []) {
                    $this->sendNotification($payload, $subscriptions, 'client');
                }

                $sentAt = now();
                foreach ($recipients->chunk(500) as $chunk) {
                    DB::table('store_offer_notification_recipients')->insertOrIgnore(
                        $chunk->map(fn ($recipient) => [
                            'store_offer_id' => $offer->id,
                            'client_id' => $recipient->id,
                            'sent_at' => $sentAt,
                        ])->all()
                    );
                }
            }

            // Unique notified followers (inbox, plus push when a subscription exists), not delivery receipts.
            return ['recipient_count' => DB::table('store_offer_notification_recipients')->where('store_offer_id', $offer->id)->count()];
        });
    }

    private function normalizeOfferQuantities(array $data, ?StoreOffer $existing = null): array
    {
        $type = $data['offer_type'] ?? $existing?->offer_type;
        $hasBuy = array_key_exists('buy_quantity', $data);
        $hasFree = array_key_exists('free_quantity', $data);
        if ($type !== 'pieces') {
            if ($hasBuy || $hasFree) {
                throw new HttpResponseException($this->apiResponse(null, false, 'Quantities are only supported for pieces offers.', 422));
            }
            if ($existing?->offer_type === 'pieces') {
                $data['buy_quantity'] = null;
                $data['free_quantity'] = null;
            }
            if (!isset($data['display_value']) && ($existing === null || $existing->offer_type !== $type)) {
                throw new HttpResponseException($this->apiResponse(null, false, 'Display value is required for this offer type.', 422));
            }
            return $data;
        }

        $buy = $data['buy_quantity'] ?? $existing?->buy_quantity;
        $free = $data['free_quantity'] ?? $existing?->free_quantity;
        if ($hasBuy || $hasFree || $buy !== null || $free !== null) {
            if ($buy === null || $free === null) {
                throw new HttpResponseException($this->apiResponse(null, false, 'Both buy_quantity and free_quantity are required.', 422));
            }
            // Legacy edits to display_value map to the free quantity for a structured pieces offer.
            if (!$hasFree && isset($data['display_value'])) {
                $free = $data['display_value'];
            }
            if ((float) $free < 1 || (float) $free > 99999999 || floor((float) $free) !== (float) $free) {
                throw new HttpResponseException($this->apiResponse(null, false, 'Free quantity must be a positive whole number.', 422));
            }
            if ($hasFree && isset($data['display_value']) && (float) $data['display_value'] !== (float) $free) {
                throw new HttpResponseException($this->apiResponse(null, false, 'Display value must match free_quantity for pieces offers.', 422));
            }
            $data['buy_quantity'] = (int) $buy;
            $data['free_quantity'] = (int) $free;
            $data['display_value'] = (int) $free;
        } elseif (!isset($data['display_value']) && ($existing === null || $existing->offer_type !== 'pieces')) {
            throw new HttpResponseException($this->apiResponse(null, false, 'Provide both quantities or a legacy display value.', 422));
        }
        return $data;
    }

    private function assertOfferValue($type, $value)
    {
        if (($type === 'percentage' && (float) $value > 100)
            || ($type === 'pieces' && floor((float) $value) !== (float) $value)) {
            throw new HttpResponseException($this->apiResponse(null, false, 'Invalid display value for the selected offer type.', 422));
        }
    }

    private function recordInteraction(StoreOffer $offer, $clientId, $event)
    {
        $visitorId = 'user:' . $clientId;
        DB::table('store_offer_interactions')->insertOrIgnore([
            'store_offer_id' => $offer->id,
            'client_id' => $clientId,
            'visitor_id' => $visitorId,
            'event' => $event,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function getActiveOffer($id)
    {
        $offer = StoreOffer::whereHas('store.user', fn ($query) => $query->where('active', 1))
            ->where('starts_at', '<=', now())->where('ends_at', '>=', now())->find($id);
        if ($offer === null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
        }
        return $offer;
    }

    private function getOwnedOffer($id, $storeId)
    {
        $offer = StoreOffer::where('store_id', $storeId)->find($id);
        if ($offer === null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
        }
        return $offer;
    }

    private function assertBranchesBelongToStore(array $branchIds, $storeId)
    {
        $count = DB::table('store_branches')->where('store_id', $storeId)->whereIn('id', $branchIds)->count();
        if ($count !== count(array_unique($branchIds))) {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.authorization.not_authorized'), 403));
        }
    }

    private function assertCategoryBelongsToStore($categoryId, $storeId)
    {
        $assigned = DB::table('store_category')
            ->where('store_id', $storeId)
            ->where('category_id', $categoryId)
            ->exists();
        if (!$assigned) {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.authorization.not_authorized'), 403));
        }
    }

    private function requireStore()
    {
        $user = $this->getLoggedInUser();
        if (!$user || $user->role !== 'store') {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.authorization.not_authorized'), 403));
        }
        return $user;
    }

    private function requireClient()
    {
        $user = $this->getLoggedInUser();
        if (!$user || $user->role !== 'client') {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.authorization.not_authorized'), 403));
        }
        return $user;
    }
}
