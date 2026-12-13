<?php

namespace App\Http\Services;

use App\Http\Resources\Auth\StoreLoginResource;
use App\Http\Services\Users\AuthService;
use App\Http\Traits\ArraySliceTrait;
use App\Http\Traits\FileUploadTrait;
use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\ResponsesTrait;
use App\Models\ConfirmationCode;
use App\Models\DriversApp\UserDeviceToken;
use App\Models\Store;
use App\Models\StoreInteriorImage;
use App\Models\User;
use Exception;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Laravel\Socialite\Facades\Socialite;
use Tymon\JWTAuth\Facades\JWTAuth;

class StoresService
{

    use ResponsesTrait;
    use FileUploadTrait;
    use ArraySliceTrait;
    use LoggedInUserTrait;

    public function me()
    {

        $user = $this->getLoggedInUser();
        if (!$this->isLoggedInUserStore()) {
            throw new HttpResponseException($this->apiResponse(null, false, __('unauthorized')));
        }

        $user->store?->load(['branches', 'interiorImages', 'categories']);
        return $user;
    }

    public function updateProfile($request)
    {

        $storeId = $this->getLoggedInUser()->id;
        $store = $this->getById($storeId);
        if (isset($request['password']) && $request['password'] !== null
            && !Hash::check($request['current_password'], $store->user->password)) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.current_password')));
        }
        $newStore = $this->array_slice_assoc($request, [
            'name_en',
            'name_ar',
            'delivery_charge',
            'lat',
            'long',
            'address_ar',
            'address_en',
            'first_phone_number',
            'second_phone_number',
            'whatsapp_number',
            'telegram_number',
            'delivery_type'
            , 'description_ar', 'description_en', 'facebook_url', 'instagram_url', 'website_url'
        ]);


        if (isset($request['logo_image']) && $request['logo_image'] != null && !str_starts_with($request['logo_image'], 'http')) {
            $newStore['logo_image'] = $request['logo_image'];
        }

        if (isset($request['cover_image']) && $request['cover_image'] != null && !str_starts_with($request['cover_image'], 'http')) {
            $newStore['cover_image'] = $request['cover_image'];
        }

        DB::transaction(function () use ($store, $newStore, $request) {
            if ($newStore !== []) {
                $store->update($newStore);
            }
            if (isset($request['category_id'])) {
                $store->categories()->syncWithoutDetaching([$request['category_id']]);
            }
        });
        if (isset($request['interior_images'])) {
            $this->replaceInteriorImages($store->user_id, $request['interior_images']);
        }

        // update user
        $newUser = [];
        if($store->user->is_social == 0) {
            $newUser = $this->array_slice_assoc($request, ['name']);

            if (isset($request['password']) && $request['password'] != null)
                $newUser['password'] = $request['password'];
        }
        
