<?php

namespace App\Modules\Identity\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من مدخلات تحديث حالة توفر الفني (جاهز للخدمة / غير متاح). */
class ApiTechnicianAvailabilityRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'available' => ['nullable', 'boolean'],
            'is_available' => ['nullable', 'boolean'],
            'status' => ['nullable', 'string', 'in:online,offline,busy,available,unavailable'],
        ];
    }
}
