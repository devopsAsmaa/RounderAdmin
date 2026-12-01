<?php

namespace App\Modules\Emergencies\Requests;

use App\Core\Http\Requests\AdminRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Properties\Models\City;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderContract;
use Illuminate\Validation\Rule;

/** يتحقق من مدخلات قواعد تعيين فني الطوارئ في لوحة الإدارة. */
class AdminEmergencyAssignmentRuleRequest extends AdminRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('city_ids_json') && !empty($this->input('city_ids_json'))) {
            $decoded = json_decode((string) $this->input('city_ids_json'), true);
            if (is_array($decoded)) {
                $this->merge(['city_ids' => $decoded]);
            }
        } elseif (is_string($this->input('city_ids'))) {
            $decoded = json_decode($this->input('city_ids'), true);
            if (is_array($decoded)) {
                $this->merge(['city_ids' => $decoded]);
            }
        }

        if ($this->input('emergency_type_id') === '' || $this->input('emergency_type_id') === 'all') {
            $this->merge(['emergency_type_id' => null]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [
                'provider_profile_id' => ['nullable', 'integer', 'exists:provider_profiles,id'],
                'emergency_type_id' => ['nullable', 'string', 'max:20'],
                'technician_id' => ['nullable', 'integer', 'exists:users,id'],
                'region_id' => ['nullable', 'integer', 'exists:regions,id'],
                'status' => ['nullable', 'string', 'in:all,active,inactive'],
                'search' => ['nullable', 'string', 'max:100'],
            ];
        }

        return [
            'provider_profile_id' => [
                'required',
                'integer',
                Rule::exists('provider_profiles', 'id')->where('is_approved', true),
            ],
            'emergency_type_id' => [
                'nullable',
                'integer',
                Rule::exists('emergency_types', 'id'),
            ],
            'technician_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where('is_technician', true),
            ],
            'region_id' => [
                'required',
                'integer',
                Rule::exists('regions', 'id'),
            ],
            'city_ids' => ['required', 'array', 'min:1'],
            'city_ids.*' => ['required', 'integer', 'distinct', 'exists:cities,id'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty() || (!$this->isMethod('POST') && !$this->isMethod('PUT') && !$this->isMethod('PATCH'))) {
                return;
            }

            $providerId = (int) $this->input('provider_profile_id');
            $technicianId = (int) $this->input('technician_id');
            $regionId = (int) $this->input('region_id');
            $cityIds = array_values(array_unique(array_map('intval', (array) $this->input('city_ids', []))));

            $hasActiveContract = ProviderContract::query()
                ->where('provider_profile_id', $providerId)
                ->whereHas('status', fn ($q) => $q->where('code', ContractStatusCode::Active->value))
                ->whereDate('starts_on', '<=', today())
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
                ->exists();

            if (!$hasActiveContract) {
                $validator->errors()->add('provider_profile_id', __('Provider needs an active contract before assignment.'));
                return;
            }

            $technicianMatchesProvider = User::query()
                ->where('id', $technicianId)
                ->where('is_technician', true)
                ->where('provider_profile_id', $providerId)
                ->exists();

            if (!$technicianMatchesProvider) {
                $validator->errors()->add('technician_id', __('The selected technician does not belong to the chosen provider.'));
                return;
            }

            if ($cityIds !== [] && City::query()
                ->whereIn('id', $cityIds)
                ->where(fn ($q) => $q->whereNull('region_id')->orWhere('region_id', '!=', $regionId))
                ->exists()) {
                $validator->errors()->add('city_ids', __('Each selected city must belong to the selected region.'));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'provider_profile_id.required' => __('Please select a service provider.'),
            'provider_profile_id.exists' => __('Choose an approved provider.'),
            'technician_id.required' => __('Please select a technician.'),
            'technician_id.exists' => __('Selected technician is invalid.'),
            'region_id.required' => __('Please select a region.'),
            'city_ids.required' => __('Please select at least one city.'),
            'city_ids.min' => __('Please select at least one city.'),
        ];
    }
}
