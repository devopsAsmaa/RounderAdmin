<?php

namespace App\Modules\Emergencies\Requests;

use App\Core\Http\Requests\AdminRequest;
use Illuminate\Validation\Rule;

/** يتحقق من مدخلات إدارة أنواع الطوارئ في لوحة الإدارة (عرض، إنشاء، تعديل). */
class AdminEmergencyTypeRequest extends AdminRequest
{
    /**
     * قواعد المدخلات؛ صلاحيات المدير موروثة من AdminRequest.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [
                'search' => ['nullable', 'string', 'max:100'],
                'status' => ['nullable', 'string', 'in:all,active,inactive'],
            ];
        }

        $typeId = $this->route('typeId');

        return [
            'code' => [
                'nullable',
                'string',
                'max:60',
                'alpha_dash',
                Rule::unique('emergency_types', 'code')->ignore($typeId),
            ],
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'name_ur' => ['nullable', 'string', 'max:120'],
            'estimated_time_minutes' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * رسائل التحقق المخصصة.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name_ar.required' => __('Arabic emergency type name is required.'),
            'code.alpha_dash' => __('Code may only contain letters, numbers, dashes, and underscores.'),
            'code.unique' => __('This emergency type code is already in use.'),
        ];
    }
}
