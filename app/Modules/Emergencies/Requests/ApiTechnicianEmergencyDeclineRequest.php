<?php

namespace App\Modules\Emergencies\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من اعتذار/رفض الفني لبلاغ الطوارئ المسند إليه. */
class ApiTechnicianEmergencyDeclineRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
