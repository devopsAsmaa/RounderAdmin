<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\User;
use App\Modules\Properties\Models\Home;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل بقاء المندوب في موقع العميل بدءاً من حالة الطلب حتى المغادرة أو إغلاق التنبيه. */
class TechnicianLocationStay extends Model
{
    public const STATUS_MONITORING = 'monitoring';
    public const STATUS_OVERSTAY_ACTIVE = 'overstay_active';
    public const STATUS_LEFT = 'left';
    public const STATUS_RESOLVED = 'resolved';

    protected $table = 'technician_location_stays';

    protected $fillable = [
        'technician_id',
        'provider_profile_id',
        'home_id',
        'reference_type',
        'reference_id',
        'threshold_minutes',
        'home_latitude',
        'home_longitude',
        'last_distance_meters',
        'entered_at',
        'order_closed_at',
        'last_seen_at',
        'left_at',
        'alerted_at',
        'resolved_at',
        'resolved_by_admin_id',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'technician_id' => 'integer',
            'provider_profile_id' => 'integer',
            'home_id' => 'integer',
            'reference_id' => 'integer',
            'threshold_minutes' => 'integer',
            'home_latitude' => 'decimal:8',
            'home_longitude' => 'decimal:8',
            'last_distance_meters' => 'integer',
            'entered_at' => 'datetime',
            'order_closed_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'left_at' => 'datetime',
            'alerted_at' => 'datetime',
            'resolved_at' => 'datetime',
            'resolved_by_admin_id' => 'integer',
        ];
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function providerProfile(): BelongsTo
    {
        return $this->belongsTo(ProviderProfile::class, 'provider_profile_id');
    }

    public function home(): BelongsTo
    {
        return $this->belongsTo(Home::class, 'home_id');
    }

    public function resolvedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'resolved_by_admin_id');
    }
}
