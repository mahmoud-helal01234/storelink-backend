<?php

namespace App\Http\Requests\Store;

use App\Http\Constants\FormRequestRulesConstant;
use App\Http\Traits\LoggedInUserTrait;
use App\Http\Traits\ResponsesTrait;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

class UpdateStoreProfileRequest extends FormRequest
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
            'email' => [
                'sometimes',
                'nullable',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    ->where(fn($query) => $query->where('role', 'store'))
                    ->ignore($this->getLoggedInUser()->id),
            ],
            'password'              => 'sometimes|string|min:6',
            'current_password'      => 'required_with:password|string',
            'lat'                   => $required . '|numeric|between:-90,90',
            'long'                  => $required . '|numeric|between:-180,180',
            'logo_image'            =>  'sometimes|' . FormRequestRulesConstant::ImageValidation,
            'cover_image'           =>  'sometimes|' . FormRequestRulesConstant::ImageValidation,
            'address_ar'            => $required . '|string|max:255',
            'address_en'            => $required . '|string|max:255',
            'name_en'               => $required . '|string|max:100',
            'name_ar'               => $required . '|string|max:100',
            'delivery_charge'       => $required . '|string|max:100',
            'first_phone_number'    => $required . '|string|max:13',
            'second_phone_number'   => 'sometimes|nullable|string|max:13',
            'whatsapp_number'       => 'sometimes|nullable|string|max:13',
            'telegram_number'       => 'sometimes|nullable|string|max:13',
            'description_ar'        => 'sometimes|nullable|string|max:2000',
            'description_en'        => 'sometimes|nullable|string|max:2000',
            'facebook_url'          => 'sometimes|nullable|url|max:255',
            'instagram_url'         => 'sometimes|nullable|url|max:255',
            'website_url'           => 'sometimes|nullable|url|max:255',
            'interior_images'       => 'sometimes|array|min:5|max:10',
            'interior_images.*'     => 'required|' . FormRequestRulesConstant::ImageValidation,
            'delivery_type'         => [...explode('|', $required), Rule::in(['no_delivery', 'free_delivery', 'based_on_location', 'fixed_price'])]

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
            'address_ar.required' => __('validation.address.required'),
            'address_en.required' => __('validation.address.required'),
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
