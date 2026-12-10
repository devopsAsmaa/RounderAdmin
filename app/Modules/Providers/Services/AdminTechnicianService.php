<?php

namespace App\Modules\Providers\Services;

use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Catalog\Models\Service;
use App\Modules\Catalog\Models\SubService;
use App\Modules\Emergencies\Models\EmergencyAssignmentRule;
use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ProviderAccountService;
use App\Modules\Identity\Services\TechnicianAvailabilityResolver;
use App\Modules\Providers\Enums\Operation;
use App\Modules\Providers\Events\ProvidersChanged;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** قواعد عمل إدارة الفنيين في لوحة الإدارة. */
class AdminTechnicianService
{
    public function __construct(private readonly ProviderAccountService $accounts)
    {
    }

    /**
     * قائمة الفنيين مع الفلترة حسب المزود والبحث.
     *
     * @param array<string, mixed> $input
     * @param User|Admin|null $actor
     * @return array<string, mixed>
     */
    public function index(array $input, User|Admin|null $actor = null): array
    {
        $query = $this->baseTechnicianQuery()
            ->with([
                'providerProfile:id,company_name,is_approved',
                'technicianServices.translations',
                'technicianSubServices.translations',
            ])
            ->withCount([
                'technicianBookings as assigned_bookings_count',
                'handledByEmergencyRequests as handled_emergencies_count',
            ]);

        if (!empty($input['provider_profile_id'])) {
            $query->where('provider_profile_id', (int) $input['provider_profile_id']);
        }

        if (!empty($input['q'])) {
            $term = trim((string) $input['q']);
            $query->where(function (Builder $w) use ($term) {
                $w->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhereHas('providerProfile', fn (Builder $p) => $p->where('company_name', 'like', "%{$term}%"));
            });
        }

        $technicians = $query->latest('id')
            ->paginate((int) ($input['per_page'] ?? 20))
            ->withQueryString();

        $providers = ProviderProfile::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'is_approved']);

        return compact('technicians', 'providers');
    }

    /**
     * بيانات خريطة التتبع المباشر للمندوبين من قاعدة البيانات.
     *
     * @return array<string, mixed>
     */
    public function mapData(): array
    {
        $pusher = [
            'key' => (string) config('broadcasting.connections.pusher.key', ''),
            'cluster' => (string) config('broadcasting.connections.pusher.options.cluster', ''),
            'authEndpoint' => url('/broadcasting/auth'),
            'channel' => 'private-admin.technicians-tracking',
            'dataEndpoint' => route('admin.technicians.map.data'),
            'resolveEndpointTemplate' => route('admin.technicians.overstays.resolve', ['stayId' => '__STAY_ID__']),
        ];

        return [
            'technicians' => $this->mapTechnicians(),
            'pusher' => $pusher,
        ];
    }

    /**
     * مواقع المندوبين الحالية مع حالة التوفر الفعلية وتنبيهات تجاوز البقاء (استعلامات ثابتة العدد).
     *
     * @return array<int, array<string, mixed>>
     */
    public function mapTechnicians(): array
    {
        $technicians = $this->baseTechnicianQuery()
            ->with('providerProfile:id,company_name')
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'provider_profile_id', 'latitude', 'longitude', 'location_updated_at']);

        $ids = $technicians->modelKeys();
        $availability = app(TechnicianAvailabilityResolver::class)->resolveMany($ids);
        $overstayService = app(\App\Modules\Notifications\Services\TechnicianOverstayService::class);
        $overstays = $overstayService->activeOverstaysForTechnicians($ids);
        $emptyOverstay = $overstayService->formatOverstay(null);

        return $technicians
            ->map(static fn (User $tech): array => [
                'id' => $tech->id,
                'name' => $tech->name,
                'phone' => $tech->phone,
                'provider_name' => $tech->providerProfile?->company_name,
                'is_available' => $availability[$tech->id]['is_available'] ?? true,
                'availability_status' => $availability[$tech->id]['availability_status'] ?? 'online',
                'latitude' => $tech->latitude !== null ? (float) $tech->latitude : null,
                'longitude' => $tech->longitude !== null ? (float) $tech->longitude : null,
                'location_updated_at' => $tech->location_updated_at?->toIso8601String(),
                'overstay' => $overstays[$tech->id] ?? $emptyOverstay,
            ])
            ->values()
            ->all();
    }

    /**
     * بيانات نموذج إضافة أو تعديل فني.
     *
     * @return array<string, mixed>
     */
    public function form(?int $technicianId = null, ?int $selectedProviderId = null): array
    {
        $technician = null;
        if ($technicianId !== null) {
            $technician = $this->baseTechnicianQuery()
                ->with(['providerProfile:id,company_name,is_approved', 'technicianServices:id', 'technicianSubServices:id'])
                ->withCount([
                    'technicianBookings as assigned_bookings_count',
                    'handledByEmergencyRequests as handled_emergencies_count',
                ])
                ->whereKey($technicianId)
                ->firstOrFail();
        }

        $providers = ProviderProfile::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'is_approved']);

        $activeProviderId = $selectedProviderId ?: $technician?->provider_profile_id;
        $services = $activeProviderId ? $this->activeServicesForProvider((int) $activeProviderId) : new Collection();

        $providerLocked = $technician !== null && $this->hasLinkedRecords($technician);

        return compact('technician', 'providers', 'services', 'activeProviderId', 'providerLocked');
    }

    /**
     * إرجاع الخدمات النشطة التي يقدمها مزود خدمة مع خدماتها الفرعية لاستدعاء AJAX.
     *
     * @return array<int, array<string, mixed>>
     */
    public function providerServicesPayload(int $providerId): array
    {
        $locale = app()->getLocale();

        return $this->activeServicesForProvider($providerId)
            ->map(function (Service $service) use ($locale) {
                $serviceName = $service->translations->firstWhere('locale', $locale)?->name
                    ?? $service->translations->firstWhere('locale', 'ar')?->name
                    ?? $service->code;

                return [
                    'id' => $service->id,
                    'name' => $serviceName,
                    'sub_services' => $service->subServices->map(function (SubService $subService) use ($locale) {
                        $subName = $subService->translations->firstWhere('locale', $locale)?->name
                            ?? $subService->translations->firstWhere('locale', 'ar')?->name
                            ?? $subService->code;

                        return [
                            'id' => $subService->id,
                            'name' => $subName,
                        ];
                    })->values()->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * إنشاء فني جديد وربطه بمزود الخدمة والخدمات المختارة.
     *
     * @param array<string, mixed> $input
     * @param User|Admin|null $actor
     * @return int
     * @throws \Throwable
     */
    public function store(array $input, User|Admin|null $actor = null): int
    {
        return DB::transaction(function () use ($input, $actor) {
            $provider = ProviderProfile::query()->lockForUpdate()->findOrFail((int) $input['provider_profile_id']);
            [$serviceIds, $subServiceIds] = $this->validateServiceSelection($provider, $input);

            $technician = $this->accounts->create([
                'name' => $input['name'],
                'email' => null,
                'phone' => $input['phone'],
                'locale' => $input['locale'] ?? 'ar',
                'password' => $input['password'],
                'provider_profile_id' => $provider->id,
                'permissions' => [],
                'is_technician' => true,
            ], $actor?->id);

            $technician->technicianServices()->sync($serviceIds);
            $technician->technicianSubServices()->sync($subServiceIds);

            DB::afterCommit(fn () => event(new ProvidersChanged(Operation::AdminTechnicianStore, $actor?->id)));

            return (int) $technician->id;
        });
    }

    /**
     * تحديث بيانات الفني ومزود الخدمة وخدماته.
     *
     * @param int $technicianId
     * @param array<string, mixed> $input
     * @param User|Admin|null $actor
     * @return int
     * @throws \Throwable
     */
    public function update(int $technicianId, array $input, User|Admin|null $actor = null): int
    {
        return DB::transaction(function () use ($technicianId, $input, $actor) {
            $technician = $this->baseTechnicianQuery()
                ->whereKey($technicianId)
                ->lockForUpdate()
                ->firstOrFail();

            $provider = ProviderProfile::query()->lockForUpdate()->findOrFail((int) $input['provider_profile_id']);

            if ((int) $technician->provider_profile_id !== (int) $provider->id && $this->hasLinkedRecords($technician)) {
                throw ValidationException::withMessages([
                    'provider_profile_id' => __('Cannot change the provider for a technician linked to orders, emergencies, or assignment rules.'),
                ]);
            }

            [$serviceIds, $subServiceIds] = $this->validateServiceSelection($provider, $input);

            $activeBookings = $technician->technicianBookings()
                ->whereHas('status', fn (Builder $query) => $query->whereIn('code', [
                    BookingStatusCode::Pending->value,
                    BookingStatusCode::Confirmed->value,
                    BookingStatusCode::InProgress->value,
                ]))
                ->get(['service_id', 'sub_service_id']);

            foreach ($activeBookings as $booking) {
                if (!in_array((int) $booking->service_id, $serviceIds, true)) {
                    throw ValidationException::withMessages([
                        'service_ids' => __('Keep services required by the technician’s active orders selected.'),
                    ]);
                }
                if ($booking->sub_service_id !== null && !in_array((int) $booking->sub_service_id, $subServiceIds, true)) {
                    throw ValidationException::withMessages([
                        'sub_service_ids' => __('Keep sub-services required by the technician’s active orders selected.'),
                    ]);
                }
            }

            $technician->update([
                'provider_profile_id' => $provider->id,
                'name' => $input['name'],
                'phone' => $input['phone'],
                'locale' => $input['locale'] ?? $technician->locale ?? 'ar',
                ...(!empty($input['password']) ? ['password' => $input['password']] : []),
            ]);

            $technician->technicianServices()->sync($serviceIds);
            $technician->technicianSubServices()->sync($subServiceIds);

            DB::afterCommit(fn () => event(new ProvidersChanged(Operation::AdminTechnicianUpdate, $actor?->id)));

            return (int) $technician->id;
        });
    }

    /**
     * حذف فني غير مرتبط بطلبات خدمة أو بلاغات طوارئ.
     *
     * @throws \Throwable
     */
    public function destroy(int $technicianId, User|Admin|null $actor = null): void
    {
        DB::transaction(function () use ($technicianId, $actor) {
            $technician = $this->baseTechnicianQuery()
                ->whereKey($technicianId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($technician->technicianBookings()->exists() || $technician->handledByEmergencyRequests()->exists()) {
                throw ValidationException::withMessages([
                    'delete' => __('A technician assigned to service orders cannot be deleted.'),
                ]);
            }

            $technician->delete();

            DB::afterCommit(fn () => event(new ProvidersChanged(Operation::AdminTechnicianDelete, $actor?->id)));
        });
    }

    private function hasLinkedRecords(User $technician): bool
    {
        if ($technician->technicianBookings()->exists() || $technician->handledByEmergencyRequests()->exists()) {
            return true;
        }

        return Schema::hasTable('emergency_assignment_rules')
            && EmergencyAssignmentRule::query()->where('technician_id', $technician->id)->exists();
    }

    private function baseTechnicianQuery(): Builder
    {
        return User::query()
            ->where('is_technician', true)
            ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value));
    }

    /**
     * @return Collection<int, Service>
     */
    private function activeServicesForProvider(int $providerId): Collection
    {
        $provider = ProviderProfile::query()->findOrFail($providerId);

        return $provider->services()
            ->where('services.is_active', true)
            ->with([
                'translations',
                'subServices' => fn ($query) => $query
                    ->where('is_active', true)
                    ->with('translations')
                    ->orderBy('sort_order')
                    ->orderBy('id'),
            ])
            ->orderBy('services.code')
            ->get();
    }

    /**
     * التحقق من أن جميع الخدمات المختارة تابعة لمزود الخدمة وأن الخدمات الفرعية تابعة لها.
     *
     * @param array<string, mixed> $input
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private function validateServiceSelection(ProviderProfile $provider, array $input): array
    {
        $serviceIds = collect($input['service_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $subServiceIds = collect($input['sub_service_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();

        $validServiceCount = $provider->services()
            ->where('services.is_active', true)
            ->whereIn('services.id', $serviceIds)
            ->count();

        if ($validServiceCount !== $serviceIds->count()) {
            throw ValidationException::withMessages([
                'service_ids' => __('Choose only active services offered by the selected provider.'),
            ]);
        }

        if ($subServiceIds->isNotEmpty()) {
            $validSubServiceCount = SubService::query()
                ->whereIn('id', $subServiceIds)
                ->whereIn('service_id', $serviceIds)
                ->where('is_active', true)
                ->count();

            if ($validSubServiceCount !== $subServiceIds->count()) {
                throw ValidationException::withMessages([
                    'sub_service_ids' => __('Choose active sub-services that belong to the selected services.'),
                ]);
            }
        }

        return [$serviceIds->all(), $subServiceIds->all()];
    }
}
