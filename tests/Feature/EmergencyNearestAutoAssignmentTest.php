<?php

namespace Tests\Feature;

use App\Modules\Catalog\Models\Service;
use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyAssignmentRule;
use App\Modules\Emergencies\Models\EmergencyProviderAssignment;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Emergencies\Models\EmergencyRequestStatus;
use App\Modules\Emergencies\Models\EmergencyType;
use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Properties\Models\City;
use App\Modules\Properties\Models\Home;
use App\Modules\Properties\Models\Region;
use App\Modules\Properties\Models\ResidentHome;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderContractStatus;
use App\Modules\Providers\Models\ProviderProfile;
use App\Modules\Providers\Services\ProviderPortalService;
use App\Modules\Providers\Services\ProviderRegistrationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EmergencyNearestAutoAssignmentTest extends TestCase
{
    use DatabaseTransactions;

    private Service $service;
    private User $resident;
    private ResidentHome $membership;
    private EmergencyType $emergencyType;
    private Region $regionA;
    private Region $regionB;
    private City $cityA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $this->service = Service::query()->where('is_active', true)->firstOrFail();

        $this->regionA = Region::query()->firstOrCreate(
            ['code' => 'nearest-reg-a'],
            ['country_code' => 'SA', 'is_active' => true]
        );
        $this->regionB = Region::query()->firstOrCreate(
            ['code' => 'nearest-reg-b'],
            ['country_code' => 'SA', 'is_active' => true]
        );
        $this->cityA = City::query()->firstOrCreate(
            ['code' => 'nearest-city-a'],
            ['region_id' => $this->regionA->id, 'country_code' => 'SA', 'is_active' => true]
        );

        $residentRole = Role::query()->where('code', RoleCode::Resident->value)->firstOrFail();
        $this->resident = User::query()->create([
            'role_id' => $residentRole->id,
            'name' => 'Nearest Test Resident',
            'phone' => '050' . random_int(1000000, 9999999),
            'locale' => 'ar',
            'password' => 'ResidentSecret123!',
        ]);

        // Riyadh center: (24.7136, 46.6753)
        $home = Home::query()->create([
            'city_id' => $this->cityA->id,
            'name' => 'Nearest Home',
            'address' => 'Al Olaya, Riyadh',
            'property_code' => 'NEAR-' . uniqid(),
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ]);

        $this->membership = ResidentHome::query()->create([
            'user_id' => $this->resident->id,
            'home_id' => $home->id,
            'unit_label' => '101',
            'is_primary' => true,
        ]);

        $this->emergencyType = EmergencyType::query()->where('is_active', true)->firstOrFail();
    }

    /**
     * @return array{0: ProviderProfile, 1: \App\Modules\Providers\Models\ProviderContract}
     */
    private function createApprovedProviderWithActiveContract(string $companyName): array
    {
        $profile = app(ProviderRegistrationService::class)->register([
            'company_name' => $companyName,
            'trade_name' => $companyName,
            'provider_type' => 'شركة صيانة',
            'years_of_experience' => 5,
            'service_ids' => [$this->service->id],
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => 'StrongPass123!',
        ]);
        $profile->update(['is_approved' => true, 'contract_accepted_at' => now()]);

        $activeContractStatusId = ProviderContractStatus::query()
            ->where('code', ContractStatusCode::Active->value)
            ->value('id');

        $contract = $profile->contracts()->create([
            'status_id' => $activeContractStatusId,
            'reference' => 'PC-NEAR-' . uniqid(),
            'service_commission_percent' => 15.0,
            'emergency_commission_percent' => 15.0,
            'starts_on' => today()->subDay(),
            'ends_on' => today()->addMonth(),
            'terms' => 'Active contract',
        ]);

        return [$profile, $contract];
    }

    private function createTechnician(ProviderProfile $profile, string $name): User
    {
        $portal = app(ProviderPortalService::class);
        $techId = $portal->saveTechnician($profile, $profile->user, [
            'name' => $name,
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => 'TechPass123!',
            'service_ids' => [$this->service->id],
        ]);

        return User::query()->findOrFail($techId);
    }

    public function test_assigns_nearest_available_technician_and_cascades_on_decline(): void
    {
        [$provider1] = $this->createApprovedProviderWithActiveContract('شركة القرب الأولى');
        [$provider2] = $this->createApprovedProviderWithActiveContract('شركة القرب الثانية');

        // Tech 1 (nearest ~1 km) - NO assignment rule
        $techNearest = $this->createTechnician($provider1, 'فني الأقرب');
        // Tech 2 (2nd nearest ~6 km)
        $techSecond = $this->createTechnician($provider2, 'فني الثاني');
        // Tech 3 (3rd nearest ~18 km) - HAS an assignment rule for regionA (rule is secondary!)
        $techThird = $this->createTechnician($provider2, 'فني الثالث');
        // Tech 4 (closest ~0.2 km) - OFFLINE (should be skipped)
        $techOffline = $this->createTechnician($provider1, 'فني غير متاح');

        // Rule points to Tech 3, but nearest distance must take precedence
        if (Schema::hasTable('emergency_assignment_rules') && Schema::hasTable('emergency_assignment_rule_cities')) {
            $rule = EmergencyAssignmentRule::query()->create([
                'provider_profile_id' => $provider2->id,
                'emergency_type_id' => $this->emergencyType->id,
                'technician_id' => $techThird->id,
                'region_id' => $this->regionA->id,
                'priority' => 10,
                'is_active' => true,
            ]);
            $rule->cities()->sync([$this->cityA->id]);
        }

        // Technicians report their GPS via existing list endpoints (no dedicated location endpoint)
        Sanctum::actingAs($techNearest);
        $this->getJson('/api/v1/technician/emergencies?lat=24.7200&long=46.6800')->assertOk();

        Sanctum::actingAs($techSecond);
        $this->getJson('/api/v1/technician/orders?latitude=24.7600&longitude=46.7100')->assertOk();

        Sanctum::actingAs($techThird);
        $this->getJson('/api/v1/technician/emergencies?lat=24.8500&lng=46.7800')->assertOk();

        Sanctum::actingAs($techOffline);
        $this->getJson('/api/v1/technician/emergencies?lat=24.7140&long=46.6755')->assertOk();
        $this->postJson('/api/v1/technician/availability', ['available' => false])->assertOk();

        // Resident creates a new emergency request
        Sanctum::actingAs($this->resident);
        $createResponse = $this->postJson('/api/v1/resident/emergency-requests', [
            'resident_home_id' => $this->membership->id,
            'emergency_type_id' => $this->emergencyType->id,
            'contact_phone' => '0551234567',
            'location_details' => 'شارع العليا - الدور الثاني',
            'description' => 'انقطاع كهرباء مفاجئ يتطلب تدخلاً فورياً',
            'confirm_emergency' => true,
        ]);

        $createResponse->assertCreated();
        $emergencyId = (int) $createResponse->json('data.id');
        $assignedStatusId = (int) EmergencyRequestStatus::query()->where('code', EmergencyStatusCode::Assigned->value)->value('id');
        $rejectedStatusId = (int) EmergencyRequestStatus::query()->where('code', EmergencyStatusCode::DelegateRejected->value)->value('id');

        // 1. Assigned to nearest available technician (Tech 1), skipping offline Tech 4
        $emergency = EmergencyRequest::query()->findOrFail($emergencyId);
        $this->assertSame($assignedStatusId, $emergency->status_id);
        $this->assertSame($techNearest->id, $emergency->handled_by);
        $this->assertSame(
            $provider1->id,
            EmergencyProviderAssignment::query()->where('emergency_request_id', $emergencyId)->value('provider_profile_id')
        );

        // 2. Tech 1 declines -> automatically reassigned to 2nd nearest (Tech 2, Provider 2)
        Sanctum::actingAs($techNearest);
        $decline1 = $this->postJson("/api/v1/technician/emergencies/{$emergencyId}/decline", [
            'reason' => 'مشغول في موقع آخر',
        ]);
        $decline1->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.is_assigned', false)
            ->assertJsonPath('data.reassigned', true)
            ->assertJsonPath('data.reassigned_to_technician_id', $techSecond->id);

        $emergency->refresh();
        $this->assertSame($assignedStatusId, $emergency->status_id);
        $this->assertSame($techSecond->id, $emergency->handled_by);
        $this->assertSame(
            $provider2->id,
            EmergencyProviderAssignment::query()->where('emergency_request_id', $emergencyId)->value('provider_profile_id')
        );

        // 3. Tech 2 declines -> automatically reassigned to 3rd nearest (Tech 3), skipping Tech 1 & Tech 2
        Sanctum::actingAs($techSecond);
        $decline2 = $this->postJson("/api/v1/technician/emergencies/{$emergencyId}/decline", [
            'reason' => 'السيارة متعطلة',
        ]);
        $decline2->assertOk()
            ->assertJsonPath('data.reassigned', true)
            ->assertJsonPath('data.reassigned_to_technician_id', $techThird->id);

        $emergency->refresh();
        $this->assertSame($assignedStatusId, $emergency->status_id);
        $this->assertSame($techThird->id, $emergency->handled_by);

        // 4. Tech 3 declines (all online candidates exhausted) -> status becomes delegate_rejected with no assignment
        Sanctum::actingAs($techThird);
        $decline3 = $this->postJson("/api/v1/technician/emergencies/{$emergencyId}/decline", [
            'reason' => 'خارج التغطية حالياً',
        ]);
        $decline3->assertOk()
            ->assertJsonPath('data.is_assigned', false)
            ->assertJsonPath('data.reassigned', false)
            ->assertJsonPath('data.reassigned_to_technician_id', null);

        $emergency->refresh();
        $this->assertSame($rejectedStatusId, $emergency->status_id);
        $this->assertNull($emergency->handled_by);
        $this->assertDatabaseMissing('emergency_provider_assignments', ['emergency_request_id' => $emergencyId]);

        Cache::forget("technician_last_location_{$techNearest->id}");
        Cache::forget("technician_last_location_{$techSecond->id}");
        Cache::forget("technician_last_location_{$techThird->id}");
        Cache::forget("technician_last_location_{$techOffline->id}");
        Cache::forget("technician_manual_availability_{$techOffline->id}");
        Cache::forget("emergency_declined_techs_{$emergencyId}");
    }

    public function test_uses_assignment_rule_as_secondary_tie_breaker_when_coordinates_missing(): void
    {
        if (!Schema::hasTable('emergency_assignment_rules') || !Schema::hasTable('emergency_assignment_rule_cities')) {
            $this->markTestSkipped('emergency_assignment_rules tables are not migrated on the testing database.');
        }

        [$provider1] = $this->createApprovedProviderWithActiveContract('شركة بدون إحداثيات 1');
        [$provider2] = $this->createApprovedProviderWithActiveContract('شركة بدون إحداثيات 2');

        $techWithoutRule = $this->createTechnician($provider1, 'فني بدون قاعدة');
        $techWithRule = $this->createTechnician($provider2, 'فني بقاعدة ثانوية');

        $rule = EmergencyAssignmentRule::query()->create([
            'provider_profile_id' => $provider2->id,
            'emergency_type_id' => $this->emergencyType->id,
            'technician_id' => $techWithRule->id,
            'region_id' => $this->regionA->id,
            'priority' => 5,
            'is_active' => true,
        ]);
        $rule->cities()->sync([$this->cityA->id]);

        // Clear home coordinates so distance cannot be calculated
        $this->membership->home->update(['latitude' => null, 'longitude' => null]);

        Sanctum::actingAs($this->resident);
        $createResponse = $this->postJson('/api/v1/resident/emergency-requests', [
            'resident_home_id' => $this->membership->id,
            'emergency_type_id' => $this->emergencyType->id,
            'contact_phone' => '0557654321',
            'location_details' => 'بلا إحداثيات GPS',
            'description' => 'طلب طوارئ لاختبار المرجع الثانوي لقواعد التعيين',
            'confirm_emergency' => true,
        ]);

        $createResponse->assertCreated();
        $emergencyId = (int) $createResponse->json('data.id');

        $emergency = EmergencyRequest::query()->findOrFail($emergencyId);
        $this->assertSame($techWithRule->id, $emergency->handled_by);
        $this->assertNotSame($techWithoutRule->id, $emergency->handled_by);
    }
}
