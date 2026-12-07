<?php

namespace App\Http\Requests\StoreOffer;

use App\Http\Constants\FormRequestRulesConstant;
use App\Http\Traits\ResponsesTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateRequest extends FormRequest
{
    use ResponsesTrait;

    public function authorize()
    {
        return true;
    }

    protected function prepareForValidation()
    {
        // Multipart cannot represent an empty array using repeated branches[] fields.
        // Accept the explicit empty-list marker without accepting arbitrary strings.
        if ($this->input('branches') === '[]') {
            $this->merge(['branches' => []]);
        }
        // Accept the mobile UI label while retaining the stored enum value.
        if ($this->input('offer_type') === 'items') {
            $this->merge(['offer_type' => 'pieces']);
        }
    }

    public function rules()
    {
        return [
            'name_ar' => 'sometimes|required|string|max:150',
            'name_en' => 'sometimes|required|string|max:150',
            'image' => 'sometimes|nullable|' . FormRequestRulesConstant::ImageValidation,
            'details_ar' => 'sometimes|required|string|max:5000',
            'details_en' => 'sometimes|required|string|max:5000',
            'starts_at' => 'sometimes|required|date',
            'ends_at' => 'sometimes|required|date|after:starts_at',
            'offer_type' => 'sometimes|required|in:percentage,price,pieces',
            'display_value' => 'sometimes|required|numeric|min:0.01',
            'buy_quantity' => 'sometimes|required|integer|min:1|max:99999999',
            'free_quantity' => 'sometimes|required|integer|min:1|max:99999999',
            'category_id' => 'sometimes|required|integer|exists:categories,id',
            'branches' => 'sometimes|array',
            'branches.*' => 'required|integer|distinct|exists:store_branches,id',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->apiResponse(null, false, $validator->errors()->first()));
    }
}
