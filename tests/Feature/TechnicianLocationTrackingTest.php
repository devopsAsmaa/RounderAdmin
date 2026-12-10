<?php

namespace Tests\Feature;

use App\Modules\Access\Models\PermissionSet;
use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Events\TechnicianLocationUpdated;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TechnicianLocationTrackingTest extends TestCase
{
    use DatabaseTransactions;

    private function createTechnician(): User
    {
        $role = Role::query()->where('code', RoleCode::Provider->value)->firstOrFail();

        return User::query()->create([
            'role_id' => $role->id,
            'name' => 'Tracking Tech ' . uniqid(),
            'phone' => '059' . random_int(1000000, 9999999),
            'password' => Hash::make('StrongPassword123!'),
            'locale' => 'ar',
            'is_technician' => true,
        ]);
    }

    private function createSuperAdmin(): Admin
    {
        return Admin::query()->create([
            'name' => 'Map Super Admin',
            'email' => 'map-admin-' . uniqid() . '@example.test',
            'password' => 'StrongPassword123!',
            'locale' => 'ar',
            'is_super_admin' => true,
            'is_active' => true,
        ]);
    }

    public function test_technician_location_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/v1/technician/location', [
            'latitude' => 24.7136,
            'longitude' => 46.6753,
        ])->assertStatus(401);
    }

    public function test_technician_location_endpoint_validates_coordinates(): void
    {
        $tech = $this->createTechnician();
        Sanctum::actingAs($tech);

        $this->postJson('/api/v1/technician/location', [
            'latitude' => 120.5,
            'longitude' => 46.6753,
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['latitude']);
    }

    public function test_technician_can_update_location_and_dispatch_broadcast_event(): void
    {
        Event::fake([TechnicianLocationUpdated::class]);

        $tech = $this->createTechnician();
        Cache::forever("technician_manual_availability_{$tech->id}", false);
        Sanctum::actingAs($tech);

        $response = $this->postJson('/api/v1/technician/location', [
            'lat' => 24.71361234,
            'long' => 46.67531234,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.latitude', 24.71361234)
            ->assertJsonPath('data.longitude', 46.67531234);

        $tech->refresh();
        $this->assertEqualsWithDelta(24.71361234, (float) $tech->latitude, 0.000001);
        $this->assertEqualsWithDelta(46.67531234, (float) $tech->longitude, 0.000001);
        $this->assertNotNull($tech->location_updated_at);

        Event::assertDispatched(TechnicianLocationUpdated::class, function (TechnicianLocationUpdated $event) use ($tech): bool {
            $payload = $event->broadcastWith();

            return $event->technician->id === $tech->id
                && $event->broadcastAs() === 'technician.location.updated'
                && $event->broadcastOn()[0]->name === 'private-admin.technicians-tracking'
                && $payload['is_available'] === false
                && $payload['availability_status'] === 'offline';
        });

        Cache::forget("technician_manual_availability_{$tech->id}");
    }

    public function test_location_update_succeeds_even_when_pusher_broadcast_fails(): void
    {
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.secret' => 'invalid-secret-for-test',
        ]);
        app(BroadcastManager::class)->purge('pusher');

        $tech = $this->createTechnician();
        Sanctum::actingAs($tech);

        $this->postJson('/api/v1/technician/location', [
            'latitude' => 24.7200,
            'longitude' => 46.6800,
        ])->assertStatus(200)
            ->assertJsonPath('status', true);

        $tech->refresh();
        $this->assertEqualsWithDelta(24.7200, (float) $tech->latitude, 0.000001);
        $this->assertEqualsWithDelta(46.6800, (float) $tech->longitude, 0.000001);
    }

    public function test_admin_can_view_technicians_live_map_and_resync_data(): void
    {
        $tech = $this->createTechnician();
        $tech->forceFill([
            'latitude' => 24.7136,
            'longitude' => 46.6753,
            'location_updated_at' => now(),
        ])->saveQuietly();
        Cache::forever("technician_manual_availability_{$tech->id}", false);

        $admin = $this->createSuperAdmin();

        $this->actingAs($admin, 'web')
            ->get(route('admin.technicians.map'))
            ->assertStatus(200)
            ->assertSee(__('Technicians live map'), false)
            ->assertSee($tech->name, false)
            ->assertSee('private-admin.technicians-tracking', false);

        $json = $this->actingAs($admin, 'web')
            ->getJson(route('admin.technicians.map.data'))
            ->assertStatus(200)
            ->json('data');

        $matched = collect($json)->firstWhere('id', $tech->id);
        $this->assertNotNull($matched);
        $this->assertFalse($matched['is_available']);
        $this->assertSame('offline', $matched['availability_status']);

        Cache::forget("technician_manual_availability_{$tech->id}");
    }

    public function test_private_tracking_channel_authorizes_only_permitted_admins(): void
    {
        // 1. Unauthenticated guest is rejected
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'private-admin.technicians-tracking',
        ])->assertStatus(401);

        // 2. Admin without providers.view permission is forbidden
        $restrictedSet = PermissionSet::query()->create([
            'name_ar' => 'بدون مزودين ' . uniqid(),
            'name_en' => 'No Providers ' . uniqid(),
            'permissions' => ['dashboard.view'],
        ]);
        $restrictedAdmin = Admin::query()->create([
            'name' => 'Restricted Admin',
            'email' => 'restricted-' . uniqid() . '@example.test',
            'password' => 'StrongPassword123!',
            'locale' => 'ar',
            'is_super_admin' => false,
            'is_active' => true,
            'permission_set_id' => $restrictedSet->id,
        ]);

        $this->actingAs($restrictedAdmin, 'web')
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-admin.technicians-tracking',
            ])->assertStatus(403);

        // 3. Super admin is authorized and receives a Pusher auth signature
        $superAdmin = $this->createSuperAdmin();
        $this->actingAs($superAdmin, 'web')
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-admin.technicians-tracking',
            ])->assertStatus(200)
            ->assertJsonStructure(['auth']);
    }
}
