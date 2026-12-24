<?php

namespace App\Modules\Bookings\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من مدخلات طلب العمل الإضافي من الفني. */
class ApiTechnicianAdditionalWorkRequest extends TechnicianRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'max:1000'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
        ];
    }
}
