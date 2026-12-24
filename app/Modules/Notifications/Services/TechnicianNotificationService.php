<?php

namespace App\Modules\Notifications\Services;

use App\Core\Enums\FailureReason;
use App\Core\Exceptions\DomainViolation;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingAdditionalWork;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\Operation;
use App\Modules\Notifications\Events\NotificationsChanged;
use App\Modules\Notifications\Models\NotificationType;
use App\Modules\Notifications\Models\TechnicianNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** خدمة إدارة وإرسال إشعارات الفنيين (في قاعدة البيانات وعبر Firebase FCM). */
class TechnicianNotificationService
{
    public function __construct(private readonly FcmNotificationService $fcm)
    {
    }

    /**
     * حفظ إشعار للفني في قاعدة البيانات وإرساله عبر Firebase FCM.
     *
     * @param array<string, scalar|null> $payload
     */
    public function notify(
        int $technicianId,
        string $typeCode,
        string $referenceType,
        int $referenceId,
        string $title,
        string $body,
        array $payload = [],
        bool $sendFcm = true
    ): ?TechnicianNotification {
        $technician = User::query()->find($technicianId);
        if (!$technician || !(bool) $technician->is_technician) {
            return null;
        }

        $record = null;
        if (Schema::hasTable('technician_notifications')) {
            $typeId = NotificationType::query()->where('code', $typeCode)->value('id')
                ?? NotificationType::query()->where('code', "{$referenceType}_status_changed")->value('id');

            $record = TechnicianNotification::query()->create([
                'user_id' => $technicianId,
                'notification_type_id' => $typeId,
                'type' => $typeCode,
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'title' => $title,
                'body' => $body,
                'data' => $payload !== [] ? $payload : null,
                'read_at' => null,
            ]);
        }

        if ($sendFcm) {
            if ($record !== null && !array_key_exists('notification_id', $payload)) {
                $payload['notification_id'] = $record->id;
            }
            $this->fcm->sendToUser($technicianId, $title, $body, $payload);
        }

        return $record;
    }

    /**
     * إرسال إشعار للفني عند إسناد طلب صيانة عادي إليه (قاعدة البيانات + Firebase).
     */
    public function notifyBookingAssigned(Booking $booking, int $technicianId): ?TechnicianNotification
    {
        $technician = User::query()->find($technicianId);
        if (!$technician || !(bool) $technician->is_technician) {
            return null;
        }

        $locale = in_array($technician->locale, ['ar', 'en'], true) ? $technician->locale : 'ar';
        $booking->loadMissing([
            'service.translations',
            'subService.translations',
            'home.city.translations',
            'status',
        ]);

        $serviceName = $booking->subService?->translations->firstWhere('locale', $locale)?->name
            ?? $booking->subService?->translations->firstWhere('locale', 'ar')?->name
            ?? $booking->service?->translations->firstWhere('locale', $locale)?->name
            ?? $booking->service?->translations->firstWhere('locale', 'ar')?->name
            ?? $booking->service?->code
            ?? ($locale === 'ar' ? 'طلب صيانة' : 'Service order');

        $cityName = $booking->home?->city?->translations->firstWhere('locale', $locale)?->name
            ?? $booking->home?->city?->translations->firstWhere('locale', 'ar')?->name
            ?? $booking->home?->city?->code
            ?? '';

        $orderNumber = '#' . $booking->id;

        if ($locale === 'ar') {
            $title = 'طلب صيانة جديد مسند إليك';
            $body = $cityName !== ''
                ? "تم إسناد طلب الصيانة {$orderNumber} ({$serviceName}) في {$cityName} إليك."
                : "تم إسناد طلب الصيانة {$orderNumber} ({$serviceName}) إليك.";
        } else {
            $title = 'New service order assigned';
            $body = $cityName !== ''
                ? "Service order {$orderNumber} ({$serviceName}) in {$cityName} has been assigned to you."
                : "Service order {$orderNumber} ({$serviceName}) has been assigned to you.";
        }

        return $this->notify(
            $technicianId,
            'booking_assigned',
            'booking',
            (int) $booking->id,
            $title,
            $body,
            [
                'type' => 'booking_assigned',
                'booking_id' => $booking->id,
                'order_number' => $orderNumber,
                'service_id' => $booking->service_id,
                'service_name' => $serviceName,
                'city_id' => $booking->home?->city_id,
                'city_name' => $cityName,
                'scheduled_at' => $booking->scheduled_at?->toIso8601String(),
                'status' => $booking->status?->code,
            ]
        );
    }

