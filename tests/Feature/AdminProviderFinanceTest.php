<?php

namespace Tests\Feature;

use App\Modules\Identity\Models\{Admin, Role, User};
use App\Modules\Providers\Enums\CommissionStatusCode;
use App\Modules\Providers\Models\{ProviderCommissionEntry, ProviderCommissionStatus, ProviderProfile, ProviderTransfer};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminProviderFinanceTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): Admin
    {
        $this->seed();
        return Admin::create([
            'is_super_admin' => true,
            'is_active' => true,
            'name' => 'Finance Admin',
            'email' => 'finance-admin@example.test',
            'password' => 'StrongPassword123!',
            'locale' => 'ar',
            'role_id' => Role::where('code', 'admin')->value('id'),
        ]);
    }

    private function makeProvider(): ProviderProfile
    {
        $providerRole = Role::firstOrCreate(['code' => 'service_provider'], ['name' => 'Provider']);
        $user = User::create([
            'role_id' => $providerRole->id,
            'name' => 'Provider Contact',
            'email' => 'provider_fin_'.uniqid().'@example.test',
            'phone' => '055'.random_int(1000000, 9999999),
            'password' => 'StrongPass123!',
        ]);

        $provider = ProviderProfile::create([
            'user_id' => $user->id,
            'company_name' => 'Finance Test Provider',
            'is_approved' => 1,
        ]);

        $contractStatus = \App\Modules\Providers\Models\ProviderContractStatus::first() 
            ?? \App\Modules\Providers\Models\ProviderContractStatus::create(['code' => 'active', 'name' => 'Active']);

        $provider->contracts()->create([
            'reference' => 'CONT-TEST-01',
            'status_id' => $contractStatus->id,
            'service_commission_percent' => 15,
            'emergency_commission_percent' => 20,
            'starts_on' => now()->toDateString(),
        ]);

        return $provider;
    }

    public function test_admin_can_view_provider_wallets_and_5_kpis(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $response = $this->get(route('admin.providers.finance.index'));

        $response->assertOk()
            ->assertSee('محافظ المزودين')
            ->assertSee('إجمالي قيمة العمليات')
            ->assertSee('إجمالي العمولات')
            ->assertSee('المتبقي في محافظ المزودين')
            ->assertSee(route('admin.providers.transfers.index'))
            ->assertSee(route('admin.providers.commissions.index'));
    }

    public function test_admin_can_view_finance_page_in_english(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $response = $this->withSession(['locale' => 'en'])->get(route('admin.providers.finance.index'));

        $response->assertOk()
            ->assertSee('Provider wallets & balances')
            ->assertSee('Total orders value')
            ->assertSee('Total commissions')
            ->assertSee('Total bank transfers')
            ->assertSee('Remaining in provider wallets');
    }

    public function test_admin_can_filter_providers_with_remaining_balance(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $response = $this->get(route('admin.providers.finance.index', ['has_balance' => 1]));

        $response->assertOk();
    }

    public function test_admin_wallet_route_redirects_to_provider_wallets(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $response = $this->get(route('admin.finance.admin-wallet'));

        $response->assertRedirect(route('admin.providers.finance.index'));
    }

    public function test_admin_can_view_transfers_ledger(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $response = $this->get(route('admin.providers.transfers.index'));

        $response->assertOk()
            ->assertSee('تحويلات المزودين')
            ->assertSee('إجمالي مبالغ التحويلات')
            ->assertSee('عدد الحوالات')
            ->assertSee('تصدير إكسل');
    }

    public function test_admin_can_export_transfers_to_excel_with_totals(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $provider = $this->makeProvider();

        ProviderTransfer::create([
            'provider_profile_id' => $provider->id,
            'admin_id' => $admin->id,
            'amount' => 500.00,
            'transfer_date' => now()->toDateString(),
            'reference_number' => 'EXP-REF-777',
        ]);

        $response = $this->get(route('admin.providers.transfers.export'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $filePath = $response->getFile()->getPathname();
        $this->assertFileExists($filePath);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($filePath));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotEmpty($sheetXml);
        $this->assertStringContainsString('EXP-REF-777', $sheetXml);
        $this->assertStringContainsString('500.00', $sheetXml);
        $this->assertStringContainsString('rightToLeft="1"', $sheetXml);
        $this->assertStringContainsString('الإجمالي', $sheetXml);
        $zip->close();
    }

    public function test_admin_can_record_new_provider_transfer_with_receipt(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $this->actingAs($admin);

        $provider = $this->makeProvider();

        $file = UploadedFile::fake()->image('receipt.png', 300, 300);

        $response = $this->post(route('admin.providers.transfers.store'), [
            'provider_profile_id' => $provider->id,
            'amount' => 1250.50,
            'transfer_date' => now()->toDateString(),
            'reference_number' => 'REF-BANK-9988',
            'receipt_photo' => $file,
            'notes' => 'Payout for November orders',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $transfer = ProviderTransfer::where('reference_number', 'REF-BANK-9988')->firstOrFail();
        $this->assertEquals(1250.50, (float) $transfer->amount);
        $this->assertEquals($provider->id, $transfer->provider_profile_id);
        $this->assertNotNull($transfer->receipt_photo_path);
        Storage::disk('public')->assertExists($transfer->receipt_photo_path);
    }

    public function test_admin_can_delete_provider_transfer(): void
    {
        Storage::fake('public');

        $admin = $this->admin();
        $this->actingAs($admin);

        $provider = $this->makeProvider();

        $transfer = ProviderTransfer::create([
            'provider_profile_id' => $provider->id,
            'admin_id' => $admin->id,
            'amount' => 300.00,
            'transfer_date' => now()->toDateString(),
            'reference_number' => 'DEL-REF-001',
        ]);

        $response = $this->delete(route('admin.providers.transfers.destroy', $transfer->id));
        $response->assertRedirect();

        $this->assertDatabaseMissing('provider_transfers', ['id' => $transfer->id]);
    }

    public function test_admin_can_view_detailed_commissions_ledger(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $response = $this->get(route('admin.providers.commissions.index'));

        $response->assertOk()
            ->assertSee('عمولات المنصة')
            ->assertSee('تصدير إكسل')
            ->assertSee('السيولة')
            ->assertSee('حالة العمولة')
            ->assertSee('نوع الطلب');
    }

    public function test_admin_can_export_commissions_to_excel_with_totals_and_rtl(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $pendingStatus = ProviderCommissionStatus::where('code', CommissionStatusCode::Pending->value)->firstOrFail();
        $provider = $this->makeProvider();
        $contract = $provider->contracts()->firstOrFail();

        ProviderCommissionEntry::create([
            'provider_profile_id' => $provider->id,
            'provider_contract_id' => $contract->id,
            'status_id' => $pendingStatus->id,
            'gross_amount' => 450.00,
            'commission_percent_snapshot' => 10.00,
            'commission_amount' => 45.00,
            'calculated_at' => now(),
        ]);

        $response = $this->get(route('admin.providers.commissions.export'));

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $filePath = $response->getFile()->getPathname();
        $this->assertFileExists($filePath);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($filePath));
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotEmpty($sheetXml);
        $this->assertStringContainsString('rightToLeft="1"', $sheetXml);
        $this->assertStringContainsString('450.00', $sheetXml);
        $this->assertStringContainsString('45.00', $sheetXml);
        $this->assertStringContainsString('الإجمالي', $sheetXml);
        $zip->close();
    }

    public function test_admin_can_toggle_commission_status_between_pending_and_settled(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $pendingStatus = ProviderCommissionStatus::where('code', CommissionStatusCode::Pending->value)->firstOrFail();
        $settledStatus = ProviderCommissionStatus::where('code', CommissionStatusCode::Settled->value)->firstOrFail();

        $provider = $this->makeProvider();
        $contract = $provider->contracts()->firstOrFail();

        $entry = ProviderCommissionEntry::create([
            'provider_profile_id' => $provider->id,
            'provider_contract_id' => $contract->id,
            'status_id' => $pendingStatus->id,
            'gross_amount' => 500.00,
            'commission_percent_snapshot' => 15.00,
            'commission_amount' => 75.00,
            'calculated_at' => now(),
        ]);

        $this->assertSame($pendingStatus->id, $entry->status_id);

        // Toggle to settled
        $response = $this->post(route('admin.providers.commissions.toggle-status', $entry->id));
        $response->assertRedirect();

        $entry->refresh();
        $this->assertSame($settledStatus->id, $entry->status_id);
        $this->assertNotNull($entry->settled_at);

        // Toggle back to pending
        $response2 = $this->post(route('admin.providers.commissions.toggle-status', $entry->id));
        $response2->assertRedirect();

        $entry->refresh();
        $this->assertSame($pendingStatus->id, $entry->status_id);
        $this->assertNull($entry->settled_at);
    }
}
