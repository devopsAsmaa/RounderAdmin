<?php

namespace App\Modules\Notifications\Services;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Identity\Events\TechnicianLocationUpdated;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\AlertType;
use App\Modules\Notifications\Models\ProviderNotification;
use App\Modules\Notifications\Models\TechnicianLocationStay;
use App\Modules\Properties\Models\Home;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * خدمة مراقبة بقاء المندوب في موقع العميل بدءاً من حالة الطلب.
 *  يبدأ العد فقط عند انتقال الطلب لحالة التنفيذ
 * يستمر التتبع حتى لو أغلق المندوب الطلب.  
 * عند تجاوز المدة (30 دقيقة افتراضياً) في موقع العميل: تنبيه جرس لخدمة العملاء + جرس لليوزر الرئيسي للشركة + تلوين أحمر دائم حتى المراجعة.
 */
class TechnicianOverstayService
{
    private static ?bool $hasStaysTableCache = null;
    private static ?bool $hasProviderNotificationsTableCache = null;

    public function __construct(private readonly AdminAlertService $adminAlerts)
    {
    }

    private function hasStaysTable(): bool
    {
        return self::$hasStaysTableCache ??= Schema::hasTable('technician_location_stays');
    }

    private function hasProviderNotificationsTable(): bool
    {
        return self::$hasProviderNotificationsTableCache ??= Schema::hasTable('provider_notifications');
    }

    public function thresholdMinutes(): int
    {
        return max(1, (int) config('services.overstay.minutes', 30));
    }

    /**
     * تحديد مدة البقاء المتوقعة بالدقائق للطلب (من الخدمة الفرعية للحجوزات أو الافتراضي 30).
     */
    public function resolveThresholdMinutes(string $referenceType, int $referenceId, ?int $explicitMinutes = null): int
    {
        if ($explicitMinutes !== null && $explicitMinutes > 0) {
            return $explicitMinutes;
        }

        if ($referenceType === 'booking') {
            $booking = Booking::query()
                ->with('subService:id,estimated_time_minutes')
                ->find($referenceId);

            $estimated = (int) ($booking?->subService?->estimated_time_minutes ?? 0);
            if ($estimated > 0) {
                return $estimated;
            }
        }

        if ($referenceType === 'emergency') {
            $emergency = EmergencyRequest::query()
                ->with('emergencyType:id,estimated_time_minutes')
                ->find($referenceId);

            $estimated = (int) ($emergency?->emergencyType?->estimated_time_minutes ?? 0);
            if ($estimated > 0) {
                return $estimated;
            }
        }

        return $this->thresholdMinutes();
    }

    private function stayThresholdMinutes(TechnicianLocationStay $stay): int
    {
        return max(1, (int) ($stay->threshold_minutes ?? $this->thresholdMinutes()));
    }

    public function stayRadiusMeters(): int
    {
        return max(10, (int) config('services.overstay.radius_meters', 100));
    }

    public function exitRadiusMeters(): int
    {
        return max($this->stayRadiusMeters() + 20, (int) config('services.overstay.exit_radius_meters', 150));
    }

    /**
     * بدء مراقبة بقاء المندوب عند بدء الطلب (من تغيّر الحالة فقط).
     */
    public function startMonitoring(User $technician, ?Home $home, string $referenceType, int $referenceId, ?int $thresholdMinutes = null): ?TechnicianLocationStay
    {
        if (!$technician->is_technician || !$this->hasStaysTable()) {
            return null;
        }

        $existing = TechnicianLocationStay::query()
            ->where('technician_id', $technician->id)
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->whereIn('status', [TechnicianLocationStay::STATUS_MONITORING, TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE])
            ->first();

        if ($existing) {
            return $existing;
        }

        $homeLat = $home?->latitude !== null ? (float) $home->latitude : ($technician->latitude !== null ? (float) $technician->latitude : null);
        $homeLng = $home?->longitude !== null ? (float) $home->longitude : ($technician->longitude !== null ? (float) $technician->longitude : null);

        return TechnicianLocationStay::query()->create([
            'technician_id' => $technician->id,
            'provider_profile_id' => $technician->provider_profile_id,
            'home_id' => $home?->id,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'threshold_minutes' => $this->resolveThresholdMinutes($referenceType, $referenceId, $thresholdMinutes),
            'home_latitude' => $homeLat,
            'home_longitude' => $homeLng,
            'entered_at' => now(),
            'last_seen_at' => now(),
            'status' => TechnicianLocationStay::STATUS_MONITORING,
        ]);
    }

