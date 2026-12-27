<?php

namespace App\Modules\Bookings\Requests;

use App\Core\Http\Requests\AdminRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

/** التحقق من مدخلات ServiceOrderAdminController::index قبل تشغيل الخدمة. */
class AdminServiceOrderAdminIndexRequest extends AdminRequest
{
    /**
     * قواعد المدخلات؛ صلاحيات الدور موروثة من قاعدة الطلب.
     * @return array<string, mixed>
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function rules(): array
    {
        return [
            'resident_home_id' => ['nullable', 'integer'],
            'status_id' => ['nullable', 'integer'],
            'booking_status_id' => ['nullable', 'integer'],
            'payment_status' => ['nullable', Rule::in(['paid', 'unpaid'])],
            'provider_id' => ['nullable', 'string', 'max:50'],
            'resident_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
            'q' => ['nullable', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
