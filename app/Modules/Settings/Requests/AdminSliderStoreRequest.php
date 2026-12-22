<?php

namespace App\Modules\Settings\Requests;

use App\Core\Http\Requests\AdminRequest;

/** التحقق من مدخلات إضافة سلايدر إعلاني جديد. */
class AdminSliderStoreRequest extends AdminRequest
{
    public function rules(): array
    {
        return [
            'image' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5120'],
            'title_ar' => ['required', 'string', 'max:180'],
            'subtitle_ar' => ['nullable', 'string', 'max:1000'],
            'title_en' => ['nullable', 'string', 'max:180'],
            'subtitle_en' => ['nullable', 'string', 'max:1000'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => 'صورة السلايدر مطلوبة.',
            'image.image' => 'يجب أن يكون الملف المرفوع صورة صالحة.',
            'image.mimes' => 'الصيغ المسموحة للصورة: jpeg, jpg, png, webp.',
            'image.max' => 'حجم الصورة يجب ألا يتجاوز 5 ميجابايت.',
            'title_ar.required' => 'العنوان باللغة العربية مطلوب.',
            'title_ar.max' => 'العنوان يجب ألا يتجاوز 180 حرفاً.',
        ];
    }
}