    /**
     * توثيق إكمال الطلب دون إيقاف المراقبة أو إزالة اللون الأحمر.
     */
    public function markOrderClosed(string $referenceType, int $referenceId): void
    {
        if (!$this->hasStaysTable()) {
            return;
        }

        TechnicianLocationStay::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->whereNull('order_closed_at')
            ->update(['order_closed_at' => now()]);
    }

    /**
     * إنهاء المراقبة المفتوحة (قبل التجاوز فقط) عند إلغاء الطلب أو تغيير المندوب المسند إليه،
     * دون المساس بأي تنبيه أحمر نشط (overstay_active).
     */
    public function cancelMonitoring(string $referenceType, int $referenceId, ?int $onlyTechnicianId = null): void
    {
        if (!$this->hasStaysTable()) {
            return;
        }

        $now = now();
        $query = TechnicianLocationStay::query()
            ->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->where('status', TechnicianLocationStay::STATUS_MONITORING);

        if ($onlyTechnicianId !== null) {
            $query->where('technician_id', $onlyTechnicianId);
        }

        $query->update([
            'status' => TechnicianLocationStay::STATUS_LEFT,
            'left_at' => $now,
            'order_closed_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * تقييم موقع المندوب الجديد مقابل سجلات المراقبة المفتوحة له فقط .
     */
    public function evaluateLocation(User $technician, float $lat, float $lng): void
    {
        if (!$technician->is_technician || !$this->hasStaysTable()) {
            return;
        }

        $stays = TechnicianLocationStay::query()
            ->where('technician_id', $technician->id)
            ->whereIn('status', [TechnicianLocationStay::STATUS_MONITORING, TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE])
            ->get();

        if ($stays->isEmpty()) {
            return;
        }

        $stayRadius = $this->stayRadiusMeters();
        $exitRadius = $this->exitRadiusMeters();

        foreach ($stays as $stay) {
            if ($stay->home_latitude === null || $stay->home_longitude === null) {
                $stay->forceFill([
                    'home_latitude' => $lat,
                    'home_longitude' => $lng,
                    'last_seen_at' => now(),
                    'last_distance_meters' => 0,
                ])->save();
                $distance = 0;
            } else {
                $distance = $this->distanceMeters($lat, $lng, (float) $stay->home_latitude, (float) $stay->home_longitude);
            }

            if ($distance > $exitRadius) {
                $updates = [
                    'last_distance_meters' => $distance,
                    'last_seen_at' => now(),
                ];
                if ($stay->left_at === null) {
                    $updates['left_at'] = now();
                }
                // لو غادر قبل تجاوز الـ 30 دقيقة نُغلق المراقبة؛ أما لو تجاوزها بالفعل فيظل أحمر حتى مراجعة خدمة العملاء.
                if ($stay->status === TechnicianLocationStay::STATUS_MONITORING) {
                    $updates['status'] = TechnicianLocationStay::STATUS_LEFT;
                }
                $stay->forceFill($updates)->save();
                continue;
            }

            $stay->forceFill([
                'last_distance_meters' => $distance,
                'last_seen_at' => now(),
            ])->save();

            $stayThreshold = $this->stayThresholdMinutes($stay);

            if (
                $stay->status === TechnicianLocationStay::STATUS_MONITORING
                && $distance <= $stayRadius
                && $stay->entered_at !== null
                && $stay->entered_at->lte(now()->subMinutes($stayThreshold))
            ) {
                $this->triggerOverstayAlert($stay);
            }
        }
    }

    /**
     * فحص مجدول خفيف (كل 5 دقائق) لاكتشاف أي مندوب تجاوز 30 دقيقة دون إرسال GPS جديد.
     */
    public function checkPendingOverstays(): int
    {
        if (!$this->hasStaysTable()) {
            return 0;
        }

        $now = now();
        $triggered = 0;

        TechnicianLocationStay::query()
            ->with('technician.providerProfile:id,company_name,user_id')
            ->where('status', TechnicianLocationStay::STATUS_MONITORING)
            ->whereNull('left_at')
            ->whereNull('alerted_at')
            ->chunkById(100, function ($stays) use (&$triggered, $now): void {
                foreach ($stays as $stay) {
                    $stayThreshold = $this->stayThresholdMinutes($stay);
                    if ($stay->entered_at === null || $stay->entered_at->gt($now->copy()->subMinutes($stayThreshold))) {
                        continue;
                    }

                    $this->triggerOverstayAlert($stay);
                    $triggered++;

                    if ($stay->technician) {
                        try {
                            broadcast(new TechnicianLocationUpdated($stay->technician));
                        } catch (\Throwable $e) {
                            Log::warning('Overstay scheduler broadcast failed.', [
                                'technician_id' => $stay->technician_id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }
                }
            });

        return $triggered;
    }

    /**
     * إطلاق تنبيه التجاوز مرة واحدة: حالة حمراء + جرس الأدمن + جرس اليوزر الرئيسي للشركة.
     */
    public function triggerOverstayAlert(TechnicianLocationStay $stay): void
    {
        if ($stay->alerted_at !== null) {
            return;
        }

        DB::transaction(function () use ($stay): void {
            $locked = TechnicianLocationStay::query()
                ->with('technician:id,name')
                ->lockForUpdate()
                ->find($stay->id);
            if (!$locked || $locked->alerted_at !== null) {
                return;
            }

            $locked->forceFill([
                'status' => TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE,
                'alerted_at' => now(),
            ])->save();

            $this->adminAlerts->record(AlertType::TechnicianOverstay, $locked->id);

            $this->notifyProviderMainUser($locked);
        });

        $stay->refresh();
    }

    /**
     * إغلاق التنبيه الأحمر من قِبل موظف خدمة العملاء (Idempotent) وبث التحديث للخريطة.
     */
    public function resolveStay(int $stayId, Admin $admin): TechnicianLocationStay
    {
        $wasResolvedNow = false;

        $stay = DB::transaction(function () use ($stayId, $admin, &$wasResolvedNow): TechnicianLocationStay {
            $locked = TechnicianLocationStay::query()
                ->with('technician.providerProfile:id,company_name')
                ->lockForUpdate()
                ->findOrFail($stayId);

            if ($locked->status === TechnicianLocationStay::STATUS_RESOLVED) {
                return $locked;
            }

            $locked->forceFill([
                'status' => TechnicianLocationStay::STATUS_RESOLVED,
                'resolved_at' => now(),
                'resolved_by_admin_id' => $admin->id,
            ])->save();

            $wasResolvedNow = true;

            return $locked;
        });

        if ($wasResolvedNow && $stay->technician) {
            try {
                broadcast(new TechnicianLocationUpdated($stay->technician));
            } catch (\Throwable $e) {
                Log::warning('Overstay resolve broadcast failed.', [
                    'technician_id' => $stay->technician_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $stay;
    }

    /**
     * جلب التنبيهات الحمراء النشطة لمجموعة مندوبين باستعلام واحد فقط .
     *
     * @param array<int, int> $technicianIds
     * @return array<int, array<string, mixed>>
     */
    public function activeOverstaysForTechnicians(array $technicianIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $technicianIds)));
        if ($ids === [] || !$this->hasStaysTable()) {
            return [];
        }

        $stays = TechnicianLocationStay::query()
            ->whereIn('technician_id', $ids)
            ->where('status', TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE)
            ->orderByDesc('alerted_at')
            ->get()
            ->unique('technician_id');

        $map = [];
        foreach ($stays as $stay) {
            $map[$stay->technician_id] = $this->formatOverstay($stay);
        }

        return $map;
    }

    /** @return array<string, mixed> */
    public function activeOverstayForTechnician(int $technicianId): array
    {
        $map = $this->activeOverstaysForTechnicians([$technicianId]);

        return $map[$technicianId] ?? $this->formatOverstay(null);
    }

    /**
     * حالة التتبع الحالية للفني لإبلاغ تطبيق الموبايل باستمرار أو إيقاف إرسال الموقع.
     *
     * @return array{should_track_location: bool, tracking_status: string}
     */
    public function trackingStatusForTechnician(int $technicianId): array
    {
        if (!$this->hasStaysTable()) {
            return [
                'should_track_location' => false,
                'tracking_status' => 'stopped',
            ];
        }

        $activeStay = TechnicianLocationStay::query()
            ->where('technician_id', $technicianId)
            ->whereIn('status', [
                TechnicianLocationStay::STATUS_MONITORING,
                TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE,
            ])
            ->whereNull('left_at')
            ->orderByDesc('id')
            ->first(['id', 'status']);

        return [
            'should_track_location' => $activeStay !== null,
            'tracking_status' => $activeStay ? $activeStay->status : 'stopped',
        ];
    }

    /** @return array<string, mixed> */
    public function formatOverstay(?TechnicianLocationStay $stay): array
    {
        if (!$stay || $stay->status !== TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE) {
            return [
                'active' => false,
                'stay_id' => null,
                'entered_at' => null,
                'alerted_at' => null,
                'left_at' => null,
                'order_closed_at' => null,
                'minutes' => 0,
                'threshold_minutes' => null,
                'reference_type' => null,
                'reference_id' => null,
            ];
        }

        $stayThreshold = $this->stayThresholdMinutes($stay);
        $end = $stay->left_at ?? now();
        $minutes = $stay->entered_at ? max(1, (int) $stay->entered_at->diffInMinutes($end)) : $stayThreshold;

        return [
            'active' => true,
            'stay_id' => $stay->id,
            'entered_at' => $stay->entered_at?->toIso8601String(),
            'alerted_at' => $stay->alerted_at?->toIso8601String(),
            'left_at' => $stay->left_at?->toIso8601String(),
            'order_closed_at' => $stay->order_closed_at?->toIso8601String(),
            'minutes' => $minutes,
            'threshold_minutes' => $stayThreshold,
            'reference_type' => $stay->reference_type,
            'reference_id' => $stay->reference_id,
        ];
    }

    private function notifyProviderMainUser(TechnicianLocationStay $stay): void
    {
        if (!$this->hasProviderNotificationsTable() || !$stay->provider_profile_id) {
            return;
        }

        $provider = ProviderProfile::query()->with('user:id,locale')->find($stay->provider_profile_id);
        if (!$provider || !$provider->user_id) {
            return;
        }

        $locale = in_array($provider->user?->locale, ['ar', 'en'], true) ? $provider->user->locale : 'ar';
        $techName = $stay->technician?->name ?? ('#' . $stay->technician_id);
        $stayThreshold = $this->stayThresholdMinutes($stay);
        $minutes = $stay->entered_at ? max($stayThreshold, (int) $stay->entered_at->diffInMinutes(now())) : $stayThreshold;

        if ($locale === 'en') {
            $refLabel = $stay->reference_type === 'emergency'
                ? "Emergency #{$stay->reference_id}"
                : "Order #{$stay->reference_id}";
            $title = 'Technician overstay alert at customer location';
            $body = "Technician {$techName} stayed over {$minutes} min at customer location ({$refLabel}).";
        } else {
            $refLabel = $stay->reference_type === 'emergency'
                ? "بلاغ طوارئ #{$stay->reference_id}"
                : "طلب رقم #{$stay->reference_id}";
            $title = 'تنبيه تجاوز مدة بقاء مندوب لدى عميل';
            $body = "المندوب {$techName} تجاوز {$minutes} دقيقة في موقع العميل ({$refLabel}).";
        }

        ProviderNotification::query()->create([
            'provider_profile_id' => $provider->id,
            'user_id' => $provider->user_id,
            'type' => AlertType::TechnicianOverstay->value,
            'title' => $title,
            'body' => $body,
            'data' => [
                'stay_id' => $stay->id,
                'technician_id' => $stay->technician_id,
                'technician_name' => $techName,
                'reference_type' => $stay->reference_type,
                'reference_id' => $stay->reference_id,
                'minutes' => $minutes,
            ],
        ]);
    }

    /** حساب المسافة بالمتر  . */
    private function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $earthRadius = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round(2 * $earthRadius * asin(min(1.0, sqrt($a))));
    }
}
