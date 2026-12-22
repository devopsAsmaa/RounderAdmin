<?php

namespace App\Modules\Settings\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ترجمات عنوان ووصف السلايدر الإعلاني حسب اللغة. */
class SliderTranslation extends Model
{
    protected $table = 'slider_translations';

    protected $fillable = [
        'slider_id',
        'locale',
        'title',
        'subtitle',
    ];

    public function slider(): BelongsTo
    {
        return $this->belongsTo(Slider::class, 'slider_id');
    }
}
