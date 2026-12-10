<?php

namespace App\Modules\Notifications\Observers;

use App\Modules\Notifications\Models\ResidentNotification;
use App\Modules\Notifications\Services\FcmNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** يرسل إشعار تلقائياً للعميل      . */
class ResidentNotificationObserver
{
    public function __construct(private readonly FcmNotificationService $fcm)
    {
    }

    public function created(ResidentNotification $notification): void
    {
        $userId = (int) $notification->user_id;
        if ($userId <= 0) {
            return;
        }

        $title = (string) $notification->title;
        $body = (string) $notification->body;
        $payload = [
            'notification_id' => $notification->id,
            'reference_type' => (string) ($notification->reference_type ?? ''),
            'reference_id' => $notification->reference_id !== null ? (string) $notification->reference_id : '',
        ];

        DB::afterCommit(function () use ($userId, $title, $body, $payload): void {
            try {
                $this->fcm->sendToUser($userId, $title, $body, $payload);
            } catch (\Throwable $e) {
                Log::warning('Resident FCM notification failed.', [
                    'user_id' => $userId,
                    'error' => $e->getMessage(),
                ]);
            }
        });
    }
}
