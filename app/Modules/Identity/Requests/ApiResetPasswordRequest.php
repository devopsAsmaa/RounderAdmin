<?php

namespace App\Modules\Identity\Requests;

use App\Core\Http\Requests\PublicRequest;

/** التحقق من مدخلات إعادة تعيين كلمة المرور عبر رمز التحقق OTP. */
class ApiResetPasswordRequest extends PublicRequest
{
    protected function prepareForValidation(): void
    {
        $raw = (string) ($this->input('mobile') ?? $this->input('phone') ?? '');
        $cleaned = preg_replace('/[^\d+]/', '', $raw);

        if (str_starts_with($cleaned, '+966')) {
            $cleaned = '0' . substr($cleaned, 4);
        } elseif (str_starts_with($cleaned, '00966')) {
            $cleaned = '0' . substr($cleaned, 5);
        } elseif (str_starts_with($cleaned, '966')) {
            $cleaned = '0' . substr($cleaned, 3);
        } elseif (strlen($cleaned) === 9 && str_starts_with($cleaned, '5')) {
            $cleaned = '0' . $cleaned;
        }

        $otp = trim((string) ($this->input('otp') ?? $this->input('code') ?? ''));

        $this->merge([
            'mobile' => $cleaned,
            'phone' => $cleaned,
            'otp' => $otp,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mobile' => ['required', 'string', 'regex:/^05[0-9]{8}$/'],
            'otp' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'mobile.required' => __('Mobile number is required.'),
            'mobile.regex' => __('Mobile number must start with 05 and consist of 10 digits.'),
            'otp.required' => __('Verification code is required.'),
            'otp.digits' => __('Verification code must be 6 digits.'),
            'password.required' => __('Password is required.'),
            'password.min' => __('Password must be at least 8 characters.'),
            'password.confirmed' => __('Password confirmation does not match.'),
        ];
    }
}
