<?php

namespace App\Modules\Emergencies\Services;

use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyAssignmentRule;
use App\Modules\Emergencies\Models\EmergencyProviderAssignment;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Emergencies\Models\EmergencyRequestDecline;
use App\Modules\Emergencies\Models\EmergencyRequestStatus;
use App\Modules\Emergencies\Models\EmergencyRequestUpdate;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ApiAuthService;
use App\Modules\Notifications\Services\TechnicianNotificationService;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderContract;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** محرك التعيين التلقائي لبلاغات الطوارئ لأقرب فني متاح مع إعادة التعيين عند الرفض واستخدام القواعد كمرجع ثانوي. */
class EmergencyAutoAssignmentService
{
    public function __construct(
        private readonly TechnicianNotificationService $notifications,
        private readonly ApiAuthService $authService,
    ) {
    }

    /**
     * البحث عن أقرب فني متاح لموقع الطلب (مع استبعاد من رفضوا الطلب مسبقاً)،
     * واستخدام قواعد التعيين كمرجع ثانوي، ثم إرسال إشعار Firebase للفني.
     *
     * @param EmergencyRequest $emergency
     * @param array<int, int> $excludeTechnicianIds
     * @param bool $allowReassignment
     */
    public function assignIfMatched(
        EmergencyRequest $emergency,
        array $excludeTechnicianIds = [],
        bool $allowReassignment = false
    ): ?EmergencyProviderAssignment {
        if (!$allowReassignment && ($emergency->handled_by !== null || EmergencyProviderAssignment::query()->where('emergency_request_id', $emergency->id)->exists())) {
            return null;
        }

        // عدم التعيين التلقائي إلا بعد تأكيد الدفع
        $emergency->loadMissing('payments.status');
        if ($emergency->paymentState() !== 'paid') {
            return null;
        }

        $emergency->loadMissing(['home.city.translations', 'home.city.region', 'emergencyType.translations']);

        $assignedStatus = EmergencyRequestStatus::query()
            ->where('code', EmergencyStatusCode::Assigned->value)
            ->first();

        if (!$assignedStatus) {
            return null;
        }

        $excludedIds = $this->collectExcludedTechnicianIds($emergency->id, $excludeTechnicianIds);

        $techniciansQuery = User::query()
            ->where('is_technician', true)
            ->whereNotNull('provider_profile_id')
            ->whereHas('providerProfile', fn ($q) => $q->where('is_approved', true))
            ->with('providerProfile');

        if ($excludedIds !== []) {
            $techniciansQuery->whereNotIn('id', $excludedIds);
        }

        $technicians = $techniciansQuery->get();
        if ($technicians->isEmpty()) {
            return null;
        }

        $providerIds = $technicians->pluck('provider_profile_id')->filter()->unique()->values()->all();
        $contractsByProvider = $this->loadActiveContractsByProvider($providerIds);
        $rulesByTechnician = $this->loadActiveRulesByTechnician($technicians->pluck('id')->all());
        $workloadByTech = $this->loadActiveWorkloadByTechnician($technicians->pluck('id')->all());

        $homeLat = $emergency->home?->latitude !== null ? (float) $emergency->home->latitude : null;
        $homeLng = $emergency->home?->longitude !== null ? (float) $emergency->home->longitude : null;
        $cityId = $emergency->home?->city_id ? (int) $emergency->home->city_id : null;
        $regionId = $emergency->home?->city?->region_id ? (int) $emergency->home->city->region_id : null;

        $candidates = [];

        foreach ($technicians as $technician) {
            $providerId = (int) $technician->provider_profile_id;
            $contract = $contractsByProvider[$providerId] ?? null;
            if (!$contract) {
                continue;
            }

            $availability = $this->authService->technicianAvailability($technician);

            // استبعاد الفني الذي أوقف التوفر يدوياً (غير متاح / أوفلاين)
            if ($availability['manual_availability'] === false) {
                continue;
            }

            $distanceKm = null;
            if ($homeLat !== null && $homeLng !== null) {
                $techLocation = $this->authService->technicianLastLocation($technician);
                if ($techLocation !== null) {
                    $distanceKm = $this->calculateDistanceKm(
                        $homeLat,
                        $homeLng,
                        $techLocation['latitude'],
                        $techLocation['longitude']
                    );
                }
            }

            [$bestRule, $ruleScore, $rulePriority] = $this->evaluateSecondaryRuleMatch(
                $rulesByTechnician->get((int) $technician->id, collect()),
                $providerId,
                $regionId,
                $cityId,
                (int) $emergency->emergency_type_id
            );

            $candidates[] = [
                'technician' => $technician,
                'contract' => $contract,
                'rule' => $bestRule,
                'available_rank' => !empty($availability['is_available']) ? 1 : 0,
                'has_distance' => $distanceKm !== null ? 1 : 0,
                'distance_km' => $distanceKm,
                'rule_score' => $ruleScore,
                'rule_priority' => $rulePriority,
                'workload' => (int) ($workloadByTech[(int) $technician->id] ?? 0),
            ];
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, function (array $a, array $b): int {
            return [
                $b['available_rank'],
                $b['has_distance'],
                $a['distance_km'] ?? PHP_FLOAT_MAX,
                $b['rule_score'],
                $b['rule_priority'],
                $a['workload'],
                $a['technician']->id,
            ] <=> [
                $a['available_rank'],
                $a['has_distance'],
                $b['distance_km'] ?? PHP_FLOAT_MAX,
                $a['rule_score'],
                $a['rule_priority'],
                $b['workload'],
                $b['technician']->id,
            ];
        });

        /** @var User $bestTech */
        $bestTech = $candidates[0]['technician'];
        /** @var ProviderContract $bestContract */
        $bestContract = $candidates[0]['contract'];
        /** @var EmergencyAssignmentRule|null $bestRule */
        $bestRule = $candidates[0]['rule'];
        /** @var float|null $bestDistance */
        $bestDistance = $candidates[0]['distance_km'];

        $providerNote = $bestDistance !== null
            ? "Auto-assigned to nearest technician ({$bestDistance} km)" . ($bestRule ? " | rule #{$bestRule->id}" : '')
            : ($bestRule ? "Auto-assigned by rule #{$bestRule->id}" : 'Auto-assigned to available technician');

        $assignment = EmergencyProviderAssignment::query()->updateOrCreate(
            ['emergency_request_id' => $emergency->id],
            [
                'provider_profile_id' => $bestTech->provider_profile_id,
                'provider_contract_id' => $bestContract->id,
                'assigned_at' => now(),
                'provider_note' => $providerNote,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $emergency->update([
            'status_id' => $assignedStatus->id,
            'handled_by' => $bestTech->id,
            'dispatched_at' => $emergency->dispatched_at ?? now(),
            'updated_at' => now(),
        ]);

        $updateNote = $bestDistance !== null
            ? __('Auto-assigned to nearest technician :technician (:provider) at :distance km.', [
                'technician' => $bestTech->name,
                'provider' => $bestTech->providerProfile?->company_name ?? ('#' . $bestTech->provider_profile_id),
                'distance' => $bestDistance,
            ])
            : ($bestRule
                ? __('Auto-assigned to technician :technician (:provider) via rule #:rule.', [
                    'technician' => $bestTech->name,
                    'provider' => $bestTech->providerProfile?->company_name ?? ('#' . $bestTech->provider_profile_id),
                    'rule' => $bestRule->id,
                ])
                : __('Auto-assigned to technician :technician (:provider).', [
                    'technician' => $bestTech->name,
                    'provider' => $bestTech->providerProfile?->company_name ?? ('#' . $bestTech->provider_profile_id),
                ]));

        EmergencyRequestUpdate::query()->create([
            'emergency_request_id' => $emergency->id,
            'status_id' => $assignedStatus->id,
            'updated_by' => null,
            'note' => $updateNote,
            'created_at' => now(),
        ]);

        $emergencyId = (int) $emergency->id;
        $technicianId = (int) $bestTech->id;

        DB::afterCommit(function () use ($emergencyId, $technicianId, $bestDistance): void {
            $freshEmergency = EmergencyRequest::query()
                ->with(['home.city.translations', 'emergencyType.translations'])
                ->find($emergencyId);

            if ($freshEmergency) {
                $this->notifyTechnician($freshEmergency, $technicianId, $bestDistance);
            }
        });

        return $assignment;
    }

    /**
     * إرسال إشعار Firebase (FCM) للفني عند إسناد بلاغ طوارئ إليه.
     */
    public function notifyTechnician(EmergencyRequest $emergency, int $technicianId, ?float $distanceKm = null): void
    {
        $technician = User::query()->find($technicianId);
        if (!$technician || !$technician->is_technician) {
            return;
        }

        $locale = in_array($technician->locale, ['ar', 'en'], true) ? $technician->locale : 'ar';
        $emergency->loadMissing(['home.city.translations', 'emergencyType.translations']);

        $typeName = $emergency->emergencyType?->translations->firstWhere('locale', $locale)?->name
            ?? $emergency->emergencyType?->translations->firstWhere('locale', 'ar')?->name
            ?? $emergency->emergencyType?->code
            ?? ($locale === 'ar' ? 'طوارئ' : 'Emergency');

        $cityName = $emergency->home?->city?->translations->firstWhere('locale', $locale)?->name
            ?? $emergency->home?->city?->translations->firstWhere('locale', 'ar')?->name
            ?? $emergency->home?->city?->code
            ?? '';

        $reference = $emergency->reference ?: ('EM-' . $emergency->id);

        if ($locale === 'ar') {
            $title = 'بلاغ طوارئ جديد مسند إليك';
            $body = $cityName !== ''
                ? "تم إسناد بلاغ طوارئ #{$reference} ({$typeName}) في {$cityName}."
                : "تم إسناد بلاغ طوارئ #{$reference} ({$typeName}) إليك.";
        } else {
            $title = 'New emergency request assigned';
            $body = $cityName !== ''
                ? "Emergency #{$reference} ({$typeName}) in {$cityName} has been assigned to you."
                : "Emergency #{$reference} ({$typeName}) has been assigned to you.";
        }

        $payload = [
            'type' => 'emergency_assigned',
            'emergency_id' => $emergency->id,
            'reference' => $reference,
            'emergency_type_id' => $emergency->emergency_type_id,
            'emergency_type_name' => $typeName,
            'city_id' => $emergency->home?->city_id,
            'city_name' => $cityName,
            'status' => EmergencyStatusCode::Assigned->value,
        ];

        if ($distanceKm !== null) {
            $payload['distance_km'] = $distanceKm;
        }

        $this->notifications->notify(
            $technicianId,
            'emergency_assigned',
            'emergency',
            (int) $emergency->id,
            $title,
            $body,
            $payload
        );

        app(\App\Modules\Notifications\Services\ResidentNotificationService::class)
            ->notifyEmergencyTechnicianAssigned($emergency, $technicianId);
    }

    /**
     * جمع معرفات الفنيين المستبعدين بسبب الرفض المسبق لهذا الطلب.
     *
     * @param int $emergencyId
     * @param array<int, int> $extraExcludeIds
     * @return array<int, int>
     */
    private function collectExcludedTechnicianIds(int $emergencyId, array $extraExcludeIds): array
    {
        $ids = array_map('intval', $extraExcludeIds);

        $cached = Cache::get("emergency_declined_techs_{$emergencyId}", []);
        if (is_array($cached)) {
            $ids = array_merge($ids, array_map('intval', $cached));
        }

        if (Schema::hasTable('emergency_request_declines')) {
            $dbIds = EmergencyRequestDecline::query()
                ->where('emergency_request_id', $emergencyId)
                ->pluck('technician_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $ids = array_merge($ids, $dbIds);
        }

        return array_values(array_unique(array_filter($ids, fn (int $id) => $id > 0)));
    }

    /**
     * تحميل أحدث عقد نشط لكل مزود خدمة مؤهل.
     *
     * @param array<int, int> $providerIds
     * @return array<int, ProviderContract>
     */
    private function loadActiveContractsByProvider(array $providerIds): array
    {
        if ($providerIds === []) {
            return [];
        }

        $contracts = ProviderContract::query()
            ->whereIn('provider_profile_id', $providerIds)
            ->whereHas('status', fn ($q) => $q->where('code', ContractStatusCode::Active->value))
            ->whereDate('starts_on', '<=', today())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
            ->orderByDesc('starts_on')
            ->get();

        $byProvider = [];
        foreach ($contracts as $contract) {
            $pid = (int) $contract->provider_profile_id;
            if (!array_key_exists($pid, $byProvider)) {
                $byProvider[$pid] = $contract;
            }
        }

        return $byProvider;
    }

    /**
     * تحميل قواعد التعيين النشطة للفنيين لاستخدامها كمرجع ثانوي للترتيب.
     *
     * @param array<int, int> $technicianIds
     * @return Collection<int, Collection<int, EmergencyAssignmentRule>>
     */
    private function loadActiveRulesByTechnician(array $technicianIds): Collection
    {
        if (
            $technicianIds === []
            || !Schema::hasTable('emergency_assignment_rules')
            || !Schema::hasTable('emergency_assignment_rule_cities')
        ) {
            return collect();
        }

        return EmergencyAssignmentRule::query()
            ->active()
            ->whereIn('technician_id', $technicianIds)
            ->with('cities:id')
            ->get()
            ->groupBy(fn (EmergencyAssignmentRule $rule) => (int) $rule->technician_id);
    }

    /**
     * تحميل عدد بلاغات الطوارئ النشطة المسندة حالياً لكل فني.
     *
     * @param array<int, int> $technicianIds
     * @return array<int, int>
     */
    private function loadActiveWorkloadByTechnician(array $technicianIds): array
    {
        if ($technicianIds === []) {
            return [];
        }

        return EmergencyRequest::query()
            ->selectRaw('handled_by, COUNT(*) as total')
            ->whereIn('handled_by', $technicianIds)
            ->whereHas('status', fn ($q) => $q->whereIn('code', [
                EmergencyStatusCode::Assigned->value,
                EmergencyStatusCode::DelegateAccepted->value,
                EmergencyStatusCode::OnTheWay->value,
            ]))
            ->groupBy('handled_by')
            ->pluck('total', 'handled_by')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    /**
     * تقييم مدى تطابق قواعد التعيين الثانوية للفني مع البلاغ الحالي.
     *
     * @param Collection<int, EmergencyAssignmentRule> $rules
     * @return array{0: EmergencyAssignmentRule|null, 1: int, 2: int}
     */
    private function evaluateSecondaryRuleMatch(
        Collection $rules,
        int $providerId,
        ?int $regionId,
        ?int $cityId,
        int $emergencyTypeId
    ): array {
        $bestRule = null;
        $bestScore = 0;
        $bestPriority = 0;

        foreach ($rules as $rule) {
            if ((int) $rule->provider_profile_id !== $providerId) {
                continue;
            }

            $matchesRegion = $regionId !== null && (int) $rule->region_id === $regionId;
            $hasCities = $rule->cities->isNotEmpty();
            $matchesCity = $cityId !== null && $rule->cities->contains('id', $cityId);
            $matchesExactType = (int) $rule->emergency_type_id === $emergencyTypeId;
            $matchesAnyType = $rule->emergency_type_id === null;

            if (!$matchesExactType && !$matchesAnyType) {
                continue;
            }

            if ($matchesRegion && $hasCities && !$matchesCity) {
                continue;
            }

            $score = 0;
            if ($matchesRegion) {
                $score += $matchesCity ? 1000 : 500;
            }
            if ($matchesExactType) {
                $score += 300;
            } elseif ($matchesAnyType) {
                $score += 100;
            }

            $priority = (int) $rule->priority;
            if ($score > $bestScore || ($score === $bestScore && $priority > $bestPriority)) {
                $bestScore = $score;
                $bestPriority = $priority;
                $bestRule = $rule;
            }
        }

        return [$bestRule, $bestScore, $bestPriority];
    }

    /**
     * حساب المسافة الجغرافية بين نقطتين بالكيلومتر باستخدام صيغة Haversine.
     */
    private function calculateDistanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));

        return round($earthRadiusKm * $c, 2);
    }
}
