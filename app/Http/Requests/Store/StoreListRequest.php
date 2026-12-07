<?php

namespace App\Http\Requests\Store;

use App\Http\Requests\LocationRequest;

class StoreListRequest extends LocationRequest
{
    public function rules()
    {
        return array_merge(parent::rules(), [
            'category_id' => 'sometimes|required|integer|min:1',
            'store_id' => 'sometimes|required|integer|min:1',
        ]);
    }
}
