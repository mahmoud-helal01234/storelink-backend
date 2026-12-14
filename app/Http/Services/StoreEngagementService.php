<?php

namespace App\Http\Services;

use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\ResponsesTrait;
use App\Models\Store;
use App\Models\StoreActivityEvent;
use App\Models\StoreFollower;
use App\Models\StoreReview;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class StoreEngagementService
{
    use LoggedInUserTrait, ResponsesTrait;

    public function trackActivity($storeId, array $data)
    {
        $store = $this->getStore($storeId);
        $user = $this->getLoggedInUser();
        StoreActivityEvent::create([
            'store_id' => $store->user_id,
            'client_id' => $user && $user->role === 'client' ? $user->id : null,
            'visitor_id' => $data['visitor_id'] ?? ($user ? 'user:' . $user->id : (string) \Illuminate\Support\Str::uuid()),
            'event' => $data['event'],
        ]);
        return ['recorded' => true];
    }

    public function follow($storeId)
    {
        $user = $this->requireClient();
        $store = $this->getStore($storeId);
        StoreFollower::firstOrCreate(['store_id' => $store->user_id, 'client_id' => $user->id]);
        return ['following' => true];
    }

    public function unfollow($storeId)
    {
        $user = $this->requireClient();
        StoreFollower::where('store_id', $storeId)->where('client_id', $user->id)->delete();
        return ['following' => false];
    }

    public function getFollowing()
    {
        $user = $this->requireClient();
        $following = StoreFollower::with(['store' => function ($query) use ($user) {
            $query->with(['branches', 'interiorImages', 'categories'])->withCustomerOffers()->withCount(['followers', 'reviews'])->withAvg('reviews', 'rating')
                ->withClientEngagement((int) $user->id);
        }])
            ->where('client_id', $user->id)
            ->orderByDesc('created_at')
            ->get();
        (new StoresWorkingHoursService())->attachToStores(
            new \Illuminate\Database\Eloquent\Collection($following->pluck('store')->filter()->all())
        );
        return $following;
    }

    public function upsertReview($storeId, array $data)
    {
        $user = $this->requireClient();
        $store = $this->getStore($storeId);
        return DB::transaction(function () use ($store, $user, $data) {
            // Serialize review writes for a store, including first-time inserts.
            Store::whereKey($store->user_id)->lockForUpdate()->firstOrFail();

            // Submissions without review_id always create a new review. Editing is
            // explicit and remains limited to the original five-minute window.
            if (isset($data['review_id'])) {
                $review = StoreReview::whereKey($data['review_id'])
                    ->where('store_id', $store->user_id)
                    ->where('client_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if ($review === null) {
                    throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
                }

                $now = now()->startOfSecond();
                $lastSavedAt = $review->updated_at ?? $review->created_at;
                if ($lastSavedAt === null || $now->gte($lastSavedAt->copy()->addMinutes(5))) {
                    throw new HttpResponseException($this->apiResponse(null, false, __('validation.review_edit_expired'), 422));
                }
            } else {
                $now = now()->startOfSecond();
                $review = new StoreReview([
                    'store_id' => $store->user_id,
                    'client_id' => $user->id,
                ]);
                $review->created_at = $now;
            }

            $review->fill([
                'rating' => $data['rating'],
                'comment' => $data['comment'] ?? null,
            ]);
            // Explicitly persist the timestamp even on an unchanged edit.
            $review->updated_at = $now;
            $review->save();

            return $review->fresh()->load('client:user_id,name');
        });
    }

    public function getMyReviews()
    {
        $user = $this->requireClient();
        return StoreReview::with('store:user_id,name_en,name_ar')
            ->where('client_id', $user->id)
            ->orderByDesc('updated_at')
            ->get();
    }

    public function getStoreReviews($storeId)
    {
        $store = $this->getStore($storeId);
        return StoreReview::with('client:user_id,name')
            ->where('store_id', $store->user_id)
            ->orderByDesc('created_at')
            ->get();
    }

    public function getStoreReviewsForOwner()
    {
        $user = $this->getLoggedInUser();
        if (!$user || $user->role !== 'store') {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.authorization.not_authorized'), 403));
        }
        return $this->getStoreReviews($user->id);
    }

    public function getStoreStatistics(?int $days = null)
    {
        $user = $this->getLoggedInUser();
        if (!$user || $user->role !== 'store') {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.authorization.not_authorized'), 403));
        }

        $storeId = $user->id;
        $end = now();
        $start = $days === null ? null : $end->copy()->startOfDay()->subDays($days - 1);
        $eventQuery = StoreActivityEvent::where('store_id', $storeId);
        if ($start !== null) {
            $eventQuery->whereBetween('created_at', [$start, $end]);
        }
        $events = (clone $eventQuery)
            ->select('event', DB::raw('COUNT(*) as total'))
            ->groupBy('event')
            ->pluck('total', 'event');

        $storeOffers = $user->store->offers()->orderByDesc('created_at')->get();
        $offerIds = $storeOffers->modelKeys();
        $interactions = DB::table('store_offer_interactions')
            ->whereIn('store_offer_id', $offerIds)
            ->when($start !== null, fn ($query) => $query->whereBetween('created_at', [$start, $end]))
            ->select('store_offer_id', 'event', DB::raw('COUNT(*) as total'))
            ->groupBy('store_offer_id', 'event')->get()->groupBy('store_offer_id');
        $recipients = DB::table('store_offer_notification_recipients')
            ->whereIn('store_offer_id', $offerIds)
            ->when($start !== null, fn ($query) => $query->whereBetween('sent_at', [$start, $end]))
            ->select('store_offer_id', DB::raw('COUNT(*) as total'))
            ->groupBy('store_offer_id')->pluck('total', 'store_offer_id');

        $offers = $storeOffers->map(function ($offer) use ($interactions, $recipients) {
            $counts = $interactions->get($offer->id, collect())->pluck('total', 'event');
            return [
                'id' => $offer->id,
                'name_ar' => $offer->name_ar,
                'name_en' => $offer->name_en,
                'view_count' => (int) ($counts['view'] ?? 0),
                'click_count' => (int) ($counts['click'] ?? 0),
                'notification_recipient_count' => (int) ($recipients[$offer->id] ?? 0),
            ];
        });

        $result = [
            'store_view_count' => (int) ($events['view'] ?? 0),
            'contact_click_count' => (int) ($events['facebook_click'] ?? 0)
                + (int) ($events['instagram_click'] ?? 0)
                + (int) ($events['website_click'] ?? 0)
                + (int) ($events['whatsapp_click'] ?? 0)
                + (int) ($events['phone_click'] ?? 0),
            'contact_clicks' => [
                'facebook' => (int) ($events['facebook_click'] ?? 0),
                'instagram' => (int) ($events['instagram_click'] ?? 0),
                'website' => (int) ($events['website_click'] ?? 0),
                'whatsapp' => (int) ($events['whatsapp_click'] ?? 0),
                'phone' => (int) ($events['phone_click'] ?? 0),
            ],
            'location_click_count' => (int) ($events['location_click'] ?? 0),
            'follower_count' => StoreFollower::where('store_id', $storeId)->count(),
            'offers' => $offers,
        ];

        if ($start !== null) {
            $dailyCounts = (clone $eventQuery)->where('event', 'view')
                ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
                ->groupByRaw('DATE(created_at)')->pluck('total', 'day');
            $dailyViews = [];
            for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
                $key = $date->toDateString();
                $dailyViews[] = ['date' => $key, 'view_count' => (int) ($dailyCounts[$key] ?? 0)];
            }
            $previousStart = $start->copy()->subDays($days);
            $previousViews = StoreActivityEvent::where('store_id', $storeId)->where('event', 'view')
                ->where('created_at', '>=', $previousStart)->where('created_at', '<', $start)->count();
            $result['period'] = ['days' => $days, 'from' => $start->toDateString(), 'to' => $end->toDateString()];
            $result['daily_views'] = $dailyViews;
            $result['new_follower_count'] = StoreFollower::where('store_id', $storeId)
                ->whereBetween('created_at', [$start, $end])->count();
            $result['previous_store_view_count'] = $previousViews;
            $result['store_view_growth_percentage'] = $previousViews > 0
                ? round(($result['store_view_count'] - $previousViews) * 100 / $previousViews, 2) : null;
        }
        return $result;
    }

    private function getStore($storeId)
    {
        $store = Store::find($storeId);
        if ($store === null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
        }
        return $store;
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
