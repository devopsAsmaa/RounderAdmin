<?php

namespace App\Modules\Emergencies\Services;

use App\Modules\Emergencies\Enums\Operation;
use App\Modules\Emergencies\Events\EmergenciesChanged;
use App\Modules\Emergencies\Events\RecordDeleted;
use App\Modules\Emergencies\Models\EmergencyAssignmentRule;
use App\Modules\Emergencies\Models\EmergencyType;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ApiAuthService;
use App\Modules\Properties\Models\City;
use App\Modules\Properties\Models\Region;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** قواعد عمل إدارة قواعد التعيين التلقائي لفنيي الطوارئ في لوحة الإدارة. */
class AdminEmergencyAssignmentRuleService
{
    /**
     * قائمة قواعد التعيين مع الفلاتر والبحث.
     *
     * @param array<string, mixed> $input
     * @param mixed $actor
     * @return array<string, mixed>
     */
    public function index(array $input, mixed $actor = null): array
    {
        $locale = app()->getLocale();

        $query = EmergencyAssignmentRule::query()
            ->with([
                'providerProfile',
                'emergencyType.translations',
                'technician',
                'region.translations',
                'cities.translations',
            ])
            ->withCount('cities');

        if (!empty($input['provider_profile_id'])) {
            $query->where('provider_profile_id', (int) $input['provider_profile_id']);
        }

        if (!empty($input['emergency_type_id'])) {
            if ($input['emergency_type_id'] === 'any') {
                $query->whereNull('emergency_type_id');
            } elseif (is_numeric($input['emergency_type_id'])) {
                $query->where('emergency_type_id', (int) $input['emergency_type_id']);
            }
        }

        if (!empty($input['technician_id'])) {
            $query->where('technician_id', (int) $input['technician_id']);
        }

        if (!empty($input['region_id'])) {
            $query->where('region_id', (int) $input['region_id']);
        }

        if (($input['status'] ?? null) === 'active') {
            $query->where('is_active', true);
        } elseif (($input['status'] ?? null) === 'inactive') {
            $query->where('is_active', false);
        }

        if (!empty($input['search'])) {
            $term = trim((string) $input['search']);
            $query->where(function ($q) use ($term) {
                $q->whereHas('providerProfile', fn ($p) => $p->where('company_name', 'like', "%{$term}%"))
                    ->orWhereHas('technician', fn ($t) => $t->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))
                    ->orWhereHas('emergencyType.translations', fn ($et) => $et->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('region.translations', fn ($r) => $r->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('cities.translations', fn ($c) => $c->where('name', 'like', "%{$term}%"));
            });
        }

        $rules = $query
            ->orderByDesc('priority')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        $providers = ProviderProfile::query()
            ->where('is_approved', true)
            ->orderBy('company_name')
            ->get(['id', 'company_name']);

        $emergencyTypes = EmergencyType::query()
            ->with('translations')
            ->orderBy('id')
            ->get();

        $regions = Region::query()
            ->with('translations')
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        return [
            'rules' => $rules,
            'providers' => $providers,
            'emergencyTypes' => $emergencyTypes,
            'regions' => $regions,
            'locale' => $locale,
            'filters' => $input,
        ];
    }

    /**
     * بيانات نموذج الإنشاء أو التعديل.
     *
     * @param int|null $ruleId
     * @return array<string, mixed>
     */
    public function form(?int $ruleId = null): array
    {
        $locale = app()->getLocale();

        $rule = $ruleId !== null
            ? EmergencyAssignmentRule::query()
                ->with(['providerProfile', 'emergencyType.translations', 'technician', 'region.translations', 'cities'])
                ->findOrFail($ruleId)
            : null;

        $providers = ProviderProfile::query()
            ->where('is_approved', true)
            ->whereHas('contracts', function ($q) {
                $q->whereHas('status', fn ($s) => $s->where('code', ContractStatusCode::Active->value))
                    ->whereDate('starts_on', '<=', today())
                    ->where(fn ($end) => $end->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()));
            })
            ->when($rule?->provider_profile_id, fn ($q, $id) => $q->orWhere('id', $id))
            ->orderBy('company_name')
            ->get(['id', 'company_name']);

        $emergencyTypes = EmergencyType::query()
            ->with('translations')
            ->where(function ($q) use ($rule) {
                $q->where('is_active', true);
                if ($rule?->emergency_type_id) {
                    $q->orWhere('id', $rule->emergency_type_id);
                }
            })
            ->orderBy('id')
            ->get();

        $regions = Region::query()
            ->with('translations')
            ->where(function ($q) use ($rule) {
                $q->where('is_active', true);
                if ($rule?->region_id) {
                    $q->orWhere('id', $rule->region_id);
                }
            })
            ->orderBy('id')
            ->get();

        $selectedCityIds = $rule
            ? $rule->cities->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [];

        return compact('rule', 'providers', 'emergencyTypes', 'regions', 'selectedCityIds', 'locale');
    }

