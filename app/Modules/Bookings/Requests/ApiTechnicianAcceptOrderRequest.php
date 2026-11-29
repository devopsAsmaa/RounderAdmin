<?php

namespace App\Modules\Bookings\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من قبول الفني لطلب الصيانة المسند إليه. */
class ApiTechnicianAcceptOrderRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
