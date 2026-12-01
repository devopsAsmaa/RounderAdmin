<?php

namespace App\Modules\Providers\Requests;

use App\Core\Http\Requests\AdminRequest;
use App\Core\Support\SaudiPhone;
use Illuminate\Validation\Rule;

/** التحقق من مدخلات إنشاء وتعديل الفني في لوحة الإدارة. */
class AdminTechnicianRequest extends AdminRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('phone')) {
            $this->merge([
                'phone' => SaudiPhone::normalize((string) $this->input('phone')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $technicianId = $this->route('technicianId');
        $technicianId = $technicianId !== null ? (int) $technicianId : null;
        $isCreate = $technicianId === null;

        return [
            'provider_profile_id' => ['required', 'integer', 'exists:provider_profiles,id'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => [
                'required',
                'string',
                'regex:' . SaudiPhone::REGEX,
                Rule::unique('users', 'phone')->ignore($technicianId ?? 0),
            ],
            'locale' => ['nullable', Rule::in(['ar', 'en'])],
            'password' => [$isCreate ? 'required' : 'nullable', 'string', 'min:8', 'max:72', 'confirmed'],
            'service_ids' => ['required', 'array', 'min:1'],
            'service_ids.*' => ['integer', 'distinct', 'exists:services,id'],
            'sub_service_ids' => ['sometimes', 'array'],
            'sub_service_ids.*' => ['integer', 'distinct', 'exists:sub_services,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'provider_profile_id.required' => __('Please select a service provider.'),
            'phone.required' => __('Phone number is required.'),
            'phone.regex' => __('Phone number must start with 05 and contain 10 digits.'),
            'password.required' => __('Password is required.'),
            'password.min' => __('Password must be at least 8 characters.'),
            'password.confirmed' => __('Password confirmation does not match.'),
            'service_ids.required' => __('Please select at least one service for the technician.'),
            'service_ids.min' => __('Please select at least one service for the technician.'),
        ];
    }
}
