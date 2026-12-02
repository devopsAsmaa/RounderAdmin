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
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'long' => ['nullable', 'numeric', 'between:-180,180'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }
}
