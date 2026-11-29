<?php

namespace App\Modules\Bookings\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من اعتذار/رفض الفني لطلب الصيانة المسند إليه. */
class ApiTechnicianDeclineOrderRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
