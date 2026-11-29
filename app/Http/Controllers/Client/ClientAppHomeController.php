<?php

namespace App\Http\Controllers\Client;

use App\Http\Traits\ResponsesTrait;
use App\Http\Controllers\Controller;
use App\Http\Services\Client\ClientAppHomeService;
use App\Http\Traits\FileUploadTrait;
use App\Http\Requests\LocationRequest;

class ClientAppHomeController extends Controller
{

    use ResponsesTrait;
    use FileUploadTrait;
    private $clientAppHomeService;

    public function __construct()
    {

        $this->clientAppHomeService = new ClientAppHomeService();
    }

    public function get(LocationRequest $request)
    {
        $location = $request->validated();
        $offersPageContent = $this->clientAppHomeService->get($location['lat'] ?? null, $location['long'] ?? null);
        return $this->apiResponse($offersPageContent);
    }

}
