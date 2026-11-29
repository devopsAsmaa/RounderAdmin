<?php

namespace App\Modules\Emergencies\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من قبول الفني لبلاغ الطوارئ المسند إليه. */
class ApiTechnicianEmergencyAcceptRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
