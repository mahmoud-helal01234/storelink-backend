<?php

namespace App\Http\Services\Users;

use App\Http\Services\Users\UsersService;
use App\Http\Traits\ArraySliceTrait;
use App\Http\Traits\FileUploadTrait;
use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\ResponsesTrait;
use App\Models\Company;
use Illuminate\Http\Exceptions\HttpResponseException;

class CompaniesService
{
    use ResponsesTrait, FileUploadTrait, ArraySliceTrait, LoggedInUserTrait;

    private $usersService;

    public function __construct()
    {
        $this->usersService = new UsersService();
    }

    public function get($countryId = null, $companyId = null)
    {
        $user = $this->getLoggedInUser();
        $companies = Company::with('user');

        if ($user->role === 'country_manager') {
            $companies->where('country_id', $user->countryManager->country_id);
        } elseif ($user->role === 'company') {
            $companies->where('user_id', $user->id);
        } elseif ($user->role === 'admin') {
            $companies->when($countryId !== null, function ($query) use ($countryId) {
                $query->where('country_id', $countryId);
            });
            $companies->when($companyId !== null, function ($query) use ($companyId) {
                $query->where('user_id', $companyId);
            });
        } else {
            return collect();
        }

        return $companies->get();
    }

    public function getById($id)
    {
        $company = Company::find($id);
        if ($company === null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist')));
        }
        return $company;
    }

    public function create($data)
    {
        $userData = $this->array_slice_assoc($data, ['name', 'email', 'phone', 'password']);
        $createdUser = null;

        try {
            $createdUser = $this->usersService->create($userData, 'company');
            $companyData = $this->array_slice_assoc($data, ['orders_per_hour', 'logo_path', 'cover_path', 'country_id', 'name_ar', 'name_en']);
            $companyData['user_id'] = $createdUser->id;
            return Company::create($companyData);
        } catch (\Exception $ex) {
            if ($createdUser !== null) {
                $createdUser->delete();
            }
            throw new HttpResponseException($this->apiResponse(status: false));
        }
    }

    public function update($data)
    {
        $company = $this->getById($data['id']);
        try {
            $userData = $this->array_slice_assoc($data, ['phone', 'name', 'email', 'password', 'active']);
            $userData['id'] = $company->user_id;
            $this->usersService->update($userData);
            $company->update($data);
            return $company;
        } catch (\Exception $ex) {
            throw new HttpResponseException($this->apiResponse(status: false));
        }
    }

    public function delete($id)
    {
        $company = $this->getById($id);
        $user = $this->getLoggedInUser();

        try {
            if (!$this->usersService->canUserDeleteUser($user, $id) || !$this->canUserCreateOrDeleteCompany($company->country_id)) {
                throw new HttpResponseException($this->apiResponse(null, false, __('valiedation.not_allowed_to_delete')));
            }

            $this->deleteChild($company);
            $company->delete();
        } catch (HttpResponseException $ex) {
            throw $ex;
        } catch (\Exception $ex) {
            throw new HttpResponseException($this->apiResponse(null, false, __('valiedation.not_allowed_to_delete')));
        }
    }

    public function canUserCreateOrDeleteCompany($countryId)
    {
        $user = $this->getLoggedInUser();
        return $user->role === 'admin'
            || ($user->role === 'country_manager' && (int) $user->countryManager->country_id === (int) $countryId);
    }

    public function deleteChild($company)
    {
        $company->user->delete();
    }

    public function canUserUpdateCompany($companyId)
    {
        $user = $this->getLoggedInUser();
        $company = $this->getById($companyId);
        return $user->role === 'admin'
            || ($user->role === 'country_manager' && (int) $user->countryManager->country_id === (int) $company->country_id);
    }
}
