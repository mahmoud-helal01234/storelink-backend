<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOffer\StoreRequest;
use App\Http\Requests\StoreOffer\UpdateRequest;
use App\Http\Services\StoreOffersService;
use App\Http\Traits\ResponsesTrait;
use Illuminate\Http\Request;

class StoreOffersController extends Controller
{
    use ResponsesTrait;

    private $storeOffersService;

    public function __construct()
    {
        $this->storeOffersService = new StoreOffersService();
    }

    public function listActive(Request $request)
    {
        $validator = \Illuminate\Support\Facades\Validator::make($request->query(), [
            'category_id' => 'sometimes|required|integer|min:1',
            'store_id' => 'sometimes|required|integer|min:1',
            'branch_id' => 'sometimes|required|integer|min:1',
            'search' => 'sometimes|nullable|string|max:150',
            'lat' => 'required_with:long|numeric|between:-90,90',
            'long' => 'required_with:lat|numeric|between:-180,180',
        ]);
        if ($validator->fails()) {
            return $this->apiResponse(null, false, $validator->errors()->first(), 422);
        }
        $filters = $validator->validated();
        return $this->apiResponse($this->storeOffersService->listActive($filters['category_id'] ?? null, $filters));
    }

    public function listMine()
    {
        return $this->apiResponse($this->storeOffersService->listMine());
    }

    public function getForClient($id)
    {
        return $this->apiResponse($this->storeOffersService->getForClient($id));
    }

    public function create(StoreRequest $request)
    {
        return $this->apiResponse($this->storeOffersService->create($request->validated()));
    }

    public function update(UpdateRequest $request, $id)
    {
        return $this->apiResponse($this->storeOffersService->update($id, $request->validated()));
    }

    public function delete($id)
    {
        $this->storeOffersService->delete($id);
        return $this->apiResponse(null, true, __('deleted'));
    }

    public function recordClick($id)
    {
        return $this->apiResponse($this->storeOffersService->recordClick($id));
    }

    public function notifyFollowers($id)
    {
        return $this->apiResponse($this->storeOffersService->notifyFollowers($id));
    }
}
