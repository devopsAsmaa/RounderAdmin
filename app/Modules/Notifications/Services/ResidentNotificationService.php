<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingAdditionalWork;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\NotificationType;
use App\Modules\Notifications\Models\ResidentNotification;

/** إرسال إشعارات العملاء في قاعدة البيانات (ويُبث تلقائياً عبر Firebase عبر ResidentNotificationObserver). */
class ResidentNotificationService
{
    public function resolveResidentLocale(?User $resident): string
    {
        return $resident && in_array($resident->locale, ['ar', 'en', 'ur'], true)
            ? $resident->locale
            : app()->getLocale();
    }

    /**
     * إشعار العميل عند تعيين فني لطلب صيانة.
     */
    public function notifyTechnicianAssigned(Booking $booking, int $technicianId): ?ResidentNotification
    {
        if (!$booking->resident_id) {
            return null;
        }

        $resident = User::query()->find($booking->resident_id);
        $technician = User::query()->find($technicianId);
        if (!$resident || !$technician) {
            return null;
        }

        $typeId = $this->typeIdFor('booking_status_changed');
        if (!$typeId) {
            return null;
        }

        $locale = $this->resolveResidentLocale($resident);
        $techName = $technician->name ?: ('#' . $technician->id);

        if ($locale === 'en') {
            $title = 'Technician assigned to your order';
            $body = "Technician {$techName} has been assigned to your service order #{$booking->id}.";
        } else {
            $title = 'تم تعيين فني لطلبك';
            $body = "تم تعيين الفني {$techName} لطلب الصيانة #{$booking->id}.";
        }

        return ResidentNotification::query()->create([
            'user_id' => $resident->id,
            'notification_type_id' => $typeId,
            'reference_type' => 'booking',
            'reference_id' => $booking->id,
            'title' => $title,
            'body' => $body,
            'read_at' => null,
        ]);
    }

    /**
     * إشعار العميل عند تعيين فني لبلاغ طوارئ.
     */
    public function notifyEmergencyTechnicianAssigned(EmergencyRequest $emergency, int $technicianId): ?ResidentNotification
    {
        if (!$emergency->resident_id) {
            return null;
        }

        $resident = User::query()->find($emergency->resident_id);
        $technician = User::query()->find($technicianId);
        if (!$resident || !$technician) {
            return null;
        }

        $typeId = $this->typeIdFor('emergency_status_changed', 'booking_status_changed');
        if (!$typeId) {
            return null;
        }

        $locale = $this->resolveResidentLocale($resident);
        $techName = $technician->name ?: ('#' . $technician->id);
        $ref = $emergency->reference ?: ('EM-' . $emergency->id);

        if ($locale === 'en') {
            $title = 'Technician assigned to your emergency request';
            $body = "Technician {$techName} has been assigned to emergency request {$ref}.";
        } else {
            $title = 'تم تعيين فني لبلاغ الطوارئ';
            $body = "تم تعيين الفني {$techName} لبلاغ الطوارئ {$ref}.";
        }

        return ResidentNotification::query()->create([
            'user_id' => $resident->id,
            'notification_type_id' => $typeId,
            'reference_type' => 'emergency',
            'reference_id' => $emergency->id,
            'title' => $title,
            'body' => $body,
            'read_at' => null,
        ]);
    }

    /**
     * إشعار العميل بتغيير حالة طلب الصيانة بلغة العميل نفسه.
     */
    public function notifyBookingStatusChanged(Booking $booking, string $title, string $body): ?ResidentNotification
    {
        if (!$booking->resident_id) {
            return null;
        }

        $typeId = $this->typeIdFor('booking_status_changed');
        if (!$typeId) {
            return null;
        }

        return ResidentNotification::query()->create([
            'user_id' => $booking->resident_id,
            'notification_type_id' => $typeId,
            'reference_type' => 'booking',
            'reference_id' => $booking->id,
            'title' => $title,
            'body' => $body,
            'read_at' => null,
        ]);
    }

    /**
     * إشعار العميل بتغيير حالة بلاغ الطوارئ بلغة العميل نفسه.
     */
    public function notifyEmergencyStatusChanged(EmergencyRequest $emergency, string $title, string $body): ?ResidentNotification
    {
        if (!$emergency->resident_id) {
            return null;
        }

        $typeId = $this->typeIdFor('emergency_status_changed', 'booking_status_changed');
        if (!$typeId) {
            return null;
        }

        return ResidentNotification::query()->create([
            'user_id' => $emergency->resident_id,
            'notification_type_id' => $typeId,
            'reference_type' => 'emergency',
            'reference_id' => $emergency->id,
            'title' => $title,
            'body' => $body,
            'read_at' => null,
        ]);
    }

    /**
     * إشعار العميل عند إضافة طلب عمل إضافي من المندوب بانتظار موافقته.
     */
    public function notifyAdditionalWorkRequested(Booking $booking, BookingAdditionalWork $work): ?ResidentNotification
    {
        if (!$booking->resident_id) {
            return null;
        }

        $resident = User::query()->find($booking->resident_id);
        if (!$resident) {
            return null;
        }

        $typeId = $this->typeIdFor('booking_status_changed');
        if (!$typeId) {
            return null;
        }

        $locale = $this->resolveResidentLocale($resident);
        $amountStr = number_format((float) $work->amount, 2);

        if ($locale === 'en') {
            $title = 'Additional work request';
            $body = "The technician requested additional work for order #{$booking->id} ({$work->description}) for {$amountStr} SAR. Please approve or reject.";
        } else {
            $title = 'طلب عمل إضافي على طلبك';
            $body = "أضاف الفني طلباً إضافياً للطلب #{$booking->id} ({$work->description}) بقيمة {$amountStr} ر.س. يرجى الموافقة أو الرفض.";
        }

        return ResidentNotification::query()->create([
            'user_id' => $resident->id,
            'notification_type_id' => $typeId,
            'reference_type' => 'booking',
            'reference_id' => $booking->id,
            'title' => $title,
            'body' => $body,
            'read_at' => null,
        ]);
    }

    private function typeIdFor(string $primaryCode, ?string $fallbackCode = null): ?int
    {
        $id = NotificationType::query()->where('code', $primaryCode)->value('id');
        if ($id === null && $fallbackCode !== null) {
            $id = NotificationType::query()->where('code', $fallbackCode)->value('id');
        }

        return $id !== null ? (int) $id : (NotificationType::query()->value('id') ? (int) NotificationType::query()->value('id') : null);
    }
}
