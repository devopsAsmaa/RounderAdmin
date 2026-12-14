<?php

namespace App\Modules\Providers\Services;

use App\Modules\Identity\Models\Admin;
use App\Modules\Providers\Enums\CommissionStatusCode;
use App\Modules\Providers\Models\{ProviderCommissionEntry, ProviderCommissionStatus, ProviderProfile, ProviderTransfer};
use App\Services\SimpleXlsxGenerator;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * خدمة إدارة حسابات ومحافظ وعمولات وتحويلات مزودي الخدمات ولوحة المنصة المالية.
 */
class AdminProviderFinanceService
{
    /**
     * جلب أرصدة ومحافظ مزودي الخدمات مع الإحصائيات العامة الخمس.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function balances(array $input = []): array
    {
        // إحصائيات عامة للمنصة ككل
        $totalGross = (float) ProviderCommissionEntry::query()->sum('gross_amount');
        $totalCommission = (float) ProviderCommissionEntry::query()->sum('commission_amount');
        $totalTransfers = (float) ProviderTransfer::query()->sum('amount');
        $totalNet = $totalGross - $totalCommission;
        $totalWalletsBalance = $totalNet - $totalTransfers;
        $totalOrders = (int) ProviderCommissionEntry::query()->count();

        $kpis = [
            'total_gross' => $totalGross,
            'total_commission' => $totalCommission,
            'total_net' => $totalNet,
            'total_transfers' => $totalTransfers,
            'total_wallets_balance' => $totalWalletsBalance,
            'total_orders' => $totalOrders,
        ];

        $providers = $this->balancesQuery($input)
            ->paginate((int) ($input['per_page'] ?? 20))
            ->withQueryString();

        // قائمة المزودين لمودال التحويل المالي السريع
        $allApprovedProviders = ProviderProfile::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'trade_name']);

        return compact('kpis', 'providers', 'allApprovedProviders', 'input');
    }

    /**
     * تصدير محافظ وأرصدة المزودين إلى ملف إكسل رسمي (.xlsx) يدعم RTL وعرض الأعمدة وسطر الإجمالي.
     *
     * @param array<string, mixed> $input
     * @return BinaryFileResponse
     */
    public function exportBalances(array $input = []): BinaryFileResponse
    {
        $providers = $this->balancesQuery($input)->get();

        $totalOrdersCount = 0;
        $totalGross = 0.0;
        $totalCommission = 0.0;
        $totalNet = 0.0;
        $totalTransfers = 0.0;
        $totalWalletBalance = 0.0;

        $columns = [
            ['title' => '#', 'width' => 10, 'align' => 'center'],
            ['title' => 'مزود الخدمة / الشركة', 'width' => 32, 'align' => 'right'],
            ['title' => 'مرجع العقد', 'width' => 20, 'align' => 'center'],
            ['title' => 'مسؤول التواصل', 'width' => 24, 'align' => 'right'],
            ['title' => 'رقم الهاتف', 'width' => 18, 'align' => 'center'],
            ['title' => 'البريد الإلكتروني', 'width' => 28, 'align' => 'center'],
            ['title' => 'عمولة الخدمات (%)', 'width' => 18, 'align' => 'center'],
            ['title' => 'عمولة الطوارئ (%)', 'width' => 18, 'align' => 'center'],
            ['title' => 'عدد الطلبات', 'width' => 14, 'align' => 'center'],
            ['title' => 'إجمالي الطلبات (ر.س)', 'width' => 22, 'align' => 'center', 'is_amount' => true],
            ['title' => 'إجمالي العمولات (ر.س)', 'width' => 22, 'align' => 'center', 'is_amount' => true],
            ['title' => 'الصافي بعد العمولات (ر.س)', 'width' => 24, 'align' => 'center', 'is_amount' => true],
            ['title' => 'التحويلات للمزود (ر.س)', 'width' => 22, 'align' => 'center', 'is_amount' => true],
            ['title' => 'المتبقي في المحفظة (ر.س)', 'width' => 24, 'align' => 'center', 'is_amount' => true],
        ];

        $rows = [];
        foreach ($providers as $row) {
            $ordersCount = (int) $row->orders_count;
            $gross = (float) $row->gross_total;
            $commission = (float) $row->commission_total;
            $net = (float) $row->net_total;
            $transfers = (float) $row->transfers_total;
            $walletBalance = (float) $row->wallet_balance;

            $totalOrdersCount += $ordersCount;
            $totalGross += $gross;
            $totalCommission += $commission;
            $totalNet += $net;
            $totalTransfers += $transfers;
            $totalWalletBalance += $walletBalance;

            $rows[] = [
                $row->provider_id,
                $row->company_name ?: ($row->trade_name ?: '—'),
                $row->contract_reference ?: '—',
                $row->contact_name ?: '—',
                $row->contact_phone ?: '—',
                $row->contact_email ?: '—',
                number_format((float) ($row->service_commission_percent ?? 0), 2, '.', '') . '%',
                number_format((float) ($row->emergency_commission_percent ?? 0), 2, '.', '') . '%',
                $ordersCount,
                number_format($gross, 2, '.', '') . ' ر.س',
                number_format($commission, 2, '.', '') . ' ر.س',
                number_format($net, 2, '.', '') . ' ر.س',
                number_format($transfers, 2, '.', '') . ' ر.س',
                number_format($walletBalance, 2, '.', '') . ' ر.س',
            ];
        }

        $totalRow = [
            'الإجمالي',
            'عدد المزودين: ' . $providers->count(),
            '',
            '',
            '',
            '',
            '',
            '',
            $totalOrdersCount,
            number_format($totalGross, 2, '.', '') . ' ر.س',
            number_format($totalCommission, 2, '.', '') . ' ر.س',
            number_format($totalNet, 2, '.', '') . ' ر.س',
            number_format($totalTransfers, 2, '.', '') . ' ر.س',
            number_format($totalWalletBalance, 2, '.', '') . ' ر.س',
        ];

        $filename = 'provider-wallets-' . date('Y-m-d') . '.xlsx';
        $generator = app(SimpleXlsxGenerator::class);

        return $generator->download(
            $filename,
            'محافظ المزودين',
            $columns,
            $rows,
            $totalRow
        );
    }

