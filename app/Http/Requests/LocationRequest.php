<?php

namespace App\Http\Requests;

use App\Http\Traits\ResponsesTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\Exceptions\HttpResponseException;

class LocationRequest extends FormRequest
{
    use ResponsesTrait;

    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        return [
            'lat' => 'sometimes|required_with:long|numeric|between:-90,90',
            'long' => 'sometimes|required_with:lat|numeric|between:-180,180',
            'search' => 'sometimes|nullable|string|max:150',
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->apiResponse(null, false, $validator->errors()->first()));
    }
}
