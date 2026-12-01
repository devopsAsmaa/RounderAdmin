<?php

namespace App\Modules\Emergencies\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Properties\Models\City;
use App\Modules\Properties\Models\Region;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** يمثل قاعدة تعيين تلقائي لفني الطوارئ بحسب المزود ونوع الطوارئ والمنطقة والمدن. */
class EmergencyAssignmentRule extends Model
{
    protected $table = 'emergency_assignment_rules';

    protected $fillable = [
        'provider_profile_id',
        'emergency_type_id',
        'technician_id',
        'region_id',
        'priority',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'provider_profile_id' => 'integer',
            'emergency_type_id' => 'integer',
            'technician_id' => 'integer',
            'region_id' => 'integer',
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_profile_id');
    }

    public function emergencyType(): BelongsTo
    {
        return $this->belongsTo(EmergencyType::class, 'emergency_type_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    public function cities(): BelongsToMany
    {
        return $this->belongsToMany(
            City::class,
            'emergency_assignment_rule_cities',
            'emergency_assignment_rule_id',
            'city_id'
        );
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where($this->qualifyColumn('is_active'), true);
    }
}
