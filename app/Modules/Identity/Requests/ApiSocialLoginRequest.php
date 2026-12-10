<?php

namespace App\Modules\Identity\Requests;

use App\Core\Http\Requests\PublicRequest;
use Illuminate\Validation\Rule;

class ApiSocialLoginRequest extends PublicRequest
{
    protected function prepareForValidation(): void
    {
        if (!$this->has('fcm_token') && $this->has('device_token')) {
            $this->merge(['fcm_token' => $this->input('device_token')]);
        }
    }

    public function rules(): array
    {
        return [
            'provider' => ['required', 'string', Rule::in(['google', 'apple'])],
            'id_token' => ['required', 'string', 'max:8192'],
            'fcm_token' => ['nullable', 'string', 'min:10', 'max:4096'],
            'platform' => ['nullable', 'string', Rule::in(['android', 'ios', 'web'])],
            'device_id' => ['nullable', 'string', 'max:120'],
            'fcm_enabled' => ['nullable', 'boolean'],
        ];
    }
}
