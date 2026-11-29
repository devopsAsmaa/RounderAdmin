<?php

namespace Tests\Feature;

use App\Modules\Catalog\Models\Service;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Providers\Enums\CommissionStatusCode;
use App\Modules\Providers\Models\ProviderCommissionEntry;
use App\Modules\Providers\Models\ProviderCommissionStatus;
use App\Modules\Providers\Models\ProviderProfile;
use App\Modules\Providers\Models\ProviderTransfer;
use App\Modules\Providers\Services\ProviderRegistrationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ProviderFinanceTransfersTest extends TestCase
{
    use DatabaseTransactions;

    private function createProvider(): ProviderProfile
    {
        $this->seed();
        $service = Service::query()->where('is_active', true)->firstOrFail();
        $profile = app(ProviderRegistrationService::class)->register([
            'company_name' => 'شركة راوندر المالية ' . uniqid(),
            'trade_name' => 'راوندر فينانس',
            'provider_type' => 'شركة صيانة',
            'years_of_experience' => 4,
            'service_ids' => [$service->id],
            'phone' => '055' . random_int(1000000, 9999999),
            'password' => 'StrongPass123!',
        ]);

        $profile->update(['is_approved' => true, 'contract_accepted_at' => now()]);

        $contractStatus = \App\Modules\Providers\Models\ProviderContractStatus::first()
            ?? \App\Modules\Providers\Models\ProviderContractStatus::create(['code' => 'active', 'name' => 'Active']);

        $profile->contracts()->firstOrCreate([
            'provider_profile_id' => $profile->id,
        ], [
            'reference' => 'CONT-TEST-' . uniqid(),
            'status_id' => $contractStatus->id,
            'service_commission_percent' => 15,
            'emergency_commission_percent' => 20,
            'starts_on' => now()->toDateString(),
        ]);

        return $profile;
    }

    public function test_provider_can_view_finance_page_with_accurate_wallet_totals_and_transfers(): void
    {
        $profile = $this->createProvider();
        $user = $profile->user;
        $contract = $profile->contracts()->firstOrFail();

        $settledStatus = ProviderCommissionStatus::firstOrCreate(
            ['code' => CommissionStatusCode::Settled->value],
            ['name' => 'Settled']
        );
        $pendingStatus = ProviderCommissionStatus::firstOrCreate(
            ['code' => CommissionStatusCode::Pending->value],
            ['name' => 'Pending']
        );

        // Entry 1: 1000 gross, 150 commission (net = 850), settled
        ProviderCommissionEntry::create([
            'provider_profile_id' => $profile->id,
            'provider_contract_id' => $contract->id,
            'status_id' => $settledStatus->id,
            'gross_amount' => 1000.00,
            'commission_amount' => 150.00,
            'commission_percent_snapshot' => 15.00,
            'calculated_at' => now()->subDays(2),
        ]);

        // Entry 2: 500 gross, 75 commission (net = 425), pending
        ProviderCommissionEntry::create([
            'provider_profile_id' => $profile->id,
            'provider_contract_id' => $contract->id,
            'status_id' => $pendingStatus->id,
            'gross_amount' => 500.00,
            'commission_amount' => 75.00,
            'commission_percent_snapshot' => 15.00,
            'calculated_at' => now()->subDay(),
        ]);

        // Total Gross: 1500, Total Commission: 225, Net: 1275, Settled Commission: 150

        // Bank transfer 1: 500 SAR
        $transfer = ProviderTransfer::create([
            'provider_profile_id' => $profile->id,
            'amount' => 500.00,
            'reference_number' => 'TRF-TEST-888',
            'receipt_photo_path' => 'transfers/receipt_test.jpg',
            'transfer_date' => now()->toDateString(),
            'notes' => 'تحويل دفعة أسبوعية للمزود',
        ]);

        // Outstanding wallet balance: 1275 - 500 = 775

        $response = $this->actingAs($user, 'provider')->get('/provider/finance');

        $response->assertOk();
        $response->assertViewHas('totals', function ($totals) {
            return $totals['gross'] == 1500.00
                && $totals['commission'] == 225.00
                && $totals['net'] == 1275.00
                && $totals['transfers'] == 500.00
                && $totals['wallet_balance'] == 775.00
                && $totals['settled'] == 150.00
                && $totals['orders_count'] == 2
                && $totals['transfers_count'] == 1;
        });

        $response->assertSee('TRF-TEST-888');
        $response->assertSee('500.00');
        $response->assertSee('775.00');
        $response->assertSee('receiptModal-' . $transfer->id);
    }

    public function test_provider_can_access_dedicated_transfers_route_and_filter(): void
    {
        $profile = $this->createProvider();
        $user = $profile->user;

        $transferA = ProviderTransfer::create([
            'provider_profile_id' => $profile->id,
            'amount' => 300.00,
            'reference_number' => 'TRF-ALPHA-111',
            'transfer_date' => now()->toDateString(),
            'notes' => 'Alpha payout transfer',
        ]);

        $transferB = ProviderTransfer::create([
            'provider_profile_id' => $profile->id,
            'amount' => 450.00,
            'reference_number' => 'TRF-BETA-222',
            'transfer_date' => now()->subWeek()->toDateString(),
            'notes' => 'Beta payout transfer',
        ]);

        // Direct dedicated route /provider/finance/transfers
        $dedicatedResponse = $this->actingAs($user, 'provider')->get('/provider/finance/transfers');
        $dedicatedResponse->assertOk();
        $dedicatedResponse->assertViewHas('activeTab', 'transfers');
        $dedicatedResponse->assertSee('TRF-ALPHA-111');
        $dedicatedResponse->assertSee('TRF-BETA-222');

        // Filter by transfer reference search
        $filteredResponse = $this->actingAs($user, 'provider')->get('/provider/finance?tab=transfers&transfer_q=ALPHA');
        $filteredResponse->assertOk();
        $filteredResponse->assertSee('TRF-ALPHA-111');
        $filteredResponse->assertDontSee('TRF-BETA-222');
    }

    public function test_provider_can_view_commissions_tab_and_filter_by_status(): void
    {
        $profile = $this->createProvider();
        $user = $profile->user;
        $contract = $profile->contracts()->firstOrFail();

        $settledStatus = ProviderCommissionStatus::firstOrCreate(
            ['code' => CommissionStatusCode::Settled->value],
            ['name' => 'Settled']
        );
        $pendingStatus = ProviderCommissionStatus::firstOrCreate(
            ['code' => CommissionStatusCode::Pending->value],
            ['name' => 'Pending']
        );

        $settledEntry = ProviderCommissionEntry::create([
            'provider_profile_id' => $profile->id,
            'provider_contract_id' => $contract->id,
            'status_id' => $settledStatus->id,
            'gross_amount' => 900.00,
            'commission_amount' => 90.00,
            'commission_percent_snapshot' => 10.00,
            'calculated_at' => now()->subDays(3),
        ]);

        $pendingEntry = ProviderCommissionEntry::create([
            'provider_profile_id' => $profile->id,
            'provider_contract_id' => $contract->id,
            'status_id' => $pendingStatus->id,
            'gross_amount' => 400.00,
            'commission_amount' => 40.00,
            'commission_percent_snapshot' => 10.00,
            'calculated_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user, 'provider')->get('/provider/finance?tab=commissions&status=settled');

        $response->assertOk();
        $response->assertViewHas('activeTab', 'commissions');
        $response->assertSee('900.00');
        $response->assertDontSee('400.00');
    }

    public function test_provider_cannot_see_other_providers_transfers(): void
    {
        $profileA = $this->createProvider();
        $profileB = $this->createProvider();

        ProviderTransfer::create([
            'provider_profile_id' => $profileB->id,
            'amount' => 8888.00,
            'reference_number' => 'SECRET-TRF-999',
            'transfer_date' => now()->toDateString(),
            'notes' => 'Secret transfer to Provider B',
        ]);

        $response = $this->actingAs($profileA->user, 'provider')->get('/provider/finance');

        $response->assertOk();
        $response->assertDontSee('SECRET-TRF-999');
        $response->assertDontSee('8888.00');
        $response->assertDontSee('8,888.00');
    }

    public function test_provider_can_export_transfers_to_excel(): void
    {
        $profile = $this->createProvider();
        $user = $profile->user;

        ProviderTransfer::create([
            'provider_profile_id' => $profile->id,
            'amount' => 1250.00,
            'reference_number' => 'TRF-EXPORT-777',
            'transfer_date' => now()->toDateString(),
            'notes' => 'تحويل للتصدير',
        ]);

        $response = $this->actingAs($user, 'provider')->get('/provider/finance/export?tab=transfers');

        $response->assertOk();
        $this->assertEquals(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('content-type')
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));

        // English session export
        $responseEn = $this->actingAs($user, 'provider')->withSession(['locale' => 'en'])->get('/provider/finance/export?tab=transfers');
        $responseEn->assertOk();
        $this->assertStringContainsString('bank-transfers-', (string) $responseEn->headers->get('content-disposition'));
    }

    public function test_provider_can_export_commissions_to_excel(): void
    {
        $profile = $this->createProvider();
        $user = $profile->user;
        $contract = $profile->contracts()->firstOrFail();

        $settledStatus = ProviderCommissionStatus::firstOrCreate(
            ['code' => CommissionStatusCode::Settled->value],
            ['name' => 'Settled']
        );

        ProviderCommissionEntry::create([
            'provider_profile_id' => $profile->id,
            'provider_contract_id' => $contract->id,
            'status_id' => $settledStatus->id,
            'gross_amount' => 1500.00,
            'commission_amount' => 150.00,
            'commission_percent_snapshot' => 10.00,
            'calculated_at' => now(),
        ]);

        $response = $this->actingAs($user, 'provider')->get('/provider/finance/export?tab=commissions');

        $response->assertOk();
        $this->assertEquals(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('content-type')
        );
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));

        // English session export
        $responseEn = $this->actingAs($user, 'provider')->withSession(['locale' => 'en'])->get('/provider/finance/export?tab=commissions');
        $responseEn->assertOk();
        $this->assertStringContainsString('commissions-statement-', (string) $responseEn->headers->get('content-disposition'));
    }
}
