<?php

namespace Tests\Feature;

use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingProviderAssignment;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Bookings\Services\AdminServiceOrderAdminService;
use App\Modules\Catalog\Models\Service;
use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Emergencies\Models\EmergencyRequestStatus;
use App\Modules\Emergencies\Models\EmergencyType;
use App\Modules\Emergencies\Services\EmergencyAutoAssignmentService;
use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\TechnicianNotification;
use App\Modules\Notifications\Services\FcmNotificationService;
use App\Modules\Properties\Models\City;
use App\Modules\Properties\Models\Home;
use App\Modules\Properties\Models\ResidentHome;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderContractStatus;
use App\Modules\Providers\Models\ProviderProfile;
use App\Modules\Providers\Services\ProviderPortalService;
use App\Modules\Providers\Services\ProviderRegistrationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class TechnicianNotificationsTest extends TestCase
{
    use DatabaseTransactions;

    private Service $service;
    private ProviderProfile $profile;
    private User $technician;
    private User $otherTechnician;
    private User $resident;
    private Admin $admin;
    private Home $home;
    private ResidentHome $membership;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);

        $this->service = Service::query()->where('is_active', true)->firstOrFail();

        $this->profile = app(ProviderRegistrationService::class)->register([
            'company_name' => 'شركة إشعارات الفنيين',
            'trade_name' => 'إشعارات الفنيين',
            'provider_type' => 'شركة صيانة',
            'years_of_experience' => 4,
            'service_ids' => [$this->service->id],
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => 'StrongPass123!',
        ]);
        $this->profile->update(['is_approved' => true, 'contract_accepted_at' => now()]);

        $activeContractStatusId = ProviderContractStatus::query()
            ->where('code', ContractStatusCode::Active->value)
            ->value('id');
        $this->profile->contracts()->create([
            'status_id' => $activeContractStatusId,
            'reference' => 'PC-NOTIF-' . uniqid(),
            'service_commission_percent' => 15.0,
            'emergency_commission_percent' => 15.0,
            'starts_on' => today()->subDay(),
            'ends_on' => today()->addMonth(),
            'terms' => 'Test contract',
        ]);

        $portal = app(ProviderPortalService::class);
        $techId = $portal->saveTechnician($this->profile, $this->profile->user, [
            'name' => 'فني الإشعارات',
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => 'TechPass123!',
            'service_ids' => [$this->service->id],
        ]);
        $this->technician = User::query()->findOrFail($techId);
        $this->technician->update(['locale' => 'ar']);

        $otherTechId = $portal->saveTechnician($this->profile, $this->profile->user, [
            'name' => 'فني آخر',
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => 'TechPass123!',
            'service_ids' => [$this->service->id],
        ]);
        $this->otherTechnician = User::query()->findOrFail($otherTechId);

        $residentRole = Role::query()->where('code', RoleCode::Resident->value)->firstOrFail();
        $this->resident = User::query()->create([
            'role_id' => $residentRole->id,
            'name' => 'Resident Notif',
            'phone' => '050' . random_int(1000000, 9999999),
            'locale' => 'ar',
            'password' => 'ResidentPass123!',
        ]);

        $this->admin = Admin::query()->create([
            'name' => 'Notif Admin',
            'email' => 'notif-admin-' . uniqid() . '@example.test',
            'password' => 'AdminPass123!',
            'locale' => 'ar',
            'is_super_admin' => true,
            'is_active' => true,
        ]);

        $cityId = City::query()->value('id');
        $this->home = Home::query()->create([
            'city_id' => $cityId,
            'name' => 'منزل الإشعارات',
            'address' => 'حي العليا',
            'property_code' => 'NOTIF-' . uniqid(),
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ]);

        $this->membership = ResidentHome::query()->create([
            'user_id' => $this->resident->id,
            'home_id' => $this->home->id,
            'unit_label' => '10',
            'is_primary' => true,
        ]);
    }

    public function test_assigning_booking_sends_fcm_push_and_logs_technician_notification(): void
    {
        $pendingStatusId = (int) BookingStatus::query()->where('code', BookingStatusCode::Pending->value)->value('id');
        $confirmedStatusId = (int) BookingStatus::query()->where('code', BookingStatusCode::Confirmed->value)->value('id');

        $booking = Booking::query()->create([
            'resident_id' => $this->resident->id,
            'resident_home_id' => $this->membership->id,
            'home_id' => $this->home->id,
            'service_id' => $this->service->id,
            'booking_status_id' => $pendingStatusId,
            'scheduled_at' => now()->addDay(),
            'total_amount' => 250,
        ]);

        $fcmMock = Mockery::mock(FcmNotificationService::class);
        $fcmMock->shouldReceive('sendToUser')
            ->once()
            ->withArgs(function (int $userId, string $title, string $body, array $data) use ($booking): bool {
                return $userId === $this->technician->id
                    && $title !== ''
                    && $body !== ''
                    && ($data['type'] ?? null) === 'booking_assigned'
                    && (int) ($data['booking_id'] ?? 0) === $booking->id;
            })
            ->andReturn(1);
        $this->app->instance(FcmNotificationService::class, $fcmMock);

        app(AdminServiceOrderAdminService::class)->update([
            'booking_status_id' => $confirmedStatusId,
            'provider_profile_id' => $this->profile->id,
            'technician_id' => $this->technician->id,
        ], $this->admin, $booking->id);

        if (Schema::hasTable('technician_notifications')) {
            $this->assertDatabaseHas('technician_notifications', [
                'user_id' => $this->technician->id,
                'type' => 'booking_assigned',
                'reference_type' => 'booking',
                'reference_id' => $booking->id,
                'read_at' => null,
            ]);
        }
    }

    public function test_provider_portal_booking_assignment_sends_fcm_push(): void
    {
        $confirmedStatusId = (int) BookingStatus::query()->where('code', BookingStatusCode::Confirmed->value)->value('id');
        $booking = Booking::query()->create([
            'resident_id' => $this->resident->id,
            'resident_home_id' => $this->membership->id,
            'home_id' => $this->home->id,
            'service_id' => $this->service->id,
            'provider_id' => $this->profile->user_id,
            'service_provider_id' => $this->profile->id,
            'booking_status_id' => $confirmedStatusId,
            'scheduled_at' => now()->addDay(),
            'total_amount' => 300,
        ]);
        BookingProviderAssignment::query()->create([
            'booking_id' => $booking->id,
            'provider_profile_id' => $this->profile->id,
            'provider_contract_id' => $this->profile->contracts()->value('id'),
            'assigned_by' => $this->profile->user_id,
            'assigned_at' => now(),
        ]);

        $fcmMock = Mockery::mock(FcmNotificationService::class);
        $fcmMock->shouldReceive('sendToUser')
            ->once()
            ->withArgs(fn (int $userId, string $title, string $body, array $data) =>
                $userId === $this->technician->id
                && ($data['type'] ?? null) === 'booking_assigned'
                && (int) ($data['booking_id'] ?? 0) === $booking->id
            )
            ->andReturn(1);
        $this->app->instance(FcmNotificationService::class, $fcmMock);

        app(ProviderPortalService::class)->assignTechnician($this->profile, $booking->id, $this->technician->id);
        $this->assertSame($this->technician->id, $booking->fresh()->technician_id);
    }

    public function test_technician_can_list_filter_and_mark_notifications_as_read(): void
    {
        if (!Schema::hasTable('technician_notifications')) {
            $this->markTestSkipped('technician_notifications table is not migrated on the testing database.');
        }

        $emergencyType = EmergencyType::query()->where('is_active', true)->firstOrFail();
        $receivedStatusId = (int) EmergencyRequestStatus::query()->where('code', EmergencyStatusCode::Received->value)->value('id');

        $emergency = EmergencyRequest::query()->create([
            'resident_id' => $this->resident->id,
            'resident_home_id' => $this->membership->id,
            'home_id' => $this->home->id,
            'emergency_type_id' => $emergencyType->id,
            'status_id' => $receivedStatusId,
            'reference' => 'EM-NOTIF-1',
            'contact_phone' => '0551112223',
            'location_details' => 'Building 1',
            'description' => 'Emergency notification test request',
            'requested_at' => now(),
        ]);

        $fcmMock = Mockery::mock(FcmNotificationService::class);
        $fcmMock->shouldReceive('sendToUser')->andReturn(1);
        $this->app->instance(FcmNotificationService::class, $fcmMock);

        app(EmergencyAutoAssignmentService::class)->notifyTechnician($emergency, $this->technician->id, 1.5);

        $n2 = TechnicianNotification::query()->create([
            'user_id' => $this->technician->id,
            'type' => 'booking_assigned',
            'reference_type' => 'booking',
            'reference_id' => 999,
            'title' => 'طلب صيانة جديد',
            'body' => 'تم إسناد طلب #999 إليك',
            'data' => ['booking_id' => 999],
        ]);

        Sanctum::actingAs($this->technician);

        $listResponse = $this->getJson('/api/v1/technician/notifications');
        $listResponse->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread_count', 2);

        $firstId = (int) $listResponse->json('data.0.id');

        $this->getJson('/api/v1/technician/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 2);

        // Other technician cannot mark this notification as read
        Sanctum::actingAs($this->otherTechnician);
        $this->putJson("/api/v1/technician/notifications/{$firstId}/read")
            ->assertStatus(404);

        // Owner technician marks one notification as read
        Sanctum::actingAs($this->technician);
        $this->putJson("/api/v1/technician/notifications/{$firstId}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);

        $this->getJson('/api/v1/technician/notifications?unread_only=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.unread_count', 1);

        // Mark all remaining notifications as read
        $this->postJson('/api/v1/technician/notifications/read-all')
            ->assertOk()
            ->assertJsonPath('data.updated_count', 1)
            ->assertJsonPath('data.unread_count', 0);

        $this->getJson('/api/v1/technician/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.unread_count', 0);

        $this->assertNotNull($n2->fresh()->read_at);
    }

    public function test_login_endpoints_accept_and_return_fcm_flags(): void
    {
        $techPhone = '055' . random_int(1000000, 9999999);
        $portal = app(ProviderPortalService::class);
        $techId = $portal->saveTechnician($this->profile, $this->profile->user, [
            'name' => 'فني أعلام الدخول',
            'phone' => $techPhone,
            'password' => 'TechPass123!',
            'service_ids' => [$this->service->id],
        ]);

        // 1. Login without fcm_token -> fcm_enabled defaults to true
        $loginWithoutToken = $this->postJson('/api/v1/technician/login', [
            'mobile' => $techPhone,
            'password' => 'TechPass123!',
        ]);
        $loginWithoutToken->assertOk()
            ->assertJsonPath('data.user.fcm_enabled', true)
            ->assertJsonPath('data.user.has_fcm_token', false)
            ->assertJsonPath('data.user.fcm_token_registered', false);

        // 2. Login with fcm_token (enabled)
        $fakeToken = 'fcm_test_token_1234567890_abcdef';
        $loginWithToken = $this->postJson('/api/v1/technician/login', [
            'mobile' => $techPhone,
            'password' => 'TechPass123!',
            'fcm_token' => $fakeToken,
            'platform' => 'android',
        ]);
        $loginWithToken->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'user' => [
                        'fcm_enabled',
                        'has_fcm_token',
                        'fcm_token_registered',
                    ],
                ],
            ]);

        if (Schema::hasTable('user_device_tokens')) {
            $loginWithToken->assertJsonPath('data.user.fcm_enabled', true)
                ->assertJsonPath('data.user.has_fcm_token', true)
                ->assertJsonPath('data.user.fcm_token_registered', true);
            $this->assertDatabaseHas('user_device_tokens', [
                'user_id' => $techId,
                'fcm_token' => $fakeToken,
            ]);
        }

        // 3. Standard /api/v1/auth/login with fcm_enabled = false disables/removes token
        $loginDisabled = $this->postJson('/api/v1/auth/login', [
            'mobile' => $techPhone,
            'password' => 'TechPass123!',
            'fcm_token' => $fakeToken,
            'fcm_enabled' => false,
        ]);
        $loginDisabled->assertOk()
            ->assertJsonPath('data.user.fcm_enabled', false)
            ->assertJsonPath('data.user.fcm_token_registered', false);

        // 4. Subsequent login without fcm_enabled preserves false until re-enabled
        $this->postJson('/api/v1/technician/login', [
            'mobile' => $techPhone,
            'password' => 'TechPass123!',
        ])->assertOk()->assertJsonPath('data.user.fcm_enabled', false);

        // 5. Re-enabling with fcm_enabled = true sets it back to true
        $this->postJson('/api/v1/technician/login', [
            'mobile' => $techPhone,
            'password' => 'TechPass123!',
            'fcm_enabled' => true,
        ])->assertOk()->assertJsonPath('data.user.fcm_enabled', true);
    }
}
