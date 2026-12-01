<?php

namespace App\Modules\Notifications\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** يمثل رمز جهاز Firebase (FCM Token) المرتبط بحساب المستخدم أو الفني. */
class UserDeviceToken extends Model
{
    protected $table = 'user_device_tokens';

    protected $fillable = [
        'user_id',
        'token_hash',
        'fcm_token',
        'platform',
        'device_id',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * حفظ أو تحديث رمز الجهاز للمستخدم بأمان.
     */
    public static function registerToken(
        int $userId,
        string $fcmToken,
        ?string $platform = null,
        ?string $deviceId = null
    ): void {
        $token = trim($fcmToken);
        if ($token === '') {
            return;
        }

        $hash = hash('sha256', $token);

        static::query()->updateOrCreate(
            [
                'user_id' => $userId,
                'token_hash' => $hash,
            ],
            [
                'fcm_token' => $token,
                'platform' => $platform ? strtolower(trim($platform)) : null,
                'device_id' => $deviceId ? trim($deviceId) : null,
                'last_used_at' => now(),
            ]
        );
    }
}
