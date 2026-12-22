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
            'image.required' => __('Slider image is required.'),
            'image.image' => __('The uploaded file must be a valid image.'),
            'image.mimes' => __('Allowed image formats: jpeg, jpg, png, webp.'),
            'image.max' => __('Image size must not exceed 5 MB.'),
            'title_ar.required' => __('Arabic title is required.'),
            'title_ar.max' => __('Title must not exceed 180 characters.'),
        ];
    }
}
