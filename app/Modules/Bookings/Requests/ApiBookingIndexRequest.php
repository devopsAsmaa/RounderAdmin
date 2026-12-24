<?php

namespace App\Modules\Bookings\Requests;

use App\Core\Http\Requests\ResidentRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

/** التحقق من مدخلات BookingController::index قبل تشغيل الخدمة. */
class ApiBookingIndexRequest extends ResidentRequest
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
            'status_code' => ['nullable', 'string'],
            'payment_status' => ['nullable', Rule::in(['paid', 'unpaid'])],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }
}
