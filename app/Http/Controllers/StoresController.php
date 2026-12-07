<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\VerifyOTPRequest;
use App\Http\Requests\Client\StoreRegisterRequest;
use App\Http\Requests\Store\StoreSocialLoginRequest;
use App\Http\Requests\Store\UpdateStoreProfileRequest;
use App\Http\Requests\Store\StoreListRequest;
use App\Http\Services\StoresService;
use App\Http\Traits\FileUploadTrait;
use App\Http\Traits\ResponsesTrait;

class StoresController extends Controller
{

    use ResponsesTrait;
    use FileUploadTrait;

    private $storesService;
    public function __construct()
    {

        $this->storesService = new StoresService();
    }

    public function socialLogin(StoreSocialLoginRequest $request)
    {

        $user = $request->validated();
        $response = $this->storesService->socialLogin($user);
        return $this->apiResponse($response, true, __('success.login'));
    }
    
    public function mockLogin()
    {

        $response = $this->storesService->mockLogin();
        return $this->apiResponse($response, true, __('success.login'));
    }

    public function me()
    {

        $client = $this->storesService->me();
        return $this->apiResponse($client);
    }

    public function updateProfile(UpdateStoreProfileRequest $request)
    {

        $store = $request->validated();
        $this->storesService->updateProfile($store);

        return $this->apiResponse(status: true, message: __('success.updated'));
    }

    public function verifyOTP(VerifyOTPRequest $request)
    {

        $user = $this->storesService->verifyOTP($request->validated());
        return $this->apiResponse($user);
    }


    public function login(LoginRequest $request)
    {

        $user = $request->validated();
        $LoggedInUser = $this->storesService->login($user);
        return $this->apiResponse($LoggedInUser, true, __('success.login'));
    }

    public function register(StoreRegisterRequest $request)
    {

        $user = $request->validated();
        $CreatedUser = $this->storesService->register($user);

        return $this->apiResponse($CreatedUser, true, __('success.register'));
    }

    public function get(StoreListRequest $request)
    {
        $location = $request->validated();
        $store = $this->storesService->get($location['lat'] ?? null, $location['long'] ?? null, $location['search'] ?? null, $location['category_id'] ?? null, $location['store_id'] ?? null);
        return $this->apiResponse($store);
    }

    public function getById($id)
    {

        $store = $this->storesService->getById($id);
        return $this->apiResponse($store);
    }

    public function selectStores()
    {

        $stores = $this->storesService->selectStores(companyId: request('company_id'), haveSubStores: request('have_sub_stores'), parentId: request('parent_id'));
        return $this->apiResponse($stores);
    }

    public function create(StoreRequest $request)
    {

        $store = $request->validated();
        $createdStore = $this->storesService->create($store);
        return $this->apiResponse($createdStore);
    }

    public function update(UpdateRequest $request)
    {

        $store = $request->validated();
        $updatedStore = $this->storesService->update($store);
        return $this->apiResponse($updatedStore);
    }

    public function delete($id)
    {

        $this->storesService->delete($id);
        return $this->apiResponse(null, true, __('deleted'));
    }
}
