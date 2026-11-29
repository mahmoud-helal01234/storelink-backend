<?php

namespace App\Http\Requests;

use App\Http\Traits\ResponsesTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreActivityRequest extends FormRequest
{
    use ResponsesTrait;

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'event' => 'required|in:view,facebook_click,instagram_click,website_click,whatsapp_click,phone_click,location_click',
            'visitor_id' => 'sometimes|nullable|string|max:100',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->apiResponse(null, false, $validator->errors()->first()));
    }
}
