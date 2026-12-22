<?php

namespace App\Modules\Settings\Services;

use App\Modules\Settings\Models\Slider;

/** خدمة استرجاع قائمة السلايدرز الإعلانية المفعّلة للتطبيق. */
class ApiSliderService
{
    /**
     * @return array<string, mixed>
     */
    public function list(): array
    {
        $locale = app()->getLocale();

        $sliders = Slider::with('translations')
            ->active()
            ->ordered()
            ->get()
            ->map(function (Slider $slider) use ($locale): array {
                $translation = $slider->translations->firstWhere('locale', $locale)
                    ?? $slider->translations->firstWhere('locale', 'ar')
                    ?? $slider->translations->first();

                return [
                    'id' => $slider->id,
                    'image_url' => $slider->image_url,
                    'title' => $translation?->title ?? '',
                    'subtitle' => $translation?->subtitle,
                    'sort_order' => $slider->sort_order,
                ];
            })
            ->values();

        return [
            'data' => $sliders,
        ];
    }
}
