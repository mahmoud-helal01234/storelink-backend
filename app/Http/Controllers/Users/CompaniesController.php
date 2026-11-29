<?php

namespace App\Http\Controllers\Users;

use App\Http\Traits\ResponsesTrait;
use App\Http\Traits\FileUploadTrait;
use App\Http\Services\Users\CompaniesService;
use App\Http\Requests\Company\StoreRequest;
use App\Http\Requests\Company\UpdateRequest;
use App\Http\Controllers\Controller;

class CompaniesController extends Controller
{

    use ResponsesTrait;
    use FileUploadTrait;

    private $companiesService;
    public function __construct()
    {

        $this->companiesService = new CompaniesService();

    }

    public function get()
    {

    $data = $this->companiesService->get(countryId: request('country_id'), companyId: request('company_id'));
        return $this->apiResponse($data);
    }

    public function create(StoreRequest $request)
    {
        $company = $request->validated();
        $this->companiesService->create($company);
        return $this->apiResponse();
    }

    public function update(UpdateRequest $request){

        $company = $request->validated();
        $this->companiesService->update($company);
        return $this->apiResponse();
    }

    public function delete($id)
    {

        $this->companiesService->delete($id);
        return $this->apiResponse(null, true, __('deleted'));
    }


}
