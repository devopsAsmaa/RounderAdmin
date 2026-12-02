<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** يمثل سجل إشعارات الفني المخزنة في قاعدة البيانات. */
class TechnicianNotification extends Model
{
    protected $table = 'technician_notifications';

    protected $fillable = [
        'user_id',
        'notification_type_id',
        'type',
        'reference_type',
        'reference_id',
        'title',
        'body',
        'data',
        'read_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'notification_type_id' => 'integer',
            'reference_id' => 'integer',
            'data' => 'array',
            'read_at' => 'datetime:Y-m-d H:i:s',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function notificationType(): BelongsTo
    {
        return $this->belongsTo(NotificationType::class, 'notification_type_id');
    }
}
