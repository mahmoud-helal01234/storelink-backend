<?php

namespace App\Http\Services;

use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\ResponsesTrait;
use App\Models\StoreBranch;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreBranchesService
{
    use LoggedInUserTrait, ResponsesTrait;

    public function getMine()
    {
        return StoreBranch::where('store_id', $this->getLoggedInUser()->id)
            ->orderBy('id')
            ->get();
    }

    public function create($data)
    {
        $data['store_id'] = $this->getLoggedInUser()->id;
        return StoreBranch::create($data);
    }

    public function update($id, $data)
    {
        $branch = StoreBranch::where('store_id', $this->getLoggedInUser()->id)->find($id);
        if ($branch === null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
        }

        $branch->update($data);
        return $branch->fresh();
    }

    public function delete($id)
    {
        $branch = StoreBranch::where('store_id', $this->getLoggedInUser()->id)->find($id);
        if ($branch === null) {
            throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
        }

        $branch->delete();
    }
}
