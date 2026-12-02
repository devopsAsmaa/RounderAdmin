<?php

namespace App\Modules\Emergencies\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سجل رفض الفنيين لبلاغات الطوارئ لمنع إعادة الإسناد للفني نفسه. */
class EmergencyRequestDecline extends Model
{
    protected $table = 'emergency_request_declines';

    protected $fillable = [
        'emergency_request_id',
        'technician_id',
        'reason',
        'declined_at',
    ];

    protected function casts(): array
    {
        return [
            'emergency_request_id' => 'integer',
            'technician_id' => 'integer',
            'declined_at' => 'datetime',
        ];
    }

    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(EmergencyRequest::class, 'emergency_request_id');
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }
}
