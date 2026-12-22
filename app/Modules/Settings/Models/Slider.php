<?php

namespace App\Modules\Settings\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/** يمثل بيانات السلايدر الإعلاني المعروض في التطبيق. */
class Slider extends Model
{
    protected $table = 'sliders';

    protected $fillable = [
        'image_path',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function translations(): HasMany
    {
        return $this->hasMany(SliderTranslation::class, 'slider_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public function getTitleAttribute(): string
    {
        $locale = app()->getLocale();
        return $this->translations->firstWhere('locale', $locale)?->title
            ?? $this->translations->firstWhere('locale', 'ar')?->title
            ?? $this->translations->first()?->title
            ?? '';
    }

    public function getSubtitleAttribute(): ?string
    {
        $locale = app()->getLocale();
        return $this->translations->firstWhere('locale', $locale)?->subtitle
            ?? $this->translations->firstWhere('locale', 'ar')?->subtitle
            ?? $this->translations->first()?->subtitle;
    }
}
