<?php

namespace App\Http\Requests\Client;

use Illuminate\Validation\Rule;
use App\Http\Traits\ResponsesTrait;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Contracts\Validation\Validator;
use App\Http\Constants\FormRequestRulesConstant;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Models\User;

class StoreRegisterRequest extends FormRequest
{
    use ResponsesTrait;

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

        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                function ($attribute, $value, $fail) {
                    $user = User::where('email', $value)->first();
            
                    if ($user) {
                        if ($user->role === 'client') {
                            $fail(__('auth.email_registered_as_client'));
                        } else if ($user->is_profile_completed != 0) {
                            // only completed profiles block registration; incomplete ones (e.g. social login) get overwritten
                            $fail(__('validation.email.unique'));
                        }
                    }
                },
            ],
            'category_id'           => 'sometimes|required|integer|exists:categories,id',
            'password'              => 'required|string|min:6',
            'lat'                   => 'required|numeric',
            'long'                  => 'required|numeric',
            'logo_image'            =>  'sometimes|' . FormRequestRulesConstant::ImageValidation,
            'cover_image'           =>  'sometimes|' . FormRequestRulesConstant::ImageValidation,
            'address_ar'            => 'required|string|max:255',
            'address_en'            => 'required|string|max:255',
            'name_en'               => 'required|string|max:100',
            'name_ar'               => 'required|string|max:100',
            'delivery_charge'       => 'required|string|max:100',
            'first_phone_number'    => 'required|string|max:13',
            'second_phone_number'   => 'sometimes|string|max:13',
            'whatsapp_number'       => 'sometimes|string|max:13',
            'telegram_number'       => 'sometimes|string|max:13',
            'description_ar'        => 'sometimes|nullable|string|max:2000',
            'description_en'        => 'sometimes|nullable|string|max:2000',
            'facebook_url'          => 'sometimes|nullable|url|max:255',
            'instagram_url'         => 'sometimes|nullable|url|max:255',
            'website_url'           => 'sometimes|nullable|url|max:255',
            'interior_images'       => 'sometimes|array|min:5|max:10',
            'interior_images.*'     => 'required|' . FormRequestRulesConstant::ImageValidation,
            'delivery_type'         => ['required', Rule::in(['no_delivery', 'free_delivery', 'based_on_location', 'fixed_price'])]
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
