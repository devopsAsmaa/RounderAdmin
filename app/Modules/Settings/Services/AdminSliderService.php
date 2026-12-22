<?php

namespace App\Modules\Settings\Services;

use App\Modules\Settings\Models\Slider;
use App\Modules\Settings\Models\SliderTranslation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** خدمة إدارة السلايدرز الإعلانية من لوحة الأدمن. */
class AdminSliderService
{
    public function list(?string $q = null): Collection
    {
        $query = Slider::with('translations')->ordered();

        if (!empty($q)) {
            $query->whereHas('translations', function ($sq) use ($q) {
                $sq->where('title', 'like', "%{$q}%")
                    ->orWhere('subtitle', 'like', "%{$q}%");
            });
        }

        return $query->get();
    }

    public function find(int $id): Slider
    {
        return Slider::with('translations')->findOrFail($id);
    }

    public function create(array $data): Slider
    {
        return DB::transaction(function () use ($data) {
            /** @var UploadedFile $image */
            $image = $data['image'];
            $imagePath = $image->store('sliders', 'public');

            $slider = Slider::create([
                'image_path' => $imagePath,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->saveTranslations($slider, $data);

            return $slider;
        });
    }

    public function update(int $id, array $data): Slider
    {
        return DB::transaction(function () use ($id, $data) {
            $slider = $this->find($id);
            $oldImagePath = $slider->image_path;
            $newImagePath = $oldImagePath;

            if (!empty($data['image']) && $data['image'] instanceof UploadedFile) {
                $newImagePath = $data['image']->store('sliders', 'public');
            }

            $slider->update([
                'image_path' => $newImagePath,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

            $this->saveTranslations($slider, $data);

            if ($newImagePath !== $oldImagePath && $oldImagePath) {
                Storage::disk('public')->delete($oldImagePath);
            }

            return $slider;
        });
    }

    public function delete(int $id): bool
    {
        $slider = $this->find($id);
        $imagePath = $slider->image_path;

        $deleted = (bool) $slider->delete();
        if ($deleted && $imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return $deleted;
    }

    public function toggle(int $id): bool
    {
        $slider = $this->find($id);
        $slider->is_active = !$slider->is_active;
        $slider->save();

        return $slider->is_active;
    }

    private function saveTranslations(Slider $slider, array $data): void
    {
        SliderTranslation::updateOrCreate(
            ['slider_id' => $slider->id, 'locale' => 'ar'],
            [
                'title' => $data['title_ar'],
                'subtitle' => $data['subtitle_ar'] ?? null,
            ]
        );

        if (!empty($data['title_en']) || !empty($data['subtitle_en'])) {
            SliderTranslation::updateOrCreate(
                ['slider_id' => $slider->id, 'locale' => 'en'],
                [
                    'title' => $data['title_en'] ?? $data['title_ar'],
                    'subtitle' => $data['subtitle_en'] ?? null,
                ]
            );
        }
    }
}