    /**
     * بناء استعلام محافظ المزودين المشترك بين شاشة العرض والتصدير.
     *
     * @param array<string, mixed> $input
     * @return Builder
     */
    private function balancesQuery(array $input = []): Builder
    {
        $commissionsAgg = DB::table('provider_commission_entries')
            ->selectRaw('provider_profile_id, COALESCE(SUM(gross_amount), 0) as gross_total, COALESCE(SUM(commission_amount), 0) as commission_total, COUNT(id) as orders_count')
            ->groupBy('provider_profile_id');

        $transfersAgg = DB::table('provider_transfers')
            ->selectRaw('provider_profile_id, COALESCE(SUM(amount), 0) as transfers_total')
            ->groupBy('provider_profile_id');

        $walletExpr = '(COALESCE(comm_agg.gross_total, 0) - COALESCE(comm_agg.commission_total, 0) - COALESCE(trans_agg.transfers_total, 0))';

        $query = ProviderProfile::query()
            ->join('users', 'provider_profiles.user_id', '=', 'users.id')
            ->leftJoinSub($commissionsAgg, 'comm_agg', function ($join) {
                $join->on('provider_profiles.id', '=', 'comm_agg.provider_profile_id');
            })
            ->leftJoinSub($transfersAgg, 'trans_agg', function ($join) {
                $join->on('provider_profiles.id', '=', 'trans_agg.provider_profile_id');
            })
            ->leftJoin('provider_contracts', function ($join) {
                $join->on('provider_profiles.id', '=', 'provider_contracts.provider_profile_id')
                    ->whereRaw('provider_contracts.id = (SELECT MAX(pc2.id) FROM provider_contracts as pc2 WHERE pc2.provider_profile_id = provider_profiles.id)');
            })
            ->select([
                'provider_profiles.id as provider_id',
                'provider_profiles.company_name',
                'provider_profiles.trade_name',
                'provider_profiles.is_approved',
                'users.id as user_id',
                'users.name as contact_name',
                'users.phone as contact_phone',
                'users.email as contact_email',
                'provider_contracts.service_commission_percent',
                'provider_contracts.emergency_commission_percent',
                'provider_contracts.reference as contract_reference',
            ])
            ->selectRaw('COALESCE(comm_agg.gross_total, 0) as gross_total')
            ->selectRaw('COALESCE(comm_agg.commission_total, 0) as commission_total')
            ->selectRaw('(COALESCE(comm_agg.gross_total, 0) - COALESCE(comm_agg.commission_total, 0)) as net_total')
            ->selectRaw('COALESCE(trans_agg.transfers_total, 0) as transfers_total')
            ->selectRaw("{$walletExpr} as wallet_balance")
            ->selectRaw('COALESCE(comm_agg.orders_count, 0) as orders_count');

        if (!empty($input['q'])) {
            $term = trim((string) $input['q']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('provider_profiles.company_name', 'like', "%{$term}%")
                    ->orWhere('provider_profiles.trade_name', 'like', "%{$term}%")
                    ->orWhere('users.name', 'like', "%{$term}%")
                    ->orWhere('users.phone', 'like', "%{$term}%")
                    ->orWhere('users.email', 'like', "%{$term}%");
            });
        }

