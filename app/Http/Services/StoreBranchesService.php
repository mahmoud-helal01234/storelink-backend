<?php

namespace App\Http\Services;

use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\ResponsesTrait;
use App\Models\Store;
use App\Models\StoreBranch;
use App\Models\StoreOffer;
use Illuminate\Support\Facades\DB;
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
        $storeId = $this->getLoggedInUser()->id;

        DB::transaction(function () use ($id, $storeId) {
            // Shared with offer creation/update to serialize participating branch changes.
            Store::whereKey($storeId)->lockForUpdate()->firstOrFail();
            $branch = StoreBranch::where('store_id', $storeId)->find($id);
            if ($branch === null) {
                throw new HttpResponseException($this->apiResponse(null, false, __('validation.not_exist'), 404));
            }

            $now = now();
            $blockingOffer = StoreOffer::where('store_id', $storeId)
                ->where('ends_at', '>=', $now)
                ->whereHas('branches', fn ($query) => $query->where('store_branches.id', $branch->id))
                ->has('branches', '=', 1)
                ->orderBy('starts_at')
                ->first();

            if ($blockingOffer !== null) {
                $message = $blockingOffer->starts_at->gt($now)
                    ? 'validation.last_scheduled_offer_branch'
                    : 'validation.last_active_offer_branch';
                throw new HttpResponseException($this->apiResponse(null, false, __($message)));
            }

            $branch->delete();
        });
    }
}
