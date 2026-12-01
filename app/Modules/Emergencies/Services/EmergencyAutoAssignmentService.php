<?php

namespace App\Modules\Emergencies\Services;

use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyAssignmentRule;
use App\Modules\Emergencies\Models\EmergencyProviderAssignment;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Emergencies\Models\EmergencyRequestStatus;
use App\Modules\Emergencies\Models\EmergencyRequestUpdate;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ApiAuthService;
use App\Modules\Notifications\Services\FcmNotificationService;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** محرك التعيين التلقائي لبلاغات الطوارئ حسب قواعد المزود ونوع الطوارئ والمنطقة والمدن. */
class EmergencyAutoAssignmentService
{
    public function __construct(
        private readonly FcmNotificationService $fcm,
        private readonly ApiAuthService $authService,
    ) {
    }

    /**
     * البحث عن أكثر قاعدة متوافقة وتعيين الفني والمزود تلقائياً، ثم إرسال إشعار Firebase للفني.
     */
    public function assignIfMatched(EmergencyRequest $emergency): ?EmergencyProviderAssignment
    {
        if (
            !Schema::hasTable('emergency_assignment_rules')
            || !Schema::hasTable('emergency_assignment_rule_cities')
        ) {
            return null;
        }

        if ($emergency->handled_by !== null || EmergencyProviderAssignment::query()->where('emergency_request_id', $emergency->id)->exists()) {
            return null;
        }

        $emergency->loadMissing(['home.city.translations', 'home.city.region', 'emergencyType.translations']);

        $cityId = $emergency->home?->city_id;
        $regionId = $emergency->home?->city?->region_id;

        if (!$regionId) {
            return null;
        }

        $assignedStatus = EmergencyRequestStatus::query()
            ->where('code', EmergencyStatusCode::Assigned->value)
            ->first();

        if (!$assignedStatus) {
            return null;
        }

        $candidateRules = EmergencyAssignmentRule::query()
            ->active()
            ->where('region_id', $regionId)
            ->where(function ($query) use ($emergency) {
                $query->where('emergency_type_id', $emergency->emergency_type_id)
                    ->orWhereNull('emergency_type_id');
            })
            ->whereHas('providerProfile', fn ($q) => $q->where('is_approved', true))
            ->whereHas('technician', fn ($q) => $q->where('is_technician', true)->whereNull('deleted_at'))
            ->with(['cities:id', 'technician', 'providerProfile'])
            ->get();

        if ($candidateRules->isEmpty()) {
            return null;
        }

        $contractsByProvider = [];
        $activeWorkloadByTech = [];
        $scored = [];

        foreach ($candidateRules as $rule) {
            $technician = $rule->technician;
            if (!$technician || (int) $technician->provider_profile_id !== (int) $rule->provider_profile_id) {
                continue;
            }

            if ($cityId && $rule->cities->isNotEmpty() && !$rule->cities->contains('id', $cityId)) {
                continue;
            }

            $providerId = (int) $rule->provider_profile_id;
            if (!array_key_exists($providerId, $contractsByProvider)) {
                $contractsByProvider[$providerId] = ProviderContract::query()
                    ->where('provider_profile_id', $providerId)
                    ->whereHas('status', fn ($q) => $q->where('code', ContractStatusCode::Active->value))
                    ->whereDate('starts_on', '<=', today())
                    ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
                    ->latest('starts_on')
                    ->first();
            }

            $contract = $contractsByProvider[$providerId];
            if (!$contract) {
                continue;
            }

            $availability = $this->authService->technicianAvailability($technician);
            $techId = (int) $technician->id;

            if (!array_key_exists($techId, $activeWorkloadByTech)) {
                $activeWorkloadByTech[$techId] = EmergencyRequest::query()
                    ->where('handled_by', $techId)
                    ->whereHas('status', fn ($q) => $q->whereIn('code', [
                        EmergencyStatusCode::Assigned->value,
                        EmergencyStatusCode::DelegateAccepted->value,
                        EmergencyStatusCode::OnTheWay->value,
                    ]))
                    ->count();
            }

            $cityExact = ($cityId && $rule->cities->contains('id', $cityId)) ? 1 : 0;
            $typeExact = ((int) $rule->emergency_type_id === (int) $emergency->emergency_type_id) ? 1 : 0;
            $isAvailable = !empty($availability['is_available']) ? 1 : 0;
            $isNotBusy = empty($availability['is_busy']) ? 1 : 0;

            $compatibilityScore = ($cityExact * 1000)
                + ($typeExact * 500)
                + ($isAvailable * 200)
                + ($isNotBusy * 100);

            $scored[] = [
                'rule' => $rule,
                'contract' => $contract,
                'score' => $compatibilityScore,
                'priority' => (int) $rule->priority,
                'workload' => $activeWorkloadByTech[$techId],
                'city_count' => $rule->cities->count() ?: PHP_INT_MAX,
            ];
        }

        if ($scored === []) {
            return null;
        }

        usort($scored, function (array $a, array $b): int {
            return [$b['score'], $b['priority'], $a['workload'], $a['city_count'], $a['rule']->id]
                <=> [$a['score'], $a['priority'], $b['workload'], $b['city_count'], $b['rule']->id];
        });

        /** @var EmergencyAssignmentRule $bestRule */
        $bestRule = $scored[0]['rule'];
        /** @var ProviderContract $bestContract */
        $bestContract = $scored[0]['contract'];

        $assignment = EmergencyProviderAssignment::query()->updateOrCreate(
            ['emergency_request_id' => $emergency->id],
            [
                'provider_profile_id' => $bestRule->provider_profile_id,
                'provider_contract_id' => $bestContract->id,
                'assigned_at' => now(),
                'provider_note' => "Auto-assigned by rule #{$bestRule->id}",
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        $emergency->update([
            'status_id' => $assignedStatus->id,
            'handled_by' => $bestRule->technician_id,
            'dispatched_at' => $emergency->dispatched_at ?? now(),
            'updated_at' => now(),
        ]);

        EmergencyRequestUpdate::query()->create([
            'emergency_request_id' => $emergency->id,
            'status_id' => $assignedStatus->id,
            'updated_by' => null,
            'note' => __('Auto-assigned to technician :technician (:provider) via rule #:rule.', [
                'technician' => $bestRule->technician?->name ?? ('#' . $bestRule->technician_id),
                'provider' => $bestRule->providerProfile?->company_name ?? ('#' . $bestRule->provider_profile_id),
                'rule' => $bestRule->id,
            ]),
            'created_at' => now(),
        ]);

        $emergencyId = (int) $emergency->id;
        $technicianId = (int) $bestRule->technician_id;

        DB::afterCommit(function () use ($emergencyId, $technicianId): void {
            $freshEmergency = EmergencyRequest::query()
                ->with(['home.city.translations', 'emergencyType.translations'])
                ->find($emergencyId);

            if ($freshEmergency) {
                $this->notifyTechnician($freshEmergency, $technicianId);
            }
        });

        return $assignment;
    }

    /**
     * إرسال إشعار Firebase (FCM) للفني عند إسناد بلاغ طوارئ إليه.
     */
    public function notifyTechnician(EmergencyRequest $emergency, int $technicianId): void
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

        $this->fcm->sendToUser($technicianId, $title, $body, [
            'type' => 'emergency_assigned',
            'emergency_id' => $emergency->id,
            'reference' => $reference,
            'emergency_type_id' => $emergency->emergency_type_id,
            'emergency_type_name' => $typeName,
            'city_id' => $emergency->home?->city_id,
            'city_name' => $cityName,
            'status' => EmergencyStatusCode::Assigned->value,
        ]);
    }
}
