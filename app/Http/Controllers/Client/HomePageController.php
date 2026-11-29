<?php

namespace App\Http\Controllers\Client;

use App\Http\Traits\ResponsesTrait;
use App\Http\Controllers\Controller;
use App\Http\Traits\FileUploadTrait;
use App\Http\Services\Client\HomePageService;
use App\Http\Requests\LocationRequest;

class HomePageController extends Controller
{

    use ResponsesTrait;
    use FileUploadTrait;
    private $homePageService;

    public function __construct()
    {

        $this->homePageService = new HomePageService();
    }

    public function get(LocationRequest $request)
    {
        $location = $request->validated();
        $homePageContent = $this->homePageService->get($location['lat'] ?? null, $location['long'] ?? null);
        return $this->apiResponse($homePageContent);
    }

}
