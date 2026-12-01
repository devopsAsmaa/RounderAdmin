<?php

namespace App\Modules\Identity\Requests;

use App\Core\Http\Requests\TechnicianRequest;
use Illuminate\Validation\Rule;

/** التحقق من مدخلات تسجيل أو تحديث رمز إشعارات Firebase (FCM Token) للفني. */
class ApiTechnicianDeviceTokenRequest extends TechnicianRequest
{
    protected function prepareForValidation(): void
    {
        if (!$this->has('fcm_token') && $this->has('token')) {
            $this->merge(['fcm_token' => $this->input('token')]);
        }
        if (!$this->has('fcm_token') && $this->has('device_token')) {
            $this->merge(['fcm_token' => $this->input('device_token')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fcm_token' => ['required', 'string', 'min:10', 'max:4096'],
            'platform' => ['nullable', 'string', Rule::in(['android', 'ios', 'web'])],
            'device_id' => ['nullable', 'string', 'max:120'],
        ];
    }
}
