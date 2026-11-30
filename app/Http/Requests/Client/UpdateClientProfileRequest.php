<?php

namespace App\Http\Requests\Client;

use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\ResponsesTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateClientProfileRequest extends FormRequest
{
    use ResponsesTrait;
    use LoggedInUserTrait;
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        // Completed profiles may submit only edited fields; onboarding still requires a complete profile.
        $required = (int) $this->getLoggedInUser()->is_profile_completed === 1 ? 'sometimes|required' : 'required';

        return [
            'name'          => 'sometimes|nullable|string|max:100',
            'address'       => $required . '|string|max:255',
            'email' => [
                'sometimes',
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    // ->where(fn($query) => $query->where('role', 'client'))
                    ->ignore($this->getLoggedInUserClientId()),
            ],
            'phone'         => $required . '|string|max:255',
            'password'      => 'sometimes|nullable|string|min:6',
            'current_password' => 'required_with:password|string',
            'lat'           => $required . '|numeric|between:-90,90',
            'long'          => $required . '|numeric|between:-180,180'
        ];
    }



    public function messages(): array
    {

        return [
            'name.required' => __('validation.name.required'),
            'email.required' => __('validation.email.required'),
            'email.email' => __('validation.email.email'),
            'email.unique' => __('validation.email.unique'),
            'phone.required' => __('validation.phone.required'),
            'lat.required' => __('validation.lat.required'),
            'long.required' => __('validation.long.required'),
            'password.required' => __('validation.password.required'),
            'password.min' => __('validation.password.min'),
            'address.required' => __('validation.address.required'),
            'address.max' => __('validation.address.max'),
        ];
    }

    public function failedValidation(Validator $validator)
    {
        throw new HttpResponseException($this->apiResponse(null, false, $validator->errors()->first()));
    }
    public function failedAuthorization()
    {
        throw new HttpResponseException($this->apiResponse(data: null, status: false, message: __('auth.authorization.not_authorized')));
    }
}
