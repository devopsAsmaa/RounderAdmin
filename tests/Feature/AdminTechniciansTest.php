<?php

namespace Tests\Feature;

use App\Modules\Access\Models\PermissionSet;
use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Catalog\Models\Service;
use App\Modules\Catalog\Models\ServiceCategory;
use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\User;
use App\Modules\Properties\Models\ResidentHome;
use App\Modules\Providers\Services\ProviderRegistrationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminTechniciansTest extends TestCase
{
    use DatabaseTransactions;

    private function superAdmin(): Admin
    {
        $this->seed();

        return Admin::create([
            'name' => 'Tech Super Admin',
            'email' => 'tech-super-' . uniqid() . '@example.test',
            'password' => 'StrongPassword123!',
            'locale' => 'ar',
            'is_super_admin' => true,
            'is_active' => true,
        ]);
    }

    /**
     * @param array<int, int> $serviceIds
     */
    private function createProvider(string $companyName, array $serviceIds, string $phoneSuffix): \App\Modules\Providers\Models\ProviderProfile
    {
        $profile = app(ProviderRegistrationService::class)->register([
            'company_name' => $companyName,
            'trade_name' => $companyName,
            'provider_type' => 'شركة صيانة',
            'years_of_experience' => 5,
            'service_ids' => $serviceIds,
            'phone' => '055' . $phoneSuffix,
            'password' => 'StrongPassword123!',
        ]);
        $profile->update(['is_approved' => true, 'contract_accepted_at' => now()]);

        return $profile;
    }

    public function test_admin_can_create_edit_filter_and_delete_technicians_with_provider_services(): void
    {
        $admin = $this->superAdmin();
        $category = ServiceCategory::query()->firstOrFail();

        $serviceA = Service::query()->create([
            'service_category_id' => $category->id,
            'code' => 'TECH-SRV-A-' . uniqid(),
            'base_price' => 100,
            'is_active' => true,
        ]);
        $serviceA->translations()->create(['locale' => 'ar', 'name' => 'خدمة سباكة']);
        $serviceA->translations()->create(['locale' => 'en', 'name' => 'Plumbing Service']);

        $serviceB = Service::query()->create([
            'service_category_id' => $category->id,
            'code' => 'TECH-SRV-B-' . uniqid(),
            'base_price' => 120,
            'is_active' => true,
        ]);
        $serviceB->translations()->create(['locale' => 'ar', 'name' => 'خدمة كهرباء']);
        $serviceB->translations()->create(['locale' => 'en', 'name' => 'Electrical Service']);

        $otherService = Service::query()->create([
            'service_category_id' => $category->id,
            'code' => 'TECH-SRV-OTHER-' . uniqid(),
            'base_price' => 150,
            'is_active' => true,
        ]);
        $otherService->translations()->create(['locale' => 'ar', 'name' => 'خدمة خارجية']);
        $otherService->translations()->create(['locale' => 'en', 'name' => 'External Service']);

        $subAId = DB::table('sub_services')->insertGetId([
            'service_id' => $serviceA->id,
            'code' => 'SUB-A-' . uniqid(),
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $subBId = DB::table('sub_services')->insertGetId([
            'service_id' => $serviceB->id,
            'code' => 'SUB-B-' . uniqid(),
            'sort_order' => 1,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $provider1 = $this->createProvider('شركة الأوائل للصيانة', [$serviceA->id, $serviceB->id], (string) random_int(1000000, 9999999));
        $provider2 = $this->createProvider('شركة النخبة للخدمات', [$otherService->id], (string) random_int(1000000, 9999999));

        $this->actingAs($admin);

        // Index & create pages
        $this->get(route('admin.technicians.index'))->assertOk()->assertSee(__('Technicians'));
        $this->get(route('admin.technicians.create'))->assertOk()
            ->assertSee($provider1->company_name)
            ->assertSee('btn-select-all-services', false)
            ->assertSee('btn-deselect-all-services', false);

        // AJAX provider services returns only provider1's services and sub-services
        $this->getJson(route('admin.technicians.ajax.provider-services', $provider1->id))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['id' => $serviceA->id, 'name' => 'خدمة سباكة'])
            ->assertJsonFragment(['id' => $subAId])
            ->assertJsonMissing(['id' => $otherService->id]);

        // Reject service that does not belong to chosen provider
        $techPhone = '055' . random_int(1000000, 9999999);
        $this->post(route('admin.technicians.store'), [
            'provider_profile_id' => $provider1->id,
            'name' => 'أحمد الفني',
            'phone' => $techPhone,
            'locale' => 'ar',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'service_ids' => [$otherService->id],
        ])->assertSessionHasErrors('service_ids');

        // Store technician with subset of provider1 services
        $this->post(route('admin.technicians.store'), [
            'provider_profile_id' => $provider1->id,
            'name' => 'أحمد الفني',
            'phone' => $techPhone,
            'locale' => 'ar',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'service_ids' => [$serviceA->id],
            'sub_service_ids' => [$subAId],
        ])->assertRedirect(route('admin.technicians.index'))->assertSessionHasNoErrors();

        $technician = User::query()->where('phone', $techPhone)->firstOrFail();
        $this->assertTrue($technician->is_technician);
        $this->assertSame($provider1->id, $technician->provider_profile_id);
        $this->assertTrue(Hash::check('StrongPass123!', $technician->password));
        $this->assertEquals([$serviceA->id], $technician->technicianServices()->pluck('services.id')->all());
        $this->assertEquals([$subAId], $technician->technicianSubServices()->pluck('sub_services.id')->all());

        // Filter by provider and search query
        $this->get(route('admin.technicians.index', ['provider_profile_id' => $provider1->id, 'q' => 'أحمد']))
            ->assertOk()
            ->assertSee('أحمد الفني')
            ->assertSee($provider1->company_name)
            ->assertSee('<td class="text-muted text-nowrap">1</td>', false)
            ->assertDontSee('<td class="text-muted text-nowrap">' . $technician->id . '</td>', false);
        $this->get(route('admin.technicians.index', ['provider_profile_id' => $provider2->id]))
            ->assertOk()
            ->assertDontSee('أحمد الفني');

        // Edit technician to select ALL services of provider1
        $this->get(route('admin.technicians.edit', $technician->id))
            ->assertOk()
            ->assertSee('خدمة سباكة')
            ->assertSee('خدمة كهرباء');

        $this->put(route('admin.technicians.update', $technician->id), [
            'provider_profile_id' => $provider1->id,
            'name' => 'أحمد الفني المحدث',
            'phone' => $techPhone,
            'locale' => 'ar',
            'service_ids' => [$serviceA->id, $serviceB->id],
            'sub_service_ids' => [$subAId, $subBId],
        ])->assertRedirect(route('admin.technicians.index'))->assertSessionHasNoErrors();

        $technician->refresh();
        $this->assertSame('أحمد الفني المحدث', $technician->name);
        $this->assertTrue(Hash::check('StrongPass123!', $technician->password));
        $this->assertEqualsCanonicalizing([$serviceA->id, $serviceB->id], $technician->technicianServices()->pluck('services.id')->all());
        $this->assertEqualsCanonicalizing([$subAId, $subBId], $technician->technicianSubServices()->pluck('sub_services.id')->all());

        // Assign an active booking to technician -> cannot remove required service, change provider, or delete
        $resident = User::query()->create([
            'name' => 'Resident Test',
            'email' => 'resident-' . uniqid() . '@example.test',
            'password' => 'ResidentPassword123!',
            'locale' => 'ar',
            'role_id' => DB::table('roles')->where('code', RoleCode::Resident->value)->value('id'),
        ]);
        $homeId = DB::table('homes')->insertGetId([
            'city_id' => DB::table('cities')->value('id'),
            'name' => 'Admin Tech Home',
            'address' => 'Address',
            'property_code' => 'ATH-' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $membership = ResidentHome::query()->create([
            'user_id' => $resident->id,
            'home_id' => $homeId,
            'unit_label' => '12',
        ]);
        $booking = Booking::query()->create([
            'resident_id' => $resident->id,
            'resident_home_id' => $membership->id,
            'home_id' => $homeId,
            'service_id' => $serviceA->id,
            'sub_service_id' => $subAId,
            'provider_id' => $provider1->user_id,
            'service_provider_id' => $provider1->id,
            'technician_id' => $technician->id,
            'booking_status_id' => BookingStatus::query()->where('code', BookingStatusCode::Pending->value)->value('id'),
            'scheduled_at' => now()->addDay(),
            'total_amount' => 150,
        ]);

        $this->put(route('admin.technicians.update', $technician->id), [
            'provider_profile_id' => $provider2->id,
            'name' => 'أحمد الفني المحدث',
            'phone' => $techPhone,
            'service_ids' => [$otherService->id],
        ])->assertSessionHasErrors('provider_profile_id');

        $this->put(route('admin.technicians.update', $technician->id), [
            'provider_profile_id' => $provider1->id,
            'name' => 'أحمد الفني المحدث',
            'phone' => $techPhone,
            'service_ids' => [$serviceB->id],
            'sub_service_ids' => [$subBId],
        ])->assertSessionHasErrors('service_ids');

        $this->delete(route('admin.technicians.destroy', $technician->id))
            ->assertSessionHasErrors('delete');

        // Unassign booking -> can switch provider and can delete
        $booking->update(['technician_id' => null]);

        $this->put(route('admin.technicians.update', $technician->id), [
            'provider_profile_id' => $provider2->id,
            'name' => 'أحمد الفني المنقول',
            'phone' => $techPhone,
            'service_ids' => [$otherService->id],
        ])->assertRedirect(route('admin.technicians.index'))->assertSessionHasNoErrors();

        $this->assertSame($provider2->id, $technician->fresh()->provider_profile_id);

        $this->delete(route('admin.technicians.destroy', $technician->id))
            ->assertRedirect(route('admin.technicians.index'))
            ->assertSessionHasNoErrors();

        $this->assertSoftDeleted('users', ['id' => $technician->id]);
    }

    public function test_admin_technician_permissions_are_enforced(): void
    {
        $this->seed();

        $noAccessSet = PermissionSet::create([
            'name_ar' => 'محتوى فقط',
            'name_en' => 'Content only',
            'permissions' => ['content.view'],
        ]);
        $noAccessAdmin = Admin::create([
            'name' => 'Content Admin',
            'email' => 'content-' . uniqid() . '@example.test',
            'password' => 'StrongPassword123!',
            'permission_set_id' => $noAccessSet->id,
            'is_active' => true,
        ]);

        $this->actingAs($noAccessAdmin);
        $this->get(route('admin.technicians.index'))->assertForbidden();
        $this->get(route('admin.technicians.create'))->assertForbidden();

        $viewOnlySet = PermissionSet::create([
            'name_ar' => 'عرض المزودين',
            'name_en' => 'Providers view',
            'permissions' => ['providers.view'],
        ]);
        $viewOnlyAdmin = Admin::create([
            'name' => 'Providers Viewer',
            'email' => 'viewer-' . uniqid() . '@example.test',
            'password' => 'StrongPassword123!',
            'permission_set_id' => $viewOnlySet->id,
            'is_active' => true,
        ]);

        $this->actingAs($viewOnlyAdmin);
        $this->get(route('admin.technicians.index'))->assertOk()->assertDontSee(route('admin.technicians.create'));
        $this->get(route('admin.technicians.create'))->assertForbidden();
        $this->post(route('admin.technicians.store'), [])->assertForbidden();
    }
}
