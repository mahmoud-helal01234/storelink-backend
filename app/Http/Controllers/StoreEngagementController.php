<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreActivityRequest;
use App\Http\Requests\StoreReviewRequest;
use App\Http\Services\StoreEngagementService;
use App\Http\Traits\ResponsesTrait;

class StoreEngagementController extends Controller
{
    use ResponsesTrait;

    private $storeEngagementService;

    public function __construct()
    {
        $this->storeEngagementService = new StoreEngagementService();
    }

    public function trackActivity(StoreActivityRequest $request, $storeId)
    {
        return $this->apiResponse($this->storeEngagementService->trackActivity($storeId, $request->validated()));
    }

    public function follow($storeId)
    {
        return $this->apiResponse($this->storeEngagementService->follow($storeId));
    }

    public function unfollow($storeId)
    {
        return $this->apiResponse($this->storeEngagementService->unfollow($storeId));
    }

    public function getFollowing()
    {
        return $this->apiResponse($this->storeEngagementService->getFollowing());
    }

    public function review(StoreReviewRequest $request, $storeId)
    {
        return $this->apiResponse($this->storeEngagementService->upsertReview($storeId, $request->validated()));
    }

    public function getMyReviews()
    {
        return $this->apiResponse($this->storeEngagementService->getMyReviews());
    }

    public function getStoreReviews($storeId)
    {
        return $this->apiResponse($this->storeEngagementService->getStoreReviews($storeId));
    }

    public function getStoreReviewsForOwner()
    {
        return $this->apiResponse($this->storeEngagementService->getStoreReviewsForOwner());
    }

    public function getStoreStatistics()
    {
        return $this->apiResponse($this->storeEngagementService->getStoreStatistics());
    }
}