        if (isset($request['lat'], $request['long'], $request['address_ar'], $request['address_en'], $request['delivery_charge'], $request['delivery_type'])) {
            $newUser['is_profile_completed'] = 1;
        }
        if ($newUser !== []) {
            $store->user->update($newUser);
        }
        return;
    }

    public function verifyOTP($request)
    {
        DB::beginTransaction();
        $email = $request['email'];
        $otp = $request['otp'];
        $ConfirmationCode = ConfirmationCode::where(['email' => $email, 'code' => $otp, 'active' => 1])->get()->first();
        if ($ConfirmationCode == null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('invalid otp')));
        }
        if ($ConfirmationCode->created_at->addMinutes(5)->isPast()) {
            throw new HttpResponseException($this->apiResponse(null, false, __('otp expired')));
        }

        $ConfirmationCode->active = 0;
        $ConfirmationCode->save();
        $user = User::where('email', $email)->first();
        $user->is_verified = 1;
        $user->save();
        if ($user == null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('user not found')));
        }
        $token = JWTAuth::fromUser($user);
        $user['token'] = $token;
        DB::commit();

        return $user;
    }

    public function register($request)
    {

        DB::beginTransaction();
        // 1- create user
        $newUser = $this->array_slice_assoc($request, ['email', 'password']);
        $newUser['role'] = 'store';
        $newUser['active'] = 0;
        $newUser['is_social'] = 0;
        $newUser['is_profile_completed'] = 1;

        // user registered before (e.g. social login) but didn't complete profile -> overwrite old data
        $user = User::where('email', $newUser['email'])
            ->where('role', 'store')
            ->where('is_profile_completed', 0)
            ->first();

        if ($user != null) {
            User::where('id', $user->id)->delete();
            Store::where('user_id', $user->id)->delete();
        } 
        
        $user = User::create($newUser);
        

        // 2- create store with user_id
        $store = $this->array_slice_assoc($request, [
            'name_en',
            'name_ar',
            'logo_image',
            'cover_image',
            'delivery_charge',
            'lat',
            'long',
            'address_ar',
            'address_en',
            'first_phone_number',
            'second_phone_number',
            'whatsapp_number',
            'telegram_number',
            'delivery_type',
            'description_ar',
            'description_en',
            'facebook_url',
            'instagram_url',
            'website_url',
        ]);

        $store['user_id'] = $user->id;
        $createdStore = Store::create($store);
        if (isset($request['category_id'])) {
            $createdStore->categories()->syncWithoutDetaching([$request['category_id']]);
        }
        if (isset($request['interior_images'])) {
            $this->replaceInteriorImages($createdStore->user_id, $request['interior_images']);
        }

        // 3- create token for user
        $credentials =  ['email' => $user['email'], 'password' => $request['password']];


        DB::commit();

        $user->token = Auth::guard('authenticate')->attempt($credentials);

        return StoreLoginResource::make($user);
    }

    public function login($user)
    {

        $credentials = $this->array_slice_assoc($user, ['email', 'password']);

        $token = Auth::guard('authenticate')->attempt($credentials);

        if (!$token || !$this->isLoggedInUserStore()) {

            throw new HttpResponseException($this->apiResponse(null, false, __('wrong email or password')));
        }

        $authUser = Auth::guard('authenticate')->user();

        if ($authUser->active == 0) {
            throw new HttpResponseException($this->apiResponse(["is_active" => 0], false, __('account not active')));
        }

        if ($authUser->is_verified == 0) {
            // send otp to user's email
            $authService = new AuthService();
            $otp = $authService->sendOTP($authUser->email);
            throw new HttpResponseException($this->apiResponse(["is_verified" => 0, "otp" => $otp], false, __('account not verified')));
        }

        if (isset($user['device_token']) &&  $user['device_token'] != null) {
            UserDeviceToken::create([

                'user_id' => $authUser->id,
                'device_token' => $user['device_token'],
            ]);
        }

        $authUser['token'] = $token;
        return $authUser;
    }

    public function getStoreIdByUserId($userId)
    {

        Log::info("start get stores");

        $store = Store::where('user_id', $userId)->
            // with('')
            // ->when($storeId != null,
            // function ($query) use($storeId){
            //     return $query->where('store_id',$storeId);
            // })->
            get()->first();
        return $store->user_id;
    }

    public function get($latitude = null, $longitude = null, $search = null, $categoryId = null, $storeId = null)
    {
        $viewer = $this->getLoggedInUser();
        $clientId = $viewer && $viewer->role === 'client' && (int) $viewer->active === 1
            ? (int) $viewer->id : null;

        $stores = Store::query()
            ->with(['user', 'branches', 'interiorImages', 'categories'])
            ->withCustomerOffers()
            ->when($storeId !== null, fn ($query) => $query->where('stores.user_id', $storeId))
            ->withCount(['followers', 'reviews'])
            ->withAvg('reviews', 'rating')
            ->withClientEngagement($clientId);

        if (!$this->isLoggedInUserAdmin()) {
            $stores->whereHas('user', function ($query) {
                $query->where('active', 1);
            });
        }

        if ($categoryId !== null) {
            $stores->whereHas('categories', function ($query) use ($categoryId) {
                $query->where('categories.id', $categoryId);
            });
        }

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $stores->where(function ($query) use ($term) {
                $query->where('stores.name_ar', 'like', $term)
                    ->orWhere('stores.name_en', 'like', $term);
            });
        }

        if ($latitude === null || $longitude === null) {
            return (new StoresWorkingHoursService())->attachToStores($stores->get());
        }

        $distanceSql = '(6371 * acos(least(1, cos(radians(?)) * cos(radians(lat)) * cos(radians(`long`) - radians(?)) + sin(radians(?)) * sin(radians(lat)))))';
        $mainLocations = DB::table('stores')
            ->selectRaw('user_id as store_id')
            ->selectRaw($distanceSql . ' as distance', [$latitude, $longitude, $latitude]);
        $branchLocations = DB::table('store_branches')
            ->select('store_id')
            ->selectRaw($distanceSql . ' as distance', [$latitude, $longitude, $latitude]);
        $locations = $mainLocations->unionAll($branchLocations);
        $nearestLocations = DB::query()->fromSub($locations, 'store_locations')
            ->select('store_id')
            ->selectRaw('MIN(distance) as distance')
            ->groupBy('store_id');

        $results = $stores->joinSub($nearestLocations, 'nearest_location', function ($join) {
            $join->on('stores.user_id', '=', 'nearest_location.store_id');
        })
            ->addSelect('nearest_location.distance')
            ->orderBy('nearest_location.distance')
            ->get();

        return (new StoresWorkingHoursService())->attachToStores($results);
    }

    private function replaceInteriorImages($storeId, array $images)
    {
        $newPaths = [];
        try {
            DB::transaction(function () use ($storeId, $images, &$newPaths) {
                Store::whereKey($storeId)->lockForUpdate()->firstOrFail();
                $oldImages = StoreInteriorImage::where('store_id', $storeId)->get();

                foreach ($images as $image) {
                    $newImage = new StoreInteriorImage(['store_id' => $storeId, 'image_path' => $image]);
                    $newPaths[] = $newImage->image_path;
                    $newImage->save();
                }

                StoreInteriorImage::where('store_id', $storeId)
                    ->whereIn('id', $oldImages->modelKeys())->delete();
                DB::afterCommit(function () use ($oldImages) {
                    foreach ($oldImages as $oldImage) {
                        try {
                            $this->deleteFile($oldImage->image_path);
                        } catch (\Throwable $exception) {
                            Log::warning('Unable to remove replaced store image', ['store_image_id' => $oldImage->id]);
                        }
                    }
                });
            });
        } catch (\Throwable $exception) {
            foreach ($newPaths as $path) {
                $this->deleteFile($path);
            }
            throw $exception;
        }
    }

    public function getById($id)
    {

        Log::info("start get store by id");


        $store = Store::find($id);

        if ($store == null)
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist')));
        return $store;
    }





    public function create($store)
    {

        try {
            Log::info("start create store");

            return Store::create($store);
        } catch (\Exception $ex) {

            throw new HttpResponseException($this->apiResponse(status: false));;
        }
    }


    public function update($newStore)
    {

        Log::info("start update store");

        $store = $this->getById($newStore['id']);


        try {
            $store->update($newStore);
            return $store;
        } catch (\Exception $ex) {

            throw new HttpResponseException($this->apiResponse(status: false));;
        }
    }

    public function delete($id)
    {

        Log::info("start delete store");

        $store = $this->getById($id);

        try {

            $store->delete();
        } catch (\Exception $ex) {

            throw new HttpResponseException($this->apiResponse(null, false, __('validation.cannot_delete')));
        }
    }



    public function deleteChildren($mainStoreId = null)
    {
        $stores = Store::where('main_store_id', $mainStoreId)->get();


        foreach ($stores as $store) {

            $store->delete();
        }
    }

    public function socialLogin($data)
    {

        $providerUser = match ($data['provider']) {
            'google' => app(GoogleMobileIdentity::class)->verify($data['access_token']),
            'facebook' => app(FacebookMobileIdentity::class)->verify($data['access_token']),
            'apple' => app(AppleMobileIdentity::class)->verify($data['access_token']),
        };
        if ($data['provider'] === 'facebook') {
            return (new FacebookLoginService())->login($providerUser, 'store');
        }
        if ($data['provider'] === 'apple') {
            return (new AppleLoginService())->login($providerUser, 'store');
        }
        $email = $providerUser->getEmail();
        if (!is_string($email) || trim($email) === '') {
            throw new HttpResponseException($this->apiResponse(null, false, __('auth.social_email_required'), 422));
        }

        // $email = "store@gmail.com";

        // if email not found then register them in the system with complete_data = false
        $user = User::where('email', $email)->first();

        if ($user != null && $user->role != 'store') {
            throw new HttpResponseException($this->apiResponse(null, false,__('auth.email_registered_as_client')));
            
        }

        if ($user == null) {

            DB::beginTransaction();
            // 1- create user
            $user = ["email" => $email];
            $user['role'] = 'store';
            $user['active'] = 0;
            $user['is_verified'] = 1;
            $user['is_social'] = 1;

            $user['is_profile_completed'] = 0;

            $user = User::create($user);

            // 2- create client with user_id
            $store = ['user_id' => $user->id];
            Store::create($store);

            DB::commit();
            $token = Auth::guard('authenticate')->login($user);
            $user->token = $token;
            return $user;
        } else {
            // login the user
            $user->is_verified = 1;
            if ($data['provider'] === 'google' && $user->isDirty('is_verified')) {
                $user->save();
            }
            $token = Auth::guard('authenticate')->login($user);
            $user->token = $token;
            return $user;
        }
    }
    
    public function mockLogin()
    {
        
        Log::info("start mock login");

        $email = "store@store.com";

        $user = User::where('email', $email)->first();

        // login the user
        $token = Auth::guard('authenticate')->login($user);
        
        $user->token = $token;
        
        return $user;
    }

}
