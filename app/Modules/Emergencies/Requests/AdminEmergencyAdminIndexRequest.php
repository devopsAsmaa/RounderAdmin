<?php

namespace App\Modules\Emergencies\Requests;

use App\Core\Http\Requests\AdminRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

/** التحقق من مدخلات EmergencyAdminController::index قبل تشغيل الخدمة. */
class AdminEmergencyAdminIndexRequest extends AdminRequest
{
    /**
     * قواعد المدخلات؛ صلاحيات الدور موروثة من قاعدة الطلب.
     * @return array<string, mixed>
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'resident_home_id' => ['nullable', 'integer'],
            'emergency_type_id' => ['nullable', 'integer'],
            'status_id' => ['nullable', 'integer'],
            'payment_status' => ['nullable', Rule::in(['paid', 'unpaid'])],
            'provider_id' => ['nullable', 'string', 'max:32', 'regex:/^(unassigned|\d+)$/'],
            'technician_id' => ['nullable', 'string', 'max:32', 'regex:/^(unassigned|\d+)$/'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }
}