    /**
     * جلب قائمة إشعارات الفني المسجل مع عدد غير المقروءة.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function index(array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        if (!Schema::hasTable('technician_notifications')) {
            return [
                'status' => true,
                'data' => [],
                'meta' => [
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => 20,
                    'total' => 0,
                    'unread_count' => 0,
                ],
            ];
        }

        $query = TechnicianNotification::query()
            ->where('user_id', $actor->id);

        if (array_key_exists('unread_only', $input) && filter_var($input['unread_only'], FILTER_VALIDATE_BOOLEAN)) {
            $query->whereNull('read_at');
        } elseif (array_key_exists('is_read', $input) && $input['is_read'] !== null) {
            $isRead = filter_var($input['is_read'], FILTER_VALIDATE_BOOLEAN);
            $isRead ? $query->whereNotNull('read_at') : $query->whereNull('read_at');
        }

        if (!empty($input['type'])) {
            $query->where('type', trim((string) $input['type']));
        }

        if (!empty($input['reference_type'])) {
            $query->where('reference_type', trim((string) $input['reference_type']));
        }

        $perPage = max(1, min((int) ($input['per_page'] ?? 20), 50));
        $page = $query->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        $unreadCount = TechnicianNotification::query()
            ->where('user_id', $actor->id)
            ->whereNull('read_at')
            ->count();

        $items = $page->getCollection()->map(fn (TechnicianNotification $item) => $this->formatNotification($item))->values();

        return [
            'status' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'unread_count' => $unreadCount,
            ],
        ];
    }

    /**
     * عدد الإشعارات غير المقروءة للفني.
     *
     * @return array<string, mixed>
     */
    public function unreadCount(?User $actor): array
    {
        $this->ensureTechnician($actor);

        $count = Schema::hasTable('technician_notifications')
            ? TechnicianNotification::query()->where('user_id', $actor->id)->whereNull('read_at')->count()
            : 0;

        return [
            'status' => true,
            'data' => [
                'unread_count' => $count,
            ],
        ];
    }

    /**
     * تحديد إشعار واحد كمقروء للفني.
     *
     * @return array<string, mixed>
     */
    public function markRead(?User $actor, int $notificationId): array
    {
        $this->ensureTechnician($actor);

        DomainViolation::unless(
            Schema::hasTable('technician_notifications'),
            FailureReason::NotFound,
            __('Notification not found.')
        );

        return DB::transaction(function () use ($actor, $notificationId) {
            $notification = TechnicianNotification::query()
                ->where('id', $notificationId)
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();

            DomainViolation::unless($notification, FailureReason::NotFound, __('Notification not found.'));

            if ($notification->read_at === null) {
                $notification->update([
                    'read_at' => now(),
                ]);
            }

            DB::afterCommit(fn () => event(new NotificationsChanged(Operation::ApiTechnicianNotificationMarkRead, $actor->id)));

            return [
                'status' => true,
                'message' => __('Notification marked as read.'),
                'data' => $this->formatNotification($notification->fresh()),
            ];
        });
    }

    /**
     * تحديد جميع إشعارات الفني كمقروءة دفعة واحدة.
     *
     * @return array<string, mixed>
     */
    public function markAllRead(?User $actor): array
    {
        $this->ensureTechnician($actor);

        if (!Schema::hasTable('technician_notifications')) {
            return [
                'status' => true,
                'message' => __('All notifications marked as read.'),
                'data' => [
                    'updated_count' => 0,
                    'unread_count' => 0,
                ],
            ];
        }

        return DB::transaction(function () use ($actor) {
            $updatedCount = TechnicianNotification::query()
                ->where('user_id', $actor->id)
                ->whereNull('read_at')
                ->update([
                    'read_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::afterCommit(fn () => event(new NotificationsChanged(Operation::ApiTechnicianNotificationMarkAllRead, $actor->id)));

            return [
                'status' => true,
                'message' => __('All notifications marked as read.'),
                'data' => [
                    'updated_count' => $updatedCount,
                    'unread_count' => 0,
                ],
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function formatNotification(TechnicianNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'type' => $notification->type,
            'reference_type' => $notification->reference_type,
            'reference_id' => $notification->reference_id,
            'title' => $notification->title,
            'body' => $notification->body,
            'data' => $notification->data,
            'is_read' => $notification->read_at !== null,
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }

    private function ensureTechnician(?User $actor): void
    {
        DomainViolation::unless(
            $actor && (bool) $actor->is_technician,
            FailureReason::Forbidden,
            __('Technician profile not found.')
        );
    }

    /**
     * إشعار الفني بقرار العميل (موافقة أو رفض) على طلب العمل الإضافي.
     */
    public function notifyAdditionalWorkDecision(Booking $booking, BookingAdditionalWork $work, bool $approved): ?TechnicianNotification
    {
        $technicianId = (int) ($booking->technician_id ?: $work->provider_id);
        if ($technicianId <= 0) {
            return null;
        }

        $technician = User::query()->find($technicianId);
        if (!$technician || !(bool) $technician->is_technician) {
            return null;
        }

        $locale = in_array($technician->locale, ['ar', 'en'], true) ? $technician->locale : 'ar';
        $amountStr = number_format((float) $work->amount, 2);

        if ($locale === 'ar') {
            $title = $approved ? 'تمت الموافقة على الطلب الإضافي' : 'تم رفض الطلب الإضافي';
            $body = $approved
                ? "وافق العميل على الطلب الإضافي ({$work->reference}) للطلب #{$booking->id} بقيمة {$amountStr} ر.س، ويمكنك تنفيذه الآن."
                : "رفض العميل الطلب الإضافي ({$work->reference}) للطلب #{$booking->id}.";
        } else {
            $title = $approved ? 'Additional work approved' : 'Additional work rejected';
            $body = $approved
                ? "The customer approved additional work ({$work->reference}) for order #{$booking->id} ({$amountStr} SAR). You may proceed."
                : "The customer rejected additional work ({$work->reference}) for order #{$booking->id}.";
        }

        return $this->notify(
            $technicianId,
            $approved ? 'additional_work_approved' : 'additional_work_rejected',
            'booking',
            (int) $booking->id,
            $title,
            $body,
            [
                'booking_id' => (string) $booking->id,
                'additional_work_id' => (string) $work->id,
                'approved' => $approved ? '1' : '0',
            ]
        );
    }
}