        if (!empty($input['has_balance'])) {
            $query->whereRaw("{$walletExpr} > 0");
        }

        return $query->orderByDesc(DB::raw($walletExpr))
            ->orderByDesc(DB::raw('COALESCE(comm_agg.gross_total, 0)'));
    }

    /**
     * بيانات محفظة الأدمن والمركز المالي للمنصة.
     *
     * @return array<string, mixed>
     */
    public function adminWallet(): array
    {
        $totalGross = (float) ProviderCommissionEntry::query()->sum('gross_amount');
        $totalCommission = (float) ProviderCommissionEntry::query()->sum('commission_amount');
        $totalTransfers = (float) ProviderTransfer::query()->sum('amount');
        $providersNet = $totalGross - $totalCommission;
        $remainingHolding = $providersNet - $totalTransfers;
        $platformRetainedLiquidity = $totalGross - $totalTransfers;

        $kpis = [
            'total_admin_commissions' => $totalCommission,
            'total_orders_volume' => $totalGross,
            'total_transfers_to_providers' => $totalTransfers,
            'providers_remaining_due' => $remainingHolding,
            'platform_net_retained' => $platformRetainedLiquidity,
            'orders_count' => (int) ProviderCommissionEntry::query()->count(),
            'transfers_count' => (int) ProviderTransfer::query()->count(),
            'active_providers_count' => (int) ProviderProfile::query()->where('is_approved', 1)->count(),
        ];

        $recentTransfers = ProviderTransfer::query()
            ->with(['providerProfile.user', 'admin'])
            ->latest('transfer_date')
            ->latest('id')
            ->take(8)
            ->get();

        $recentOrders = ProviderCommissionEntry::query()
            ->with(['providerProfile', 'booking.service.translations', 'emergencyRequest.emergencyType.translations'])
            ->latest('calculated_at')
            ->latest('id')
            ->take(8)
            ->get();

        return compact('kpis', 'recentTransfers', 'recentOrders');
    }

    /**
     * جلب سجل التحويلات المالية المنفذة للمزودين مع الفلاتر والبحث.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function transfers(array $input = []): array
    {
        $query = ProviderTransfer::query()->with(['providerProfile.user', 'admin']);

        if (!empty($input['provider_id'])) {
            $query->where('provider_profile_id', (int) $input['provider_id']);
        }

        if (!empty($input['date_from'])) {
            $query->where('transfer_date', '>=', $input['date_from']);
        }

        if (!empty($input['date_to'])) {
            $query->where('transfer_date', '<=', $input['date_to']);
        }

        if (!empty($input['q'])) {
            $term = trim($input['q']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('reference_number', 'like', "%{$term}%")
                    ->orWhere('notes', 'like', "%{$term}%")
                    ->orWhereHas('providerProfile', fn (Builder $pp) => $pp->where('company_name', 'like', "%{$term}%"));
            });
        }

        $totalsQuery = clone $query;
        $filteredTotals = [
            'amount' => (float) (clone $totalsQuery)->sum('amount'),
            'count' => (int) (clone $totalsQuery)->count(),
        ];

        $transfers = $query->latest('transfer_date')
            ->latest('id')
            ->paginate((int) ($input['per_page'] ?? 20))
            ->withQueryString();

        $providersList = ProviderProfile::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'trade_name']);

        return compact('transfers', 'filteredTotals', 'providersList', 'input');
    }

    /**
     * تصدير سجل التحويلات المالية للمزودين إلى ملف إكسل رسمي (.xlsx) يدعم RTL وعرض الأعمدة وسطر الإجمالي.
     *
     * @param array<string, mixed> $input
     * @return BinaryFileResponse
     */
    public function exportTransfers(array $input = []): BinaryFileResponse
    {
        $query = ProviderTransfer::query()->with(['providerProfile.user', 'admin']);

        if (!empty($input['provider_id'])) {
            $query->where('provider_profile_id', (int) $input['provider_id']);
        }

        if (!empty($input['date_from'])) {
            $query->where('transfer_date', '>=', $input['date_from']);
        }

        if (!empty($input['date_to'])) {
            $query->where('transfer_date', '<=', $input['date_to']);
        }

        if (!empty($input['q'])) {
            $term = trim($input['q']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('reference_number', 'like', "%{$term}%")
                    ->orWhere('notes', 'like', "%{$term}%")
                    ->orWhereHas('providerProfile', fn (Builder $pp) => $pp->where('company_name', 'like', "%{$term}%"));
            });
        }

        $transfers = $query->latest('transfer_date')->latest('id')->get();
        $totalAmount = (float) $transfers->sum('amount');
        $transfersCount = $transfers->count();

        $columns = [
            ['title' => '#', 'width' => 10, 'align' => 'center'],
            ['title' => 'مزود الخدمة', 'width' => 35, 'align' => 'right'],
            ['title' => 'رقم الهاتف', 'width' => 18, 'align' => 'center'],
            ['title' => 'المبلغ المحول (ر.س)', 'width' => 22, 'align' => 'center', 'is_amount' => true],
            ['title' => 'رقم الحوالة / المرجع', 'width' => 22, 'align' => 'center'],
            ['title' => 'تاريخ التحويل', 'width' => 18, 'align' => 'center'],
            ['title' => 'مدخل التحويل', 'width' => 22, 'align' => 'center'],
            ['title' => 'تاريخ التسجيل', 'width' => 22, 'align' => 'center'],
            ['title' => 'ملاحظات', 'width' => 30, 'align' => 'right'],
        ];

        $rows = [];
        foreach ($transfers as $t) {
            $rows[] = [
                $t->id,
                $t->providerProfile?->company_name ?: ($t->providerProfile?->trade_name ?: '—'),
                $t->providerProfile?->user?->phone ?: '—',
                number_format($t->amount, 2, '.', '') . ' ر.س',
                $t->reference_number ?: '—',
                $t->transfer_date?->format('Y-m-d') ?? '—',
                $t->admin?->name ?: 'System',
                $t->created_at?->format('Y-m-d H:i') ?? '—',
                $t->notes ?: '',
            ];
        }

        $totalRow = [
            'الإجمالي',
            'عدد الحوالات: ' . $transfersCount,
            '',
            number_format($totalAmount, 2, '.', '') . ' ر.س',
            '',
            '',
            '',
            '',
            '',
        ];

        $filename = 'provider-transfers-' . date('Y-m-d') . '.xlsx';
        $generator = app(SimpleXlsxGenerator::class);

        return $generator->download(
            $filename,
            'تحويلات المزودين',
            $columns,
            $rows,
            $totalRow
        );
    }

    /**
     * تسجيل تحويل مالي جديد لمزود خدمة مع رفع صورة الإشعار البنكي.
     *
     * @param array<string, mixed> $data
     * @param Admin|null $actor
     * @param UploadedFile|null $file
     * @return ProviderTransfer
     */
    public function storeTransfer(array $data, ?Admin $actor = null, ?UploadedFile $file = null): ProviderTransfer
    {
        $receiptPath = null;
        if ($file && $file->isValid()) {
            $receiptPath = $file->store('transfers', 'public');
        }

        return ProviderTransfer::create([
            'provider_profile_id' => (int) $data['provider_profile_id'],
            'admin_id' => $actor?->id,
            'amount' => (float) $data['amount'],
            'reference_number' => !empty($data['reference_number']) ? trim((string) $data['reference_number']) : null,
            'receipt_photo_path' => $receiptPath,
            'transfer_date' => $data['transfer_date'] ?? now()->toDateString(),
            'notes' => !empty($data['notes']) ? trim((string) $data['notes']) : null,
        ]);
    }

    /**
     * حذف قيد تحويل مالي مع حذف ملف الإيصال.
     *
     * @param int $id
     * @return bool
     */
    public function destroyTransfer(int $id): bool
    {
        $transfer = ProviderTransfer::findOrFail($id);

        if (!empty($transfer->receipt_photo_path)) {
            Storage::disk('public')->delete($transfer->receipt_photo_path);
        }

        return (bool) $transfer->delete();
    }

    /**
     * بناء استعلام قيود العمولات مع تطبيق كافة الفلاتر والبحث.
     *
     * @param array<string, mixed> $input
     * @return Builder
     */
    protected function buildCommissionsQuery(array $input): Builder
    {
        $query = ProviderCommissionEntry::query()->with([
            'providerProfile.user',
            'status',
            'booking.service.translations',
            'emergencyRequest.emergencyType.translations',
        ]);

        if (!empty($input['provider_id'])) {
            $query->where('provider_profile_id', (int) $input['provider_id']);
        }

        if (!empty($input['status']) && $input['status'] !== 'all') {
            $query->whereHas('status', fn (Builder $q) => $q->where('code', $input['status']));
        }

        if (!empty($input['type'])) {
            if ($input['type'] === 'booking') {
                $query->whereNotNull('booking_id');
            } elseif ($input['type'] === 'emergency') {
                $query->whereNotNull('emergency_request_id');
            }
        }

        if (!empty($input['date_from'])) {
            $query->where('calculated_at', '>=', $input['date_from'] . ' 00:00:00');
        }

        if (!empty($input['date_to'])) {
            $query->where('calculated_at', '<=', $input['date_to'] . ' 23:59:59');
        }

        if (!empty($input['q'])) {
            $term = trim($input['q']);
            $query->where(function (Builder $q) use ($term) {
                if (is_numeric($term)) {
                    $q->where('booking_id', (int) $term)
                        ->orWhere('id', (int) $term);
                }
                $q->orWhereHas('emergencyRequest', fn (Builder $er) => $er->where('reference', 'like', "%{$term}%"))
                    ->orWhereHas('providerProfile', fn (Builder $pp) => $pp->where('company_name', 'like', "%{$term}%"));
            });
        }

        return $query;
    }

    /**
     * جلب سجل العمولات التفصيلي الشامل مع الفلاتر والبحث وحساب الرصيد المحفظي المباشر.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function commissions(array $input = []): array
    {
        $query = $this->buildCommissionsQuery($input);

        $totalsQuery = clone $query;
        $filteredTotals = [
            'gross' => (float) (clone $totalsQuery)->sum('gross_amount'),
            'commission' => (float) (clone $totalsQuery)->sum('commission_amount'),
            'count' => (int) (clone $totalsQuery)->count(),
        ];

        $entries = $query->latest('calculated_at')
            ->latest('id')
            ->paginate((int) ($input['per_page'] ?? 25))
            ->withQueryString();

        $providersList = ProviderProfile::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'trade_name']);

        $statusesList = ProviderCommissionStatus::query()->get();

        // حساب ملخص المحفظة المالية المباشر حالياً (للمنصة ككل أو للمزود المحدد)
        if (!empty($input['provider_id'])) {
            $selectedProvider = ProviderProfile::query()->with('user')->find((int) $input['provider_id']);
            $providerGross = (float) ProviderCommissionEntry::query()->where('provider_profile_id', (int) $input['provider_id'])->sum('gross_amount');
            $providerComm = (float) ProviderCommissionEntry::query()->where('provider_profile_id', (int) $input['provider_id'])->sum('commission_amount');
            $providerTransfers = (float) ProviderTransfer::query()->where('provider_profile_id', (int) $input['provider_id'])->sum('amount');
            $providerWalletBalance = ($providerGross - $providerComm) - $providerTransfers;

            $walletSummary = [
                'mode' => 'provider',
                'provider_name' => $selectedProvider?->company_name ?: ($selectedProvider?->trade_name ?: 'المزود #' . $input['provider_id']),
                'current_wallet_balance' => $providerWalletBalance,
                'total_commissions' => $providerComm,
                'total_gross' => $providerGross,
                'total_transfers' => $providerTransfers,
            ];
        } else {
            $totalGross = (float) ProviderCommissionEntry::query()->sum('gross_amount');
            $totalCommission = (float) ProviderCommissionEntry::query()->sum('commission_amount');
            $settledCommission = (float) ProviderCommissionEntry::query()->whereHas('status', fn ($q) => $q->where('code', CommissionStatusCode::Settled->value))->sum('commission_amount');
            $pendingCommission = (float) ProviderCommissionEntry::query()->whereHas('status', fn ($q) => $q->where('code', CommissionStatusCode::Pending->value))->sum('commission_amount');
            $totalTransfers = (float) ProviderTransfer::query()->sum('amount');
            $providersRemainingDue = ($totalGross - $totalCommission) - $totalTransfers;
            $platformLiquidity = $totalGross - $totalTransfers;

            $walletSummary = [
                'mode' => 'platform',
                'platform_liquidity' => $platformLiquidity,
                'total_commission' => $totalCommission,
                'settled_commission' => $settledCommission,
                'pending_commission' => $pendingCommission,
                'providers_remaining_due' => $providersRemainingDue,
                'total_transfers' => $totalTransfers,
            ];
        }

        return compact('entries', 'filteredTotals', 'providersList', 'statusesList', 'walletSummary', 'input');
    }

    /**
     * تصدير سجل العمولات التفصيلي الشامل إلى ملف إكسل رسمي (.xlsx) يدعم RTL وسطر الإجمالي.
     *
     * @param array<string, mixed> $input
     * @return BinaryFileResponse
     */
    public function exportCommissions(array $input = []): BinaryFileResponse
    {
        $locale = app()->getLocale();
        $entries = $this->buildCommissionsQuery($input)
            ->latest('calculated_at')
            ->latest('id')
            ->get();

        $totalCount = $entries->count();
        $totalGross = (float) $entries->sum('gross_amount');
        $totalCommission = (float) $entries->sum('commission_amount');

        $columns = [
            ['title' => '#', 'width' => 8, 'align' => 'center'],
            ['title' => 'مزود الخدمة', 'width' => 30, 'align' => 'right'],
            ['title' => 'رقم الهاتف', 'width' => 18, 'align' => 'center'],
            ['title' => 'نوع الطلب', 'width' => 18, 'align' => 'center'],
            ['title' => 'الطلب المرتبط', 'width' => 18, 'align' => 'center'],
            ['title' => 'الخدمة / التفاصيل', 'width' => 25, 'align' => 'right'],
            ['title' => 'قيمة الطلب (ر.س)', 'width' => 20, 'align' => 'center', 'is_amount' => true],
            ['title' => 'نسبة العمولة', 'width' => 14, 'align' => 'center'],
            ['title' => 'مبلغ العمولة (ر.س)', 'width' => 20, 'align' => 'center', 'is_amount' => true],
            ['title' => 'حالة العمولة', 'width' => 18, 'align' => 'center'],
            ['title' => 'تاريخ الاحتساب', 'width' => 22, 'align' => 'center'],
            ['title' => 'تاريخ السداد', 'width' => 22, 'align' => 'center'],
        ];

        $rows = [];
        foreach ($entries as $e) {
            $isBooking = !empty($e->booking_id);
            $isEmergency = !empty($e->emergency_request_id);

            $serviceName = $e->booking?->service?->translations?->firstWhere('locale', $locale)?->name
                ?? ($e->booking?->service?->code ?? ($e->emergencyRequest?->emergencyType?->translations?->firstWhere('locale', $locale)?->name ?? ($e->emergencyRequest?->reference ?? '—')));

            $statusText = match ($e->status?->code) {
                'settled' => 'تم استلام العمولة',
                'pending' => 'معلقة',
                'reversed' => 'ملغاة / مسترجعة',
                default => $e->status?->code ?? '—',
            };

            $typeText = $isBooking ? 'طلب خدمة عادي' : ($isEmergency ? 'بلاغ طوارئ' : '—');
            $refText = $isBooking ? ('#' . $e->booking_id) : ($e->emergencyRequest?->reference ?: '—');
            $rateText = $e->commission_percent_snapshot ? (rtrim(rtrim((string) $e->commission_percent_snapshot, '0'), '.') . '%') : '—';

            $rows[] = [
                '#' . $e->id,
                $e->providerProfile?->company_name ?: ($e->providerProfile?->trade_name ?: '—'),
                $e->providerProfile?->user?->phone ?: '—',
                $typeText,
                $refText,
                $serviceName,
                number_format((float) $e->gross_amount, 2, '.', '') . ' ر.س',
                $rateText,
                number_format((float) $e->commission_amount, 2, '.', '') . ' ر.س',
                $statusText,
                $e->calculated_at ? date('Y-m-d H:i', strtotime($e->calculated_at)) : '—',
                $e->settled_at ? date('Y-m-d H:i', strtotime($e->settled_at)) : '—',
            ];
        }

        $totalRow = [
            'الإجمالي',
            'عدد العمليات: ' . $totalCount,
            '',
            '',
            '',
            '',
            number_format($totalGross, 2, '.', '') . ' ر.س',
            '',
            number_format($totalCommission, 2, '.', '') . ' ر.س',
            '',
            '',
            '',
        ];

        $filename = 'platform-commissions-' . date('Y-m-d') . '.xlsx';
        $generator = app(SimpleXlsxGenerator::class);

        return $generator->download(
            $filename,
            'عمولات المنصة',
            $columns,
            $rows,
            $totalRow
        );
    }

    /**
     * تغيير حالة عمولة فردية بين معلقة ومسددة.
     *
     * @param int $id
     * @return ProviderCommissionEntry
     */
    public function toggleStatus(int $id): ProviderCommissionEntry
    {
        $entry = ProviderCommissionEntry::query()->with('status')->findOrFail($id);

        $pendingStatus = ProviderCommissionStatus::query()->firstWhere('code', CommissionStatusCode::Pending->value);
        $settledStatus = ProviderCommissionStatus::query()->firstWhere('code', CommissionStatusCode::Settled->value);

        if ($entry->status?->code === CommissionStatusCode::Settled->value) {
            $entry->update([
                'status_id' => $pendingStatus?->id,
                'settled_at' => null,
            ]);
        } else {
            $entry->update([
                'status_id' => $settledStatus?->id,
                'settled_at' => now(),
            ]);
        }

        return $entry->fresh(['status']);
    }
}
