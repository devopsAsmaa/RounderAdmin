<?php

namespace App\Modules\Notifications\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من صلاحية الفني عند تحديد الإشعار كمقروء. */
class ApiTechnicianNotificationReadRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [];
    }
}
