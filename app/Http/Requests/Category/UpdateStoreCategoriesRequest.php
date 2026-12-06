<?php

namespace App\Http\Requests\Category;

use App\Http\Traits\ResponsesTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class UpdateStoreCategoriesRequest extends FormRequest
{
    use ResponsesTrait;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Explicitly passing [] removes all assignments. Missing input does not.
            'category_ids' => ['present', 'array', function ($attribute, $value, $fail) {
                if (is_array($value) && !array_is_list($value)) {
                    $fail('The category IDs must be a list.');
                }
            }],
            'category_ids.*' => 'required|integer|distinct|exists:categories,id',
        ];
    }

    protected function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->apiResponse(null, false, $validator->errors()->first(), 422));
    }
}
