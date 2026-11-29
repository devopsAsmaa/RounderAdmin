<?php

namespace App\Modules\Emergencies\Requests;

use App\Core\Http\Requests\TechnicianRequest;

/** التحقق من بدء الفني لمباشرة بلاغ الطوارئ مع صورة قبل المعالجة. */
class ApiTechnicianEmergencyStartRequest extends TechnicianRequest
{
    public function rules(): array
    {
        return [
            'image_before' => ['required', 'file', 'image', 'mimes:jpeg,png,jpg,webp', 'max:10240'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'image_before.required' => 'صورة قبل بدء معالجة العطل (image_before) مطلوبة.',
            'image_before.image' => 'يجب رفع ملف صورة صالح.',
            'image_before.mimes' => 'صيغة الصورة يجب أن تكون: jpeg, png, jpg, webp.',
            'image_before.max' => 'حجم الصورة لا يجب أن يتجاوز 10 ميجابايت.',
        ];
    }
}
