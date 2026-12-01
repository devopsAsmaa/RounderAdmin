<?php

namespace App\Modules\Identity\Requests;

use App\Core\Http\Requests\AuthenticatedRequest;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

/** التحقق من مدخلات AuthController::logout قبل تشغيل الخدمة. */
class ApiAuthLogoutRequest extends AuthenticatedRequest
{
    /**
     * قواعد المدخلات؛ صلاحيات الدور موروثة من قاعدة الطلب.
     * @return array<string, mixed>
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function rules(): array
    {
        return [
            'resident_home_id' => ['nullable', 'integer'],
            'status_id' => ['nullable', 'integer'],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'fcm_token' => ['nullable', 'string', 'max:4096'],
        ];
    }
}
