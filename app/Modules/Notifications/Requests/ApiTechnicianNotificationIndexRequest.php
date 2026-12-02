<?php

namespace App\Modules\Notifications\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من فلاتر قائمة إشعارات الفني. */
class ApiTechnicianNotificationIndexRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'unread_only' => ['nullable', 'boolean'],
            'is_read' => ['nullable', 'boolean'],
            'type' => ['nullable', 'string', 'max:80'],
            'reference_type' => ['nullable', 'string', 'max:80'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
