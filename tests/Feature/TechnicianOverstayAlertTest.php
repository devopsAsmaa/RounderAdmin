<?php

namespace Tests\Feature;

use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Events\TechnicianLocationUpdated;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Enums\AlertType;
use App\Modules\Notifications\Models\AdminAlert;
use App\Modules\Notifications\Models\ProviderNotification;
use App\Modules\Notifications\Models\TechnicianLocationStay;
use App\Modules\Notifications\Services\TechnicianOverstayService;
use App\Modules\Properties\Models\Home;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TechnicianOverstayAlertTest extends TestCase
{
    use DatabaseTransactions;

    private function createSuperAdmin(): Admin
    {
        return Admin::query()->create([
            'name' => 'Overstay Admin',
            'email' => 'overstay-admin-' . uniqid() . '@example.test',
            'password' => 'StrongPassword123!',
            'locale' => 'ar',
            'is_super_admin' => true,
            'is_active' => true,
        ]);
    }

    /** @return array{owner: User, profile: ProviderProfile, technician: User, otherMember: User} */
    private function createProviderWithTechnician(): array
    {
        $role = Role::query()->where('code', RoleCode::Provider->value)->firstOrFail();

        $owner = User::query()->create([
            'role_id' => $role->id,
            'name' => 'Company Owner ' . uniqid(),
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => Hash::make('StrongPassword123!'),
            'locale' => 'ar',
            'is_technician' => false,
        ]);

        $profile = ProviderProfile::query()->create([
            'user_id' => $owner->id,
            'company_name' => 'Test Co ' . uniqid(),
            'trade_name' => 'Test Co',
            'provider_type' => 'شركة صيانة',
            'years_of_experience' => 3,
            'is_approved' => true,
            'contract_accepted_at' => now(),
        ]);

        $owner->update(['provider_profile_id' => $profile->id]);

        $technician = User::query()->create([
            'role_id' => $role->id,
            'provider_profile_id' => $profile->id,
            'name' => 'Overstay Tech ' . uniqid(),
            'phone' => '059' . random_int(1000000, 9999999),
            'password' => Hash::make('StrongPassword123!'),
            'locale' => 'ar',
            'is_technician' => true,
        ]);

        $otherMember = User::query()->create([
            'role_id' => $role->id,
            'provider_profile_id' => $profile->id,
            'name' => 'Team Member ' . uniqid(),
            'phone' => '058' . random_int(1000000, 9999999),
            'password' => Hash::make('StrongPassword123!'),
            'locale' => 'ar',
            'is_technician' => false,
        ]);

        return compact('owner', 'profile', 'technician', 'otherMember');
    }

    public function test_overstay_triggers_after_30m_even_if_order_closed_and_stays_red_until_admin_resolves(): void
    {
        Event::fake([TechnicianLocationUpdated::class]);

        $setup = $this->createProviderWithTechnician();
        $tech = $setup['technician'];
        $owner = $setup['owner'];
        $otherMember = $setup['otherMember'];

        $home = new Home();
        $home->latitude = 24.71360000;
        $home->longitude = 46.67530000;

        $service = app(TechnicianOverstayService::class);

        // 1. Start monitoring strictly from order status transition
        $stay = $service->startMonitoring($tech, $home, 'booking', 9901);
        $this->assertNotNull($stay);
        $this->assertSame(TechnicianLocationStay::STATUS_MONITORING, $stay->status);

        // 2. Technician closes the order — monitoring must NOT stop
        $service->markOrderClosed('booking', 9901);
        $stay->refresh();
        $this->assertNotNull($stay->order_closed_at);
        $this->assertSame(TechnicianLocationStay::STATUS_MONITORING, $stay->status);

        // 3. Simulate 35 minutes elapsed at customer location and send location ping
        $stay->forceFill(['entered_at' => now()->subMinutes(35)])->save();
        Sanctum::actingAs($tech);

        $this->postJson('/api/v1/technician/location', [
            'latitude' => 24.71365000,
            'longitude' => 46.67532000,
        ])->assertStatus(200);

        $stay->refresh();
        $this->assertSame(TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE, $stay->status);
        $this->assertNotNull($stay->alerted_at);

        // Admin alert created (urgent)
        $this->assertTrue(
            AdminAlert::query()
                ->where('type', AlertType::TechnicianOverstay->value)
                ->where('subject_id', $stay->id)
                ->exists()
        );

        // Provider main user notification created (only for owner)
        $this->assertSame(1, ProviderNotification::query()->where('user_id', $owner->id)->count());
        $this->assertSame(0, ProviderNotification::query()->where('user_id', $otherMember->id)->count());

        // Broadcast payload includes active overstay
        Event::assertDispatched(TechnicianLocationUpdated::class, function (TechnicianLocationUpdated $e) use ($tech): bool {
            $payload = $e->broadcastWith();
            return $e->technician->id === $tech->id && ($payload['overstay']['active'] ?? false) === true;
        });

        // 4. Subsequent ping does NOT create duplicate alerts
        $this->postJson('/api/v1/technician/location', [
            'latitude' => 24.71364000,
            'longitude' => 46.67531000,
        ])->assertStatus(200);
        $this->assertSame(1, ProviderNotification::query()->where('user_id', $owner->id)->count());
        $this->assertSame(1, AdminAlert::query()->where('type', AlertType::TechnicianOverstay->value)->where('subject_id', $stay->id)->count());

        // 5. Technician leaves (> 150m away) -> left_at recorded, but red state PERSISTS
        $this->postJson('/api/v1/technician/location', [
            'latitude' => 24.72500000,
            'longitude' => 46.69000000,
        ])->assertStatus(200);
        $stay->refresh();
        $this->assertNotNull($stay->left_at);
        $this->assertSame(TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE, $stay->status);

        // 6. Provider main user can read notifications; non-owner team member cannot
        $this->actingAs($owner, 'provider')
            ->getJson(route('provider.notifications.index'))
            ->assertStatus(200)
            ->assertJsonPath('unread', 1);

        $this->actingAs($otherMember, 'provider')
            ->getJson(route('provider.notifications.index'))
            ->assertStatus(200)
            ->assertJsonPath('unread', 0);

        $this->actingAs($otherMember, 'provider')
            ->withSession(['_token' => 'test-csrf'])
            ->postJson(route('provider.notifications.read-all'), [], ['X-CSRF-TOKEN' => 'test-csrf'])
            ->assertStatus(403);

        $this->actingAs($owner, 'provider')
            ->withSession(['_token' => 'test-csrf'])
            ->postJson(route('provider.notifications.read-all'), [], ['X-CSRF-TOKEN' => 'test-csrf'])
            ->assertStatus(200);

        $this->actingAs($owner, 'provider')
            ->getJson(route('provider.notifications.index'))
            ->assertStatus(200)
            ->assertJsonPath('unread', 0);

        // 7. Admin resolves the overstay -> red state clears
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin, 'web')
            ->withSession(['_token' => 'test-csrf'])
            ->postJson(route('admin.technicians.overstays.resolve', ['stayId' => $stay->id]), [], ['X-CSRF-TOKEN' => 'test-csrf'])
            ->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('status', TechnicianLocationStay::STATUS_RESOLVED);

        $stay->refresh();
        $this->assertSame(TechnicianLocationStay::STATUS_RESOLVED, $stay->status);
        $this->assertSame($admin->id, $stay->resolved_by_admin_id);
        $this->assertFalse($service->activeOverstayForTechnician($tech->id)['active']);
    }

    public function test_scheduled_check_triggers_overstay_even_without_new_gps_ping(): void
    {
        Event::fake([TechnicianLocationUpdated::class]);

        $setup = $this->createProviderWithTechnician();
        $tech = $setup['technician'];
        $owner = $setup['owner'];

        $service = app(TechnicianOverstayService::class);
        $stay = $service->startMonitoring($tech, null, 'emergency', 8801);
        $stay->forceFill(['entered_at' => now()->subMinutes(40)])->save();

        $triggered = $service->checkPendingOverstays();
        $this->assertGreaterThanOrEqual(1, $triggered);

        $stay->refresh();
        $this->assertSame(TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE, $stay->status);
        $this->assertSame(1, ProviderNotification::query()->where('user_id', $owner->id)->count());
    }

    public function test_cancellation_permissions_idempotency_and_owner_locale(): void
    {
        Event::fake([TechnicianLocationUpdated::class]);

        $setup = $this->createProviderWithTechnician();
        $tech = $setup['technician'];
        $owner = $setup['owner'];
        $owner->update(['locale' => 'en']);

        $service = app(TechnicianOverstayService::class);

        // 1. Cancelling an order before 30m closes monitoring so scheduler will not alert
        $cancelledStay = $service->startMonitoring($tech, null, 'booking', 7701);
        $cancelledStay->forceFill(['entered_at' => now()->subMinutes(45)])->save();
        $service->cancelMonitoring('booking', 7701);
        $this->assertSame(0, $service->checkPendingOverstays());
        $this->assertSame(TechnicianLocationStay::STATUS_LEFT, $cancelledStay->fresh()->status);

        // 2. Active overstay sends English notification to English-locale owner & survives cancelMonitoring
        $activeStay = $service->startMonitoring($tech, null, 'emergency', 7702);
        $activeStay->forceFill(['entered_at' => now()->subMinutes(35)])->save();
        $service->checkPendingOverstays();
        $service->cancelMonitoring('emergency', 7702);
        $this->assertSame(TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE, $activeStay->fresh()->status);

        $notif = ProviderNotification::query()->where('user_id', $owner->id)->latest('id')->first();
        $this->assertNotNull($notif);
        $this->assertStringContainsString('Emergency #7702', $notif->body);

        // 3. View-only admin (providers.view) cannot resolve (403)
        $viewOnlySet = \App\Modules\Access\Models\PermissionSet::query()->create([
            'name_ar' => 'مشاهدة فقط ' . uniqid(),
            'name_en' => 'View Only ' . uniqid(),
            'permissions' => ['providers.view'],
        ]);
        $viewOnlyAdmin = Admin::query()->create([
            'name' => 'Viewer Admin',
            'email' => 'viewer-' . uniqid() . '@example.test',
            'password' => 'StrongPassword123!',
            'locale' => 'ar',
            'is_super_admin' => false,
            'is_active' => true,
            'permission_set_id' => $viewOnlySet->id,
        ]);

        $this->actingAs($viewOnlyAdmin, 'web')
            ->withSession(['_token' => 'test-csrf'])
            ->postJson(route('admin.technicians.overstays.resolve', ['stayId' => $activeStay->id]), [], ['X-CSRF-TOKEN' => 'test-csrf'])
            ->assertStatus(403);

        // 4. First permitted admin resolves; second admin does NOT overwrite resolved_by_admin_id
        $adminA = $this->createSuperAdmin();
        $adminB = $this->createSuperAdmin();

        $this->actingAs($adminA, 'web')
            ->withSession(['_token' => 'test-csrf'])
            ->postJson(route('admin.technicians.overstays.resolve', ['stayId' => $activeStay->id]), [], ['X-CSRF-TOKEN' => 'test-csrf'])
            ->assertStatus(200);

        $this->actingAs($adminB, 'web')
            ->withSession(['_token' => 'test-csrf'])
            ->postJson(route('admin.technicians.overstays.resolve', ['stayId' => $activeStay->id]), [], ['X-CSRF-TOKEN' => 'test-csrf'])
            ->assertStatus(200);

        $this->assertSame($adminA->id, $activeStay->fresh()->resolved_by_admin_id);
    }

    public function test_booking_overstay_uses_sub_service_estimated_time_minutes(): void
    {
        Event::fake([TechnicianLocationUpdated::class]);

        $setup = $this->createProviderWithTechnician();
        $tech = $setup['technician'];
        $service = app(TechnicianOverstayService::class);

        // 1. Sub-service with 45 minutes: does NOT trigger at 35 minutes, triggers at 46 minutes
        $stayLong = $service->startMonitoring($tech, null, 'booking', 9901, 45);
        $this->assertSame(45, $stayLong->threshold_minutes);

        $stayLong->forceFill(['entered_at' => now()->subMinutes(35)])->save();
        $service->evaluateLocation($tech, 24.71360, 46.67530);
        $this->assertSame(TechnicianLocationStay::STATUS_MONITORING, $stayLong->fresh()->status);

        $stayLong->forceFill(['entered_at' => now()->subMinutes(46)])->save();
        $service->evaluateLocation($tech, 24.71360, 46.67530);
        $this->assertSame(TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE, $stayLong->fresh()->status);

        // 2. Sub-service with 15 minutes: triggers via checkPendingOverstays after 16 minutes
        $stayShort = $service->startMonitoring($tech, null, 'booking', 9902, 15);
        $this->assertSame(15, $stayShort->threshold_minutes);

        $stayShort->forceFill(['entered_at' => now()->subMinutes(16)])->save();
        $triggered = $service->checkPendingOverstays();
        $this->assertGreaterThanOrEqual(1, $triggered);
        $this->assertSame(TechnicianLocationStay::STATUS_OVERSTAY_ACTIVE, $stayShort->fresh()->status);
    }

    public function test_location_endpoint_returns_should_track_location_until_technician_leaves(): void
    {
        Event::fake([TechnicianLocationUpdated::class]);

        $setup = $this->createProviderWithTechnician();
        $tech = $setup['technician'];
        $service = app(TechnicianOverstayService::class);

        $stay = $service->startMonitoring($tech, null, 'booking', 9903, 30);
        $stay->forceFill(['home_latitude' => 24.71360, 'home_longitude' => 46.67530])->save();

        // Inside site -> should_track_location = true
        $this->actingAs($tech, 'sanctum')
            ->postJson('/api/v1/technician/location', [
                'latitude' => 24.71360,
                'longitude' => 46.67530,
            ])
            ->assertOk()
            ->assertJsonPath('data.should_track_location', true)
            ->assertJsonPath('data.tracking_status', TechnicianLocationStay::STATUS_MONITORING);

        // Outside exit radius (>150m) -> tracking ends, should_track_location = false
        $this->actingAs($tech, 'sanctum')
            ->postJson('/api/v1/technician/location', [
                'latitude' => 24.72000,
                'longitude' => 46.68000,
            ])
            ->assertOk()
            ->assertJsonPath('data.should_track_location', false)
            ->assertJsonPath('data.tracking_status', 'stopped');
    }
}
