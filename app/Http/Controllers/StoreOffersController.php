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
        return $this->apiResponse($this->storeOffersService->listActive($request->query('category_id')));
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
