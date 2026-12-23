<?php

namespace App\Modules\Properties\Requests;

use App\Core\Http\Requests\ResidentRequest;

/** التحقق من مدخلات تعديل وحدة سكنية للساكن (تعديل جزئي). */
class ApiUpdateUnitRequest extends ResidentRequest
{
    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('unit_number') || $this->has('unit_label')) {
            $unit = $this->input('unit_number') ?? $this->input('unit_label');
            $merge['unit_number'] = $unit !== null ? (string) $unit : null;
        }

        if ($this->has('custom_name') || $this->has('name')) {
            $customName = $this->input('custom_name') ?? $this->input('name');
            $merge['custom_name'] = $customName !== null ? (string) $customName : null;
        }

        if ($this->has('residence_type')) {
            $type = $this->input('residence_type');
            if ($type === 'شقة') {
                $type = 'apartment';
            } elseif ($type === 'فيلا') {
                $type = 'villa';
            } elseif ($type === 'دور') {
                $type = 'floor';
            }
            $merge['residence_type'] = $type !== null ? (string) $type : null;
        }

        if ($this->has('ownership_type')) {
            $ownership = $this->input('ownership_type');
            if ($ownership === 'مالك') {
                $ownership = 'owner';
            } elseif ($ownership === 'مستأجر') {
                $ownership = 'tenant';
            }
            $merge['ownership_type'] = $ownership !== null ? (string) $ownership : null;
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    public function rules(): array
    {
        return [
            'address' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'district' => ['sometimes', 'nullable', 'string', 'max:120'],
            'city_id' => ['sometimes', 'nullable', 'integer', 'exists:cities,id'],
            'city_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'residence_type' => ['sometimes', 'required', 'string', 'in:apartment,villa,floor'],
            'unit_number' => ['sometimes', 'required', 'string', 'max:40'],
            'floor_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'custom_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'area_sqm' => ['sometimes', 'nullable', 'numeric', 'min:1', 'max:99999'],
            'ownership_type' => ['sometimes', 'nullable', 'string', 'in:owner,tenant'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'address.required' => 'العنوان أو الموقع مطلوب.',
            'address.min' => 'يجب ألا يقل العنوان عن 3 أحرف.',
            'unit_number.required' => 'رقم الوحدة مطلوب.',
            'residence_type.in' => 'نوع السكن يجب أن يكون شقة، فيلا، أو دور.',
            'city_id.exists' => 'المدينة المختارة غير صالحة.',
            'latitude.between' => 'قيمة خط العرض (latitude) غير صالحة.',
            'longitude.between' => 'قيمة خط الطول (longitude) غير صالحة.',
        ];
    }
}
