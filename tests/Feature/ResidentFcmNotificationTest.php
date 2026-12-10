<?php

namespace Tests\Feature;

use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Catalog\Models\Service;
use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\NotificationType;
use App\Modules\Notifications\Models\ResidentNotification;
use App\Modules\Notifications\Models\UserDeviceToken;
use App\Modules\Notifications\Services\FcmNotificationService;
use App\Modules\Notifications\Services\ResidentNotificationService;
use App\Modules\Properties\Models\Home;
use App\Modules\Properties\Models\ResidentHome;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class ResidentFcmNotificationTest extends TestCase
{
    use DatabaseTransactions;

    private function createResident(string $locale = 'ar'): User
    {
        $role = Role::query()->where('code', RoleCode::Resident->value)->firstOrFail();

        return User::query()->create([
            'role_id' => $role->id,
            'name' => 'Resident Test ' . uniqid(),
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => Hash::make('StrongPassword123!'),
            'locale' => $locale,
            'is_technician' => false,
        ]);
    }

    private function createTechnician(): User
    {
        $role = Role::query()->where('code', RoleCode::Provider->value)->firstOrFail();

        return User::query()->create([
            'role_id' => $role->id,
            'name' => 'Tech Ali ' . uniqid(),
            'phone' => '059' . random_int(1000000, 9999999),
            'password' => Hash::make('StrongPassword123!'),
            'locale' => 'ar',
            'is_technician' => true,
        ]);
    }

    public function test_resident_login_and_device_token_endpoint_register_fcm_token(): void
    {
        $resident = $this->createResident();
        $loginToken = 'resident_login_fcm_token_' . uniqid();

        $this->postJson('/api/v1/auth/login', [
            'mobile' => $resident->phone,
            'password' => 'StrongPassword123!',
            'device_token' => $loginToken,
            'platform' => 'android',
        ])->assertStatus(200)
            ->assertJsonPath('data.user.has_fcm_token', true)
            ->assertJsonPath('data.user.fcm_token_registered', true);

        $this->assertTrue(
            UserDeviceToken::query()
                ->where('user_id', $resident->id)
                ->where('token_hash', hash('sha256', $loginToken))
                ->exists()
        );

        // Update token via dedicated resident endpoint
        Sanctum::actingAs($resident);
        $newToken = 'resident_refreshed_fcm_token_' . uniqid();

        $this->postJson('/api/v1/resident/device-token', [
            'device_token' => $newToken,
            'platform' => 'ios',
        ])->assertStatus(200)
            ->assertJsonPath('status', true);

        $this->assertTrue(
            UserDeviceToken::query()
                ->where('user_id', $resident->id)
                ->where('token_hash', hash('sha256', $newToken))
                ->exists()
        );
    }

    public function test_assigning_technician_and_changing_order_status_send_fcm_to_resident(): void
    {
        $resident = $this->createResident('ar');
        $tech = $this->createTechnician();
        $home = Home::query()->firstOrFail();
        $rh = ResidentHome::query()->firstOrFail();
        $service = Service::query()->firstOrFail();
        $status = BookingStatus::query()->where('code', BookingStatusCode::Confirmed->value)->firstOrFail();

        $booking = Booking::query()->create([
            'resident_id' => $resident->id,
            'resident_home_id' => $rh->id,
            'home_id' => $home->id,
            'service_id' => $service->id,
            'booking_status_id' => $status->id,
            'scheduled_at' => now()->addHour(),
            'total_amount' => 100,
        ]);

        $sentCalls = [];
        $fcmMock = Mockery::mock(FcmNotificationService::class);
        $fcmMock->shouldReceive('sendToUser')
            ->twice()
            ->andReturnUsing(function (int $userId, string $title, string $body, array $data) use (&$sentCalls): int {
                $sentCalls[] = compact('userId', 'title', 'body', 'data');
                return 1;
            });
        $this->app->instance(FcmNotificationService::class, $fcmMock);

        // 1. Technician assigned notification -> creates ResidentNotification + triggers FCM
        app(ResidentNotificationService::class)->notifyTechnicianAssigned($booking, $tech->id);

        // 2. Order status changed notification -> triggers FCM automatically via ResidentNotificationObserver
        $typeId = NotificationType::query()->where('code', 'booking_status_changed')->value('id')
            ?? NotificationType::query()->value('id');

        ResidentNotification::query()->create([
            'user_id' => $resident->id,
            'notification_type_id' => $typeId,
            'reference_type' => 'booking',
            'reference_id' => $booking->id,
            'title' => 'تحديث حالة الطلب',
            'body' => "أصبح طلبك #{$booking->id}: جارٍ التنفيذ",
            'read_at' => null,
        ]);

        $this->assertCount(2, $sentCalls);
        $this->assertSame($resident->id, $sentCalls[0]['userId']);
        $this->assertStringContainsString($tech->name, $sentCalls[0]['body']);
        $this->assertSame($resident->id, $sentCalls[1]['userId']);
        $this->assertStringContainsString('جارٍ التنفيذ', $sentCalls[1]['body']);
    }

    public function test_emergency_technician_assignment_notifies_resident_in_resident_locale(): void
    {
        $resident = $this->createResident('en');
        $tech = $this->createTechnician();
        $home = Home::query()->firstOrFail();
        $rh = ResidentHome::query()->firstOrFail();
        $type = \App\Modules\Emergencies\Models\EmergencyType::query()->firstOrFail();
        $status = \App\Modules\Emergencies\Models\EmergencyRequestStatus::query()->firstOrFail();

        $emergency = \App\Modules\Emergencies\Models\EmergencyRequest::query()->create([
            'resident_id' => $resident->id,
            'resident_home_id' => $rh->id,
            'home_id' => $home->id,
            'emergency_type_id' => $type->id,
            'status_id' => $status->id,
            'reference' => 'EM-TST-' . uniqid(),
            'contact_phone' => $resident->phone,
            'location_details' => 'Khobar',
            'description' => 'Test emergency description',
            'requested_at' => now(),
        ]);

        $sentCalls = [];
        $fcmMock = Mockery::mock(FcmNotificationService::class);
        $fcmMock->shouldReceive('sendToUser')
            ->once()
            ->andReturnUsing(function (int $userId, string $title, string $body, array $data) use (&$sentCalls): int {
                $sentCalls[] = compact('userId', 'title', 'body', 'data');
                return 1;
            });
        $this->app->instance(FcmNotificationService::class, $fcmMock);

        $notif = app(ResidentNotificationService::class)->notifyEmergencyTechnicianAssigned($emergency, $tech->id);
        $this->assertNotNull($notif);
        $this->assertSame('Technician assigned to your emergency request', $notif->title);
        $this->assertCount(1, $sentCalls);
        $this->assertSame($resident->id, $sentCalls[0]['userId']);
        $this->assertStringContainsString($tech->name, $sentCalls[0]['body']);
    }
}
