<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBranch\StoreRequest;
use App\Http\Requests\StoreBranch\UpdateRequest;
use App\Http\Services\StoreBranchesService;
use App\Http\Traits\ResponsesTrait;

class StoreBranchesController extends Controller
{
    use ResponsesTrait;

    private $storeBranchesService;

    public function __construct()
    {
        $this->storeBranchesService = new StoreBranchesService();
    }

    public function getMine()
    {
        return $this->apiResponse($this->storeBranchesService->getMine());
    }

    public function create(StoreRequest $request)
    {
        return $this->apiResponse($this->storeBranchesService->create($request->validated()));
    }

    public function update(UpdateRequest $request, $id)
    {
        return $this->apiResponse($this->storeBranchesService->update($id, $request->validated()));
    }

    public function delete($id)
    {
        $this->storeBranchesService->delete($id);
        return $this->apiResponse(null, true, __('deleted'));
    }
}
