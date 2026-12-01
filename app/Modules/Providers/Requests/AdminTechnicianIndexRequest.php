<?php

namespace App\Modules\Providers\Requests;

use App\Core\Http\Requests\AdminRequest;

/** التحقق من مدخلات فهرس الفنيين في لوحة الإدارة. */
class AdminTechnicianIndexRequest extends AdminRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'provider_profile_id' => ['nullable', 'integer', 'exists:provider_profiles,id'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }
}