    /**
     * حفظ قاعدة تعيين جديدة.
     *
     * @param array<string, mixed> $data
     * @param mixed $actor
     * @return EmergencyAssignmentRule
     * @throws \Throwable
     */
    public function store(array $data, mixed $actor = null): EmergencyAssignmentRule
    {
        return DB::transaction(function () use ($data, $actor) {
            $cityIds = array_values(array_unique(array_map('intval', $data['city_ids'] ?? [])));

            $rule = EmergencyAssignmentRule::query()->create([
                'provider_profile_id' => (int) $data['provider_profile_id'],
                'emergency_type_id' => !empty($data['emergency_type_id']) ? (int) $data['emergency_type_id'] : null,
                'technician_id' => (int) $data['technician_id'],
                'region_id' => (int) $data['region_id'],
                'priority' => (int) ($data['priority'] ?? 0),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            $rule->cities()->sync($cityIds);

            DB::afterCommit(fn () => event(new EmergenciesChanged(Operation::AdminEmergencyAssignmentRuleStore, $actor?->id)));

            return $rule;
        });
    }

    /**
     * تحديث قاعدة تعيين موجودة.
     *
     * @param array<string, mixed> $data
     * @param mixed $actor
     * @param int $ruleId
     * @return EmergencyAssignmentRule
     * @throws \Throwable
     */
    public function update(array $data, mixed $actor, int $ruleId): EmergencyAssignmentRule
    {
        return DB::transaction(function () use ($data, $actor, $ruleId) {
            $rule = EmergencyAssignmentRule::query()->lockForUpdate()->findOrFail($ruleId);
            $cityIds = array_values(array_unique(array_map('intval', $data['city_ids'] ?? [])));

            $rule->update([
                'provider_profile_id' => (int) $data['provider_profile_id'],
                'emergency_type_id' => !empty($data['emergency_type_id']) ? (int) $data['emergency_type_id'] : null,
                'technician_id' => (int) $data['technician_id'],
                'region_id' => (int) $data['region_id'],
                'priority' => (int) ($data['priority'] ?? 0),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $rule->is_active,
            ]);

            $rule->cities()->sync($cityIds);

            DB::afterCommit(fn () => event(new EmergenciesChanged(Operation::AdminEmergencyAssignmentRuleUpdate, $actor?->id)));

            return $rule;
        });
    }

    /**
     * تبديل حالة تفعيل القاعدة.
     */
    public function toggle(int $ruleId, mixed $actor = null): EmergencyAssignmentRule
    {
        return DB::transaction(function () use ($ruleId, $actor) {
            $rule = EmergencyAssignmentRule::query()->lockForUpdate()->findOrFail($ruleId);
            $rule->update(['is_active' => !$rule->is_active]);

            DB::afterCommit(fn () => event(new EmergenciesChanged(Operation::AdminEmergencyAssignmentRuleUpdate, $actor?->id)));

            return $rule;
        });
    }

    /**
     * حذف قاعدة التعيين.
     */
    public function destroy(int $ruleId, mixed $actor = null): void
    {
        DB::transaction(function () use ($ruleId, $actor) {
            $rule = EmergencyAssignmentRule::query()->lockForUpdate()->findOrFail($ruleId);
            $rule->cities()->detach();
            $rule->delete();

            DB::afterCommit(fn () => event(new RecordDeleted($rule::class, $ruleId, (int) ($actor?->id ?? 0))));
        });
    }

    /**
     * جلب فنيي مزود الخدمة المعتمدين لقائمة AJAX.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getProviderTechnicians(int $providerProfileId): Collection
    {
        $authService = app(ApiAuthService::class);

        return User::query()
            ->where('provider_profile_id', $providerProfileId)
            ->where('is_technician', true)
            ->orderBy('name')
            ->get()
            ->map(function (User $technician) use ($authService) {
                $availability = $authService->technicianAvailability($technician);

                return [
                    'id' => $technician->id,
                    'name' => $technician->name,
                    'phone' => $technician->phone,
                    'availability_status' => $availability['availability_status'],
                    'availability_label' => $availability['availability_label'],
                    'is_available' => $availability['is_available'],
                ];
            })
            ->values();
    }

    /**
     * جلب المدن النشطة التابعة لمنطقة معينة لقائمة AJAX.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getRegionCities(int $regionId): Collection
    {
        $locale = app()->getLocale();

        return City::query()
            ->where('region_id', $regionId)
            ->where('is_active', true)
            ->with('translations')
            ->orderBy('id')
            ->get()
            ->map(function (City $city) use ($locale) {
                $name = $city->translations->firstWhere('locale', $locale)?->name
                    ?? $city->translations->firstWhere('locale', 'ar')?->name
                    ?? $city->code;

                return [
                    'id' => $city->id,
                    'name' => $name,
                ];
            })
            ->values();
    }
}
