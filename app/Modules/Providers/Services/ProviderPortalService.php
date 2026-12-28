<?php

namespace App\Modules\Providers\Services;

use App\Core\AdminActor;
use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Enums\Operation as BookingOperation;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingProviderAssignment;
use App\Modules\Bookings\Models\BookingRating;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Bookings\Models\BookingStatusHistory;
use App\Modules\Bookings\Services\AdminServiceOrderAdminService;
use App\Modules\Catalog\Models\Service;
use App\Modules\Catalog\Models\ServiceCategory;
use App\Modules\Catalog\Models\SubService;
use App\Modules\Catalog\Models\SubServicePrice;
use App\Modules\Properties\Models\Home;
use App\Modules\Emergencies\Models\EmergencyProviderAssignment;
use App\Modules\Identity\Enums\RoleCode;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ProviderAccountService;
use App\Modules\Properties\Models\City;
use App\Modules\Properties\Models\Region;
use App\Modules\Properties\Models\ResidentHome;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderCommissionEntry;
use App\Modules\Providers\Models\ProviderContract;
use App\Modules\Providers\Models\ProviderContractStatus;
use App\Modules\Providers\Models\ProviderProfile;
use App\Modules\Providers\Models\ProviderTransfer;
use App\Modules\Settings\Models\CompanySetting;
use App\Services\RichTextSanitizer;
use App\Services\SimpleXlsxGenerator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use App\Modules\Emergencies\Models\EmergencyRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProviderPortalService
{
    public const PERMISSIONS = [
        'dashboard.view',
        'orders.view',
        'orders.create',
        'orders.manage',
        'prices.view',
        'prices.manage',
        'emergencies.view',
        'users.manage',
        'finance.view',
        'ratings.view',
        'profile.manage',
        'contract.view',
    ];

    public function __construct(
        private readonly ProviderAccountService $accounts,
        private readonly AdminServiceOrderAdminService $orderAdmin,
    ) {
    }

    public function profileFor(User $user): ?ProviderProfile
    {
        return $user->provider_profile_id
            ? ProviderProfile::query()->find($user->provider_profile_id)
            : ProviderProfile::query()->where('user_id', $user->id)->first();
    }

    public function authenticateProvider(string $login, string $password): User
    {
        $login = trim($login);
        $key = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'phone';

        if ($key === 'phone') {
            $login = \App\Core\Support\SaudiPhone::normalize($login);
        }

        $user = User::query()->where($key, $login)
            ->whereHas('role', fn ($query) => $query->where('code', RoleCode::Provider->value))
            ->first();

        if (!$user || !$this->profileFor($user) ||
            !\Illuminate\Support\Facades\Auth::guard('provider')->attempt(['id' => $user->id, 'password' => $password])) {
            \Illuminate\Support\Facades\Auth::guard('provider')->logout();
            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        return $user;
    }

    public function acceptContract(ProviderProfile $profile): void
    {
        if (!$profile->is_approved) {
            throw ValidationException::withMessages(['contract' => __('Your provider application is still awaiting admin approval.')]);
        }

        $contract = $profile->contracts()->with('status')->latest('id')->first();
        if (!$contract || $contract->status?->code !== ContractStatusCode::Active->value
            || ($contract->ends_on && $contract->ends_on->lt(today()))) {
            throw ValidationException::withMessages(['contract' => __('The provider contract is not ready for acceptance.')]);
        }

        if (blank($contract->terms)) {
            $this->ensureContractTerms($contract, $profile);
        }

        $profile->update(['contract_accepted_at' => now()]);
    }

    public function ensureContractTerms(ProviderContract $contract, ProviderProfile $profile): string
    {
        if (!blank($contract->terms)) {
            return app(RichTextSanitizer::class)->clean($contract->terms);
        }

        $companySettings = CompanySetting::current();
        $generatedTerms = view('admin.providers.partials.contract-template-content', [
            'provider' => $profile,
            'contract' => $contract,
            'companySettings' => $companySettings,
        ])->render();

        if ($contract->reference && str_contains($generatedTerms, 'يُصدر تلقائياً عند الحفظ')) {
            $generatedTerms = str_replace('يُصدر تلقائياً عند الحفظ', e($contract->reference), $generatedTerms);
        }

        $cleanTerms = app(RichTextSanitizer::class)->clean($generatedTerms);

        $contract->update(['terms' => $cleanTerms]);

        return $cleanTerms;
    }

    public function contractFor(ProviderProfile $profile): ?ProviderContract
    {
        return $profile->contracts()->with('status')->latest('id')->first();
    }

    public function financialAccount(ProviderProfile $profile, array $filters = []): array
    {
        // 1. Single aggregate query for commission entries (Gross, Platform Commission, Orders Count, Settled)
        $entriesAggregates = DB::table('provider_commission_entries as pce')
            ->leftJoin('provider_commission_statuses as pcs', 'pcs.id', '=', 'pce.status_id')
            ->where('pce.provider_profile_id', $profile->id)
            ->selectRaw('
                COALESCE(SUM(pce.gross_amount), 0) as total_gross,
                COALESCE(SUM(pce.commission_amount), 0) as total_commission,
                COUNT(pce.id) as orders_count,
                COALESCE(SUM(CASE WHEN pcs.code = "settled" THEN pce.commission_amount ELSE 0 END), 0) as total_settled
            ')
            ->first();

        $gross = (float) ($entriesAggregates->total_gross ?? 0);
        $commission = (float) ($entriesAggregates->total_commission ?? 0);
        $settled = (float) ($entriesAggregates->total_settled ?? 0);
        $ordersCount = (int) ($entriesAggregates->orders_count ?? 0);
        $net = $gross - $commission;

        // 2. Single aggregate query for provider transfers (Transfers Total, Transfers Count)
        $transfersAggregates = DB::table('provider_transfers')
            ->where('provider_profile_id', $profile->id)
            ->selectRaw('
                COALESCE(SUM(amount), 0) as total_transfers,
                COUNT(id) as transfers_count
            ')
            ->first();

        $transfersTotal = (float) ($transfersAggregates->total_transfers ?? 0);
        $transfersCount = (int) ($transfersAggregates->transfers_count ?? 0);
        $walletBalance = $net - $transfersTotal;

        // 3. Active Tab determination
        $activeTab = $filters['tab'] ?? null;
        if (!in_array($activeTab, ['transfers', 'commissions'], true)) {
            if (isset($filters['entries_page']) || !empty($filters['status']) || !empty($filters['entry_q']) || !empty($filters['entry_date_from']) || !empty($filters['entry_date_to'])) {
                $activeTab = 'commissions';
            } elseif (isset($filters['transfers_page']) || !empty($filters['transfer_q']) || !empty($filters['transfer_date_from']) || !empty($filters['transfer_date_to'])) {
                $activeTab = 'transfers';
            } else {
                $activeTab = 'transfers';
            }
        }

        // 4. On-demand / Lazy evaluation of the active tab for maximum database performance
        if ($activeTab === 'transfers') {
            $transfersQuery = $profile->transfers();

            if (!empty($filters['transfer_q'])) {
                $tq = trim((string) $filters['transfer_q']);
                $transfersQuery->where(function (Builder $query) use ($tq) {
                    $query->where('reference_number', 'like', "%{$tq}%")
                        ->orWhere('notes', 'like', "%{$tq}%")
                        ->orWhere('amount', 'like', "%{$tq}%");
                });
            } elseif (!empty($filters['q'])) {
                $q = trim((string) $filters['q']);
                $transfersQuery->where(function (Builder $query) use ($q) {
                    $query->where('reference_number', 'like', "%{$q}%")
                        ->orWhere('notes', 'like', "%{$q}%")
                        ->orWhere('amount', 'like', "%{$q}%");
                });
            }

            $transferDateFrom = $filters['transfer_date_from'] ?? $filters['date_from'] ?? null;
            if (!empty($transferDateFrom)) {
                $transfersQuery->whereDate('transfer_date', '>=', $transferDateFrom);
            }

            $transferDateTo = $filters['transfer_date_to'] ?? $filters['date_to'] ?? null;
            if (!empty($transferDateTo)) {
                $transfersQuery->whereDate('transfer_date', '<=', $transferDateTo);
            }

            // Single query for filtered transfers aggregate
            $filteredAggregates = (clone $transfersQuery)
                ->reorder()
                ->toBase()
                ->selectRaw('COALESCE(SUM(amount), 0) as total, COUNT(id) as count')
                ->first();

            $filteredTransfersTotal = (float) ($filteredAggregates->total ?? 0);
            $filteredTransfersCount = (int) ($filteredAggregates->count ?? 0);

            $transfers = $transfersQuery
                ->with('admin:id,name')
                ->latest('transfer_date')
                ->latest('id')
                ->paginate(15, ['*'], 'transfers_page')
                ->withQueryString();

            // Inactive tab receives an empty LengthAwarePaginator to avoid unnecessary queries
            $entries = new \Illuminate\Pagination\LengthAwarePaginator(
                [],
                $ordersCount,
                15,
                1,
                ['path' => request()->url(), 'pageName' => 'entries_page']
            );
            $filteredEntriesGross = $gross;
            $filteredEntriesCommission = $commission;
            $filteredEntriesNet = $net;
            $filteredEntriesCount = $ordersCount;
        } else {
            $entriesQuery = $profile->providerCommissionEntries();

            if (!empty($filters['entry_q'])) {
                $eq = trim((string) $filters['entry_q']);
                $entriesQuery->where(function (Builder $query) use ($eq) {
                    $query->where('booking_id', 'like', "%{$eq}%")
                        ->orWhereHas('emergencyRequest', fn (Builder $er) => $er->where('reference', 'like', "%{$eq}%"))
                        ->orWhereHas('booking.service.translations', fn (Builder $st) => $st->where('name', 'like', "%{$eq}%"));
                });
            } elseif (!empty($filters['q'])) {
                $q = trim((string) $filters['q']);
                $entriesQuery->where(function (Builder $query) use ($q) {
                    $query->where('booking_id', 'like', "%{$q}%")
                        ->orWhereHas('emergencyRequest', fn (Builder $er) => $er->where('reference', 'like', "%{$q}%"))
                        ->orWhereHas('booking.service.translations', fn (Builder $st) => $st->where('name', 'like', "%{$q}%"));
                });
            }

            if (!empty($filters['status'])) {
                $entriesQuery->whereHas('status', fn (Builder $query) => $query->where('code', $filters['status']));
            }

            $entryDateFrom = $filters['entry_date_from'] ?? $filters['date_from'] ?? null;
            if (!empty($entryDateFrom)) {
                $entriesQuery->whereDate('calculated_at', '>=', $entryDateFrom);
            }

            $entryDateTo = $filters['entry_date_to'] ?? $filters['date_to'] ?? null;
            if (!empty($entryDateTo)) {
                $entriesQuery->whereDate('calculated_at', '<=', $entryDateTo);
            }

            // Single query for filtered entries aggregates
            $filteredAggregates = (clone $entriesQuery)
                ->reorder()
                ->toBase()
                ->selectRaw('COALESCE(SUM(gross_amount), 0) as gross, COALESCE(SUM(commission_amount), 0) as commission, COUNT(id) as count')
                ->first();

            $filteredEntriesGross = (float) ($filteredAggregates->gross ?? 0);
            $filteredEntriesCommission = (float) ($filteredAggregates->commission ?? 0);
            $filteredEntriesNet = $filteredEntriesGross - $filteredEntriesCommission;
            $filteredEntriesCount = (int) ($filteredAggregates->count ?? 0);

            $entries = $entriesQuery->with([
                'status',
                'booking.service.translations',
                'emergencyRequest.emergencyType.translations',
            ])
            ->latest('calculated_at')
            ->latest('id')
            ->paginate(15, ['*'], 'entries_page')->withQueryString();

            // Inactive tab receives an empty LengthAwarePaginator to avoid unnecessary queries
            $transfers = new \Illuminate\Pagination\LengthAwarePaginator(
                [],
                $transfersCount,
                15,
                1,
                ['path' => request()->url(), 'pageName' => 'transfers_page']
            );
            $filteredTransfersTotal = $transfersTotal;
            $filteredTransfersCount = $transfersCount;
        }

        return [
            'profile' => $profile,
            'totals' => [
                'gross' => $gross,
                'commission' => $commission,
                'net' => $net,
                'transfers' => $transfersTotal,
                'wallet_balance' => $walletBalance,
                'settled' => $settled,
                'orders_count' => $ordersCount,
                'transfers_count' => $transfersCount,
            ],
            'transfers' => $transfers,
            'filteredTransfers' => [
                'total' => $filteredTransfersTotal,
                'count' => $filteredTransfersCount,
            ],
            'entries' => $entries,
            'filteredEntries' => [
                'gross' => $filteredEntriesGross,
                'commission' => $filteredEntriesCommission,
                'net' => $filteredEntriesNet,
                'count' => $filteredEntriesCount,
            ],
            'filters' => $filters,
            'activeTab' => $activeTab,
        ];
    }

    /**
     * تصدير سجل التحويلات البنكية للمزود إلى ملف Excel (.xlsx) يدعم RTL والتنسيق الرسمي.
     *
     * @param ProviderProfile $profile
     * @param array<string, mixed> $filters
     * @return BinaryFileResponse
     */
    public function exportTransfers(ProviderProfile $profile, array $filters = []): BinaryFileResponse
    {
        $query = $profile->transfers()->with('admin');

        $transferQ = $filters['transfer_q'] ?? ($filters['q'] ?? null);
        if (!empty($transferQ)) {
            $tq = trim((string) $transferQ);
            $query->where(function (Builder $q) use ($tq) {
                $q->where('reference_number', 'like', "%{$tq}%")
                    ->orWhere('notes', 'like', "%{$tq}%");
            });
        }

        $transferDateFrom = $filters['transfer_date_from'] ?? ($filters['date_from'] ?? null);
        if (!empty($transferDateFrom)) {
            $query->whereDate('transfer_date', '>=', $transferDateFrom);
        }

        $transferDateTo = $filters['transfer_date_to'] ?? ($filters['date_to'] ?? null);
        if (!empty($transferDateTo)) {
            $query->whereDate('transfer_date', '<=', $transferDateTo);
        }

        $transfers = $query->latest('transfer_date')->latest('id')->get();
        $totalAmount = (float) $transfers->sum('amount');
        $transfersCount = $transfers->count();

        $isAr = app()->getLocale() === 'ar';

        $columns = [
            ['title' => '#', 'width' => 10, 'align' => 'center'],
            ['title' => $isAr ? 'المبلغ المحول (ر.س)' : 'Transferred amount (SAR)', 'width' => 24, 'align' => 'center', 'is_amount' => true],
            ['title' => $isAr ? 'رقم الحوالة / المرجع' : 'Reference number', 'width' => 24, 'align' => 'center'],
            ['title' => $isAr ? 'تاريخ التحويل' : 'Transfer date', 'width' => 18, 'align' => 'center'],
            ['title' => $isAr ? 'ملاحظات / بيان التحويل' : 'Notes / Description', 'width' => 35, 'align' => $isAr ? 'right' : 'left'],
            ['title' => $isAr ? 'تاريخ التسجيل' : 'Recorded at', 'width' => 20, 'align' => 'center'],
        ];

        $curr = $isAr ? ' ر.س' : ' SAR';
        $rows = [];
        foreach ($transfers as $t) {
            $rows[] = [
                $t->id,
                number_format($t->amount, 2, '.', '') . $curr,
                $t->reference_number ?: '—',
                $t->transfer_date?->format('Y-m-d') ?? '—',
                $t->notes ?: '—',
                $t->created_at?->format('Y-m-d H:i') ?? '—',
            ];
        }

        $totalRow = [
            $isAr ? 'الإجمالي' : 'Total',
            number_format($totalAmount, 2, '.', '') . $curr,
            ($isAr ? 'عدد الحوالات: ' : 'Transfers count: ') . $transfersCount,
            '',
            '',
            '',
        ];

        $filename = $isAr
            ? ('سجل_التحويلات_البنكية_' . date('Y-m-d') . '.xlsx')
            : ('bank-transfers-' . date('Y-m-d') . '.xlsx');
        $sheetName = $isAr ? 'سجل التحويلات البنكية' : 'Bank transfers ledger';
        $fallback = 'transfers-' . date('Y-m-d') . '.xlsx';
        $generator = app(SimpleXlsxGenerator::class);

        return $generator->download(
            $filename,
            $sheetName,
            $columns,
            $rows,
            $totalRow,
            $fallback
        );
    }

    /**
     * تصدير كشف حساب الطلبات والعمولات للمزود إلى ملف Excel (.xlsx) يدعم RTL والتنسيق الرسمي.
     *
     * @param ProviderProfile $profile
     * @param array<string, mixed> $filters
     * @return BinaryFileResponse
     */
    public function exportCommissions(ProviderProfile $profile, array $filters = []): BinaryFileResponse
    {
        $locale = app()->getLocale();
        $query = $profile->providerCommissionEntries()->with([
            'status',
            'booking.service.translations',
            'emergencyRequest.emergencyType.translations',
        ]);

        $entryQ = $filters['entry_q'] ?? ($filters['q'] ?? null);
        if (!empty($entryQ)) {
            $eq = trim((string) $entryQ);
            $query->where(function (Builder $q) use ($eq) {
                $q->where('booking_id', 'like', "%{$eq}%")
                    ->orWhereHas('emergencyRequest', fn (Builder $er) => $er->where('reference', 'like', "%{$eq}%"))
                    ->orWhereHas('booking.service.translations', fn (Builder $st) => $st->where('name', 'like', "%{$eq}%"));
            });
        }

        if (!empty($filters['status'])) {
            $query->whereHas('status', fn (Builder $q) => $q->where('code', $filters['status']));
        }

        $entryDateFrom = $filters['entry_date_from'] ?? ($filters['date_from'] ?? null);
        if (!empty($entryDateFrom)) {
            $query->whereDate('calculated_at', '>=', $entryDateFrom);
        }

        $entryDateTo = $filters['entry_date_to'] ?? ($filters['date_to'] ?? null);
        if (!empty($entryDateTo)) {
            $query->whereDate('calculated_at', '<=', $entryDateTo);
        }

        $entries = $query->latest('calculated_at')->latest('id')->get();
        $totalGross = (float) $entries->sum('gross_amount');
        $totalCommission = (float) $entries->sum('commission_amount');
        $totalNet = $totalGross - $totalCommission;
        $totalCount = $entries->count();

        $isAr = app()->getLocale() === 'ar';

        $columns = [
            ['title' => '#', 'width' => 10, 'align' => 'center'],
            ['title' => $isAr ? 'نوع الطلب' : 'Request type', 'width' => 20, 'align' => 'center'],
            ['title' => $isAr ? 'رقم الطلب / المرجع' : 'Order reference', 'width' => 20, 'align' => 'center'],
            ['title' => $isAr ? 'الخدمة / الطلب' : 'Service / Request', 'width' => 30, 'align' => $isAr ? 'right' : 'left'],
            ['title' => $isAr ? 'قيمة الطلب (ر.س)' : 'Order amount (SAR)', 'width' => 22, 'align' => 'center', 'is_amount' => true],
            ['title' => $isAr ? 'نسبة العمولة' : 'Commission %', 'width' => 16, 'align' => 'center'],
            ['title' => $isAr ? 'عمولة المنصة (ر.س)' : 'Platform commission (SAR)', 'width' => 24, 'align' => 'center', 'is_amount' => true],
            ['title' => $isAr ? 'صافي أرباحك (ر.س)' : 'Net provider amount (SAR)', 'width' => 24, 'align' => 'center', 'is_amount' => true],
            ['title' => $isAr ? 'حالة العمولة' : 'Status', 'width' => 16, 'align' => 'center'],
            ['title' => $isAr ? 'تاريخ الاحتساب' : 'Calculation date', 'width' => 20, 'align' => 'center'],
        ];

        $curr = $isAr ? ' ر.س' : ' SAR';
        $rows = [];
        foreach ($entries as $e) {
            $isBooking = !empty($e->booking_id);
            if ($isAr) {
                $typeText = $isBooking ? 'طلب خدمة عادي' : 'بلاغ طوارئ';
            } else {
                $typeText = $isBooking ? 'Regular Service Order' : 'Emergency Incident';
            }
            $refText = $isBooking ? ('#' . $e->booking_id) : ($e->emergencyRequest?->reference ?: '—');

            $serviceName = $e->booking?->service?->translations?->firstWhere('locale', $locale)?->name
                ?? ($e->booking?->service?->code ?? ($e->emergencyRequest?->emergencyType?->translations?->firstWhere('locale', $locale)?->name ?? ($e->emergencyRequest?->reference ?? '—')));

            $rateText = $e->commission_percent_snapshot ? (rtrim(rtrim((string) $e->commission_percent_snapshot, '0'), '.') . '%') : '—';
            $net = (float) $e->gross_amount - (float) $e->commission_amount;

            if ($isAr) {
                $statusText = match ($e->status?->code) {
                    'settled' => 'مسددة',
                    'reversed' => 'ملغاة / مسترجعة',
                    default => 'معلقة',
                };
            } else {
                $statusText = match ($e->status?->code) {
                    'settled' => 'Settled',
                    'reversed' => 'Reversed',
                    default => 'Pending',
                };
            }

            $rows[] = [
                '#' . $e->id,
                $typeText,
                $refText,
                $serviceName,
                number_format((float) $e->gross_amount, 2, '.', '') . $curr,
                $rateText,
                number_format((float) $e->commission_amount, 2, '.', '') . $curr,
                number_format($net, 2, '.', '') . $curr,
                $statusText,
                $e->calculated_at ? date('Y-m-d H:i', strtotime($e->calculated_at)) : '—',
            ];
        }

        $totalRow = [
            $isAr ? 'الإجمالي' : 'Total',
            ($isAr ? 'عدد العمليات: ' : 'Orders count: ') . $totalCount,
            '',
            '',
            number_format($totalGross, 2, '.', '') . $curr,
            '',
            number_format($totalCommission, 2, '.', '') . $curr,
            number_format($totalNet, 2, '.', '') . $curr,
            '',
            '',
        ];

        $filename = $isAr
            ? ('كشف_حساب_الطلبات_والعمولات_' . date('Y-m-d') . '.xlsx')
            : ('commissions-statement-' . date('Y-m-d') . '.xlsx');
        $sheetName = $isAr ? 'كشف حساب الطلبات والعمولات' : 'Commissions and orders statement';
        $fallback = 'commissions-statement-' . date('Y-m-d') . '.xlsx';
        $generator = app(SimpleXlsxGenerator::class);

        return $generator->download(
            $filename,
            $sheetName,
            $columns,
            $rows,
            $totalRow,
            $fallback
        );
    }

    public function ratings(ProviderProfile $profile): array
    {
        $ratings = BookingRating::query()
            ->whereHas('booking', fn (Builder $query) => $query
                ->where('service_provider_id', $profile->id)
                ->orWhereHas('assignment', fn (Builder $assignment) => $assignment->where('provider_profile_id', $profile->id)))
            ->with(['resident', 'booking.service.translations'])
            ->latest('id');

        return [
            'averageScore' => (float) (clone $ratings)->avg('score'),
            'ratingsCount' => (clone $ratings)->count(),
            'ratings' => $ratings->paginate(20)->withQueryString(),
        ];
    }

    public function profileSettings(ProviderProfile $profile): array
    {
        $profile->loadMissing(['user', 'contracts.status']);
        $services = $profile->services()->with('translations')->orderBy('services.code')->get();
        $availableServices = Service::query()->where('is_active', true)
            ->whereNotIn('id', $services->modelKeys())
            ->with('translations')->orderBy('code')->get();
        $serviceCategories = ServiceCategory::with([
            'translations',
            'services' => fn ($query) => $query->where('is_active', true)->with('translations')->orderBy('code'),
        ])->where('is_active', true)->orderBy('id')->get();

        $contract = $this->contractFor($profile);
        $terms = $contract && $contract->terms ? app(\App\Services\RichTextSanitizer::class)->clean($contract->terms) : null;

        $ordersByService = Booking::query()
            ->whereIn('service_id', $services->modelKeys())
            ->where(fn (Builder $query) => $query->where('service_provider_id', $profile->id)
                ->orWhereHas('assignment', fn (Builder $assignment) => $assignment->where('provider_profile_id', $profile->id)))
            ->whereHas('status', fn (Builder $status) => $status->whereIn('code', [
                BookingStatusCode::Pending->value,
                BookingStatusCode::Confirmed->value,
                BookingStatusCode::InProgress->value,
            ]))
            ->select('service_id')->distinct()->pluck('service_id')->mapWithKeys(fn ($id) => [$id => true]);

        return compact('profile', 'services', 'availableServices', 'serviceCategories', 'contract', 'terms', 'ordersByService');
    }

    public function updateProfile(ProviderProfile $profile, array $input): void
    {
        DB::transaction(function () use ($profile, $input) {
            // 1. تحديث بيانات المستخدم (الاسم، الجوال، الإيميل، اللغة، وكلمة المرور إن أُدخلت)
            $this->accounts->updateContact($profile->user_id, $input);

            // 2. تحديث بيانات المنشأة والممثل النظامي
            $profile->update([
                'company_name' => $input['company_name'],
                'trade_name' => $input['trade_name'] ?? null,
                'provider_type' => $input['provider_type'] ?? null,
                'years_of_experience' => $input['years_of_experience'] ?? null,
                'commercial_registration' => $input['commercial_registration'] ?? null,
                'legal_representative' => $input['legal_representative'] ?? null,
                'legal_representative_id' => $input['legal_representative_id'] ?? null,
            ]);

            // 3. حفظ المستندات الرسمية المرفوعة
            app(ProviderDocumentService::class)->save($profile, $input);

            // 4. تحديث ومزامنة الخدمات مع الحفاظ على الخدمات المرتبطة بطلبات نشطة
            if (array_key_exists('service_ids', $input) || !empty($input['_service_ids_submitted'])) {
                $requestedServices = collect($input['service_ids'] ?? [])->map(fn ($id) => (int) $id)->all();

                $lockedServices = Booking::query()
                    ->where(fn (Builder $query) => $query->where('service_provider_id', $profile->id)
                        ->orWhereHas('assignment', fn (Builder $assignment) => $assignment->where('provider_profile_id', $profile->id)))
                    ->whereHas('status', fn (Builder $status) => $status->whereIn('code', [
                        BookingStatusCode::Pending->value,
                        BookingStatusCode::Confirmed->value,
                        BookingStatusCode::InProgress->value,
                    ]))
                    ->distinct()
                    ->pluck('service_id')
                    ->all();

                $finalServices = array_values(array_unique(array_merge($requestedServices, $lockedServices)));
                $profile->services()->sync($finalServices);
            }

            // 5. قبول العقد إذا قام المزود بالتأشير على الموافقة ولم يكن معتمداً بعد
            if (!empty($input['accept_contract']) && !$profile->contract_accepted_at && $profile->is_approved) {
                $this->acceptContract($profile);
            }
        });
    }

    public function addService(ProviderProfile $profile, int $serviceId): void
    {
        $service = Service::query()->whereKey($serviceId)->where('is_active', true)->firstOrFail();
        if ($profile->services()->whereKey($service->id)->exists()) {
            throw ValidationException::withMessages(['service_id' => __('This service is already linked to your provider profile.')]);
        }

        $profile->services()->attach($service->id);
    }

    public function removeService(ProviderProfile $profile, int $serviceId): void
    {
        abort_unless($profile->services()->whereKey($serviceId)->exists(), 404);
        $hasOrders = Booking::query()->where('service_id', $serviceId)
            ->where(fn (Builder $query) => $query->where('service_provider_id', $profile->id)
                ->orWhereHas('assignment', fn (Builder $assignment) => $assignment->where('provider_profile_id', $profile->id)))
            ->whereHas('status', fn (Builder $status) => $status->whereIn('code', [
                BookingStatusCode::Pending->value,
                BookingStatusCode::Confirmed->value,
                BookingStatusCode::InProgress->value,
            ]))
            ->exists();
        if ($hasOrders) {
            throw ValidationException::withMessages(['service_id' => __('A service with an active order cannot be removed.')]);
        }

        $profile->services()->detach($serviceId);
    }

    public function isOwner(User $user, ProviderProfile $profile): bool
    {
        return (int) $profile->user_id === (int) $user->id;
    }

    public function allows(User $user, ProviderProfile $profile, string $permission): bool
    {
        if ($this->isOwner($user, $profile)) {
            return true;
        }

        $permissions = $user->permissions ?? [];

        return in_array($permission, $permissions, true);
    }

    public function dashboard(ProviderProfile $profile): array
    {
        $orders = $this->providerOrders($profile);
        $services = $profile->services()->where('services.is_active', true)
            ->with('translations')->orderBy('services.code')->get();
        $emergencies = $this->emergencyAssignments($profile)->latest('emergency_provider_assignments.assigned_at')->limit(5)->get();

        $visibleBookingStatuses = BookingStatus::query()
            ->where('show_in_provider_portal', true)
            ->with('translations')
            ->orderBy('id')
            ->get()
            ->map(function (BookingStatus $st) use ($orders) {
                $st->provider_orders_count = (clone $orders)->where('booking_status_id', $st->id)->count();
                return $st;
            });

        return [
            'profile' => $profile,
            'ordersCount' => (clone $orders)->count(),
            'pendingCount' => (clone $orders)->whereHas('status', fn (Builder $query) => $query->where('code', BookingStatusCode::Pending->value))->count(),
            'activeCount' => (clone $orders)->whereHas('status', fn (Builder $query) => $query->whereIn('code', [BookingStatusCode::Confirmed->value, BookingStatusCode::InProgress->value]))->count(),
            'completedCount' => (clone $orders)->whereHas('status', fn (Builder $query) => $query->where('code', BookingStatusCode::Completed->value))->count(),
            'visibleBookingStatuses' => $visibleBookingStatuses,
            'orders' => $this->ordersQuery($profile)->latest('bookings.created_at')->limit(8)->get(),
            'services' => $services,
            'emergencies' => $emergencies,
        ];
    }

    public function emergencies(ProviderProfile $profile): array
    {
        $visibleStatuses = EmergencyRequestStatus::query()
            ->where('show_in_provider_portal', true)
            ->with('translations')
            ->orderBy('id')
            ->get();

        $selectedStatus = request()->query('status');
        $selectedPaymentStatus = request()->query('payment_status');
        $query = $this->emergencyAssignments($profile);
        if ($selectedStatus && $visibleStatuses->contains('code', $selectedStatus)) {
            $query->whereHas('emergencyRequest.status', fn (Builder $q) => $q->where('code', $selectedStatus));
        }
        if (in_array($selectedPaymentStatus, ['paid', 'unpaid'], true)) {
            $query->whereHas('emergencyRequest', fn (Builder $q) => $q->filterPaymentStatus($selectedPaymentStatus));
        } else {
            $selectedPaymentStatus = null;
        }

        return [
            'emergencies' => $query
                ->latest('emergency_provider_assignments.assigned_at')
                ->paginate(20)->withQueryString(),
            'visibleStatuses' => $visibleStatuses,
            'selectedStatus' => $selectedStatus,
            'selectedPaymentStatus' => $selectedPaymentStatus,
        ];
    }

    public function priceForm(ProviderProfile $profile, ?int $priceId = null): array
    {
        $serviceIds = $profile->services()->where('services.is_active', true)->select('services.id');
        $services = $profile->services()->where('services.is_active', true)
            ->with('translations')->orderBy('services.code')->get();
        $subServices = SubService::query()->whereIn('service_id', $serviceIds)
            ->where('is_active', true)->with(['translations', 'service.translations'])
            ->orderBy('sort_order')->orderBy('id')->get();
        $regions = Region::query()->available()->with([
            'translations',
            'cities' => fn ($query) => $query->where('is_active', true)->with('translations')->orderBy('id'),
        ])->orderBy('id')->get();
        $price = null;

        if ($priceId !== null) {
            $price = $profile->prices()->whereKey($priceId)
                ->where('approval_status', SubServicePrice::APPROVAL_REJECTED)
                ->with(['cities', 'subService'])->firstOrFail();
        }

        return compact('services', 'subServices', 'regions', 'price');
    }

    public function createPrice(ProviderProfile $profile, array $input): SubServicePrice
    {
        return $this->saveProviderPrice($profile, $input);
    }

    public function resubmitPrice(ProviderProfile $profile, int $priceId, array $input): SubServicePrice
    {
        return $this->saveProviderPrice($profile, $input, $priceId);
    }

    public function orders(ProviderProfile $profile): array
    {
        $visibleStatuses = BookingStatus::query()
            ->where('show_in_provider_portal', true)
            ->with('translations')
            ->orderBy('id')
            ->get();

        $selectedStatus = request()->query('status');
        $query = $this->ordersQuery($profile);
        if ($selectedStatus && $visibleStatuses->contains('code', $selectedStatus)) {
            $query->where('booking_statuses.code', $selectedStatus);
        }

        $technicians = User::query()->where('provider_profile_id', $profile->id)
            ->where('is_technician', true)
            ->whereHas('role', fn ($q) => $q->where('code', RoleCode::Provider->value))
            ->orderBy('name')
            ->get(['users.id', 'users.name']);

        return [
            'orders' => $query->latest('bookings.created_at')->paginate(20)->withQueryString(),
            'visibleStatuses' => $visibleStatuses,
            'selectedStatus' => $selectedStatus,
            'technicians' => $technicians,
        ];
    }

    public function showOrder(ProviderProfile $profile, int $bookingId): array
    {
        $booking = $this->providerOrders($profile)->with([
            'resident', 'residentHome', 'home.city.translations', 'service.translations', 'subService.translations', 'technician',
            'status.translations', 'assignment.providerContract', 'bookingMedia',
            'bookingStatusHistory' => fn ($q) => $q->whereHas('status', fn (Builder $sq) => $sq->where('show_in_provider_portal', true))->with('status.translations'),
        ])->whereKey($bookingId)->firstOrFail();

        $availableNextStatuses = $this->visibleNextStatuses($booking->status->code);
        $technicians = $this->eligibleTechnicians($profile, $booking->service_id, $booking->sub_service_id)
            ->orderBy('name')->get(['users.id', 'users.name']);

        return compact('booking', 'availableNextStatuses', 'technicians');
    }

    public function orderForm(ProviderProfile $profile): array
    {
        $memberships = ResidentHome::query()
            ->join('users', 'resident_homes.user_id', '=', 'users.id')
            ->join('roles', 'users.role_id', '=', 'roles.id')
            ->join('homes', 'resident_homes.home_id', '=', 'homes.id')
            ->join('cities', 'homes.city_id', '=', 'cities.id')
            ->leftJoin('regions', 'cities.region_id', '=', 'regions.id')
            ->where('roles.code', RoleCode::Resident->value)
            ->select(
                'resident_homes.id',
                'resident_homes.unit_label',
                'users.name as resident_name',
                'homes.name as home_name',
                'homes.city_id',
                'regions.code as region_code',
            )
            ->orderBy('users.name')->get();

        $serviceIds = $profile->services()->where('services.is_active', true)->select('services.id');
        $services = $profile->services()->where('services.is_active', true)
            ->with('translations')->orderBy('services.code')->get();
        $subServices = SubService::query()->whereIn('service_id', $serviceIds)
            ->where('is_active', true)->with('translations')
            ->orderBy('sort_order')->orderBy('id')->get();
        $pricesByCity = [];
        foreach ($memberships->unique('city_id') as $membership) {
            foreach ($subServices as $subService) {
                $catalogPrice = $membership->region_code === 'eastern'
                    ? $subService->price_eastern
                    : $subService->price_qassim_madinah_kharj;
                if ($catalogPrice !== null) {
                    $pricesByCity[$membership->city_id][$subService->id] = (float) $catalogPrice;
                }
            }
        }
        if ($subServices->isNotEmpty()) {
            $prices = SubServicePrice::query()
                ->where('provider_profile_id', $profile->id)
                ->whereIn('sub_service_id', $subServices->modelKeys())
                ->where('is_active', true)
                ->where('approval_status', SubServicePrice::APPROVAL_APPROVED)
                ->with('cities:id')->get();
            foreach ($prices as $price) {
                foreach ($price->cities as $city) {
                    $pricesByCity[$city->id][$price->sub_service_id] = (float) $price->price;
                }
            }
        }

        return compact('memberships', 'services', 'subServices', 'pricesByCity');
    }

    public function createOrder(ProviderProfile $profile, User $actor, array $input): Booking
    {
        return DB::transaction(function () use ($profile, $actor, $input) {
            $membership = ResidentHome::query()->whereKey($input['resident_home_id'])
                ->whereHas('user.role', fn (Builder $query) => $query->where('code', RoleCode::Resident->value))
                ->lockForUpdate()->first();
            if (!$membership) {
                throw ValidationException::withMessages(['resident_home_id' => __('Select a valid resident unit.')]);
            }

            $service = $profile->services()->where('services.id', $input['service_id'])
                ->where('services.is_active', true)->lockForUpdate()->first();
            if (!$service) {
                throw ValidationException::withMessages(['service_id' => __('Choose an active service offered by your company.')]);
            }

            $subService = null;
            $subServicePrice = null;
            $catalogPrice = null;
            if (!empty($input['sub_service_id'])) {
                $subService = SubService::query()->whereKey($input['sub_service_id'])
                    ->where('service_id', $service->id)->where('is_active', true)->first();
                if (!$subService) {
                    throw ValidationException::withMessages(['sub_service_id' => __('Choose an active sub service for the selected service.')]);
                }

                $city = Home::query()->with('city.region')->whereKey($membership->home_id)->firstOrFail()->city;
                $subServicePrice = SubServicePrice::query()
                    ->where('provider_profile_id', $profile->id)
                    ->where('sub_service_id', $subService->id)
                    ->where('is_active', true)
                    ->where('approval_status', SubServicePrice::APPROVAL_APPROVED)
                    ->whereHas('cities', fn (Builder $query) => $query->where('cities.id', $city->id))
                    ->lockForUpdate()->first();
                $catalogPrice = $city->region?->code === 'eastern'
                    ? $subService->price_eastern
                    : $subService->price_qassim_madinah_kharj;
            } elseif (SubService::query()->where('service_id', $service->id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['sub_service_id' => __('Choose a sub service.')]);
            }

            $contract = $this->activeContract($profile);
            if (!$contract) {
                throw ValidationException::withMessages(['service_id' => __('An active provider contract is required to create service orders.')]);
            }

            $pending = BookingStatus::query()->where('code', BookingStatusCode::Pending->value)->firstOrFail();
            $booking = Booking::query()->create([
                'resident_id' => $membership->user_id,
                'resident_home_id' => $membership->id,
                'home_id' => $membership->home_id,
                'service_id' => $service->id,
                'sub_service_id' => $subService?->id,
                'sub_service_price_id' => $subServicePrice?->id,
                'provider_id' => $profile->user_id,
                'service_provider_id' => $profile->id,
                'booking_status_id' => $pending->id,
                'scheduled_at' => $input['scheduled_at'],
                'total_amount' => $subServicePrice?->price ?? $catalogPrice ?? $service->base_price,
                'notes' => $input['notes'] ?? null,
            ]);

            BookingProviderAssignment::query()->create([
                'booking_id' => $booking->id,
                'provider_profile_id' => $profile->id,
                'provider_contract_id' => $contract->id,
                ...AdminActor::attributes($actor, 'assigned_by'),
                'assigned_at' => now(),
                'provider_note' => $input['notes'] ?? null,
            ]);

            BookingStatusHistory::query()->create([
                'booking_id' => $booking->id,
                'booking_status_id' => $pending->id,
                ...AdminActor::attributes($actor, 'changed_by'),
                'note' => __('Created by service provider.'),
                'created_at' => now(),
            ]);

            DB::afterCommit(fn () => event(new \App\Modules\Bookings\Events\BookingsChanged(BookingOperation::AdminOrderCreationStoreService, $actor->id)));

            return $booking;
        });
    }

    public function transitionOrder(ProviderProfile $profile, User $actor, int $bookingId, array $input): string
    {
        $booking = $this->providerOrders($profile)->with('status')->whereKey($bookingId)->firstOrFail();
        $from = $booking->status->code;
        $to = $input['status'];
        $allowed = $this->visibleNextStatuses($from)->pluck('code')->all();

        if (!in_array($to, $allowed, true)) {
            throw ValidationException::withMessages(['status' => __('This order cannot be moved to the selected status.')]);
        }

        $statusId = BookingStatus::query()
            ->where('code', $to)
            ->where('show_in_provider_portal', true)
            ->value('id');
        if (!$statusId) {
            throw ValidationException::withMessages(['status' => __('The requested order status is not configured.')]);
        }

        if (array_key_exists('technician_id', $input)) {
            $techId = (!empty($input['technician_id']) && $input['technician_id'] !== 'unassign') ? (int) $input['technician_id'] : null;
            $this->assignTechnician($profile, $bookingId, $techId);
        }

        return $this->orderAdmin->update([
            'booking_status_id' => $statusId,
            'provider_profile_id' => $profile->id,
            'technician_id' => array_key_exists('technician_id', $input) ? (!empty($input['technician_id']) && $input['technician_id'] !== 'unassign' ? (int) $input['technician_id'] : null) : $booking->technician_id,
            'gross_amount' => $input['gross_amount'] ?? null,
            'note' => $input['note'] ?? null,
        ], $actor, $bookingId);
    }

    /**
     * تحديث جماعي لحالة أو مندوب لعدة طلبات خدمة لمزود الخدمة.
     */
    public function bulkUpdateOrders(ProviderProfile $profile, User $actor, array $input): string
    {
        $orderIds = $input['order_ids'] ?? [];
        if (empty($orderIds) || !is_array($orderIds)) {
            throw ValidationException::withMessages(['order_ids' => __('Select at least one order.')]);
        }

        $orders = $this->providerOrders($profile)
            ->with(['status', 'assignment.providerContract'])
            ->whereIn('bookings.id', $orderIds)
            ->get();

        if ($orders->isEmpty()) {
            throw ValidationException::withMessages(['order_ids' => __('No valid orders selected.')]);
        }

        $targetStatusCode = !empty($input['status']) && $input['status'] !== 'no_change' ? $input['status'] : null;
        $hasTechnician = array_key_exists('technician_id', $input) && $input['technician_id'] !== '' && $input['technician_id'] !== null && $input['technician_id'] !== 'no_change';
        $techId = $hasTechnician ? ($input['technician_id'] === 'unassign' ? null : (int) $input['technician_id']) : null;
        $note = $input['note'] ?? null;

        if (!$targetStatusCode && !$hasTechnician) {
            throw ValidationException::withMessages(['bulk' => __('Select a status or a technician to update.')]);
        }

        $targetStatus = null;
        if ($targetStatusCode) {
            $targetStatus = BookingStatus::query()
                ->where('code', $targetStatusCode)
                ->where('show_in_provider_portal', true)
                ->first();
            if (!$targetStatus) {
                throw ValidationException::withMessages(['status' => __('The requested order status is not configured.')]);
            }
        }

        DB::transaction(function () use ($orders, $profile, $actor, $targetStatus, $hasTechnician, $techId, $note, $input) {
            foreach ($orders as $booking) {
                if ($hasTechnician && $techId !== null) {
                    $booking->loadMissing('payments.status');
                    if ($booking->paymentState() !== 'paid') {
                        throw ValidationException::withMessages([
                            'technician_id' => __('Cannot assign a provider or technician to an unpaid order.'),
                        ]);
                    }
                }
                if ($hasTechnician) {
                    $previousTechId = $booking->technician_id ? (int) $booking->technician_id : null;
                    if ($techId === null) {
                        $booking->update(['technician_id' => null]);
                    } else {
                        $isEligible = $this->eligibleTechnicians($profile, $booking->service_id, $booking->sub_service_id)
                            ->where('users.id', $techId)->exists();
                        if ($isEligible) {
                            $booking->update(['technician_id' => $techId]);
                            if ($previousTechId !== (int) $techId) {
                                $bookingId = (int) $booking->id;
                                $assignedTechId = (int) $techId;
                                DB::afterCommit(function () use ($bookingId, $assignedTechId): void {
                                    $freshBooking = Booking::query()->find($bookingId);
                                    if ($freshBooking) {
                                        app(\App\Modules\Notifications\Services\TechnicianNotificationService::class)
                                            ->notifyBookingAssigned($freshBooking, $assignedTechId);
                                        app(\App\Modules\Notifications\Services\ResidentNotificationService::class)
                                            ->notifyTechnicianAssigned($freshBooking, $assignedTechId);
                                    }
                                });
                            }
                        }
                    }
                }

                if ($targetStatus && (int) $booking->booking_status_id !== (int) $targetStatus->id) {
                    $this->orderAdmin->update([
                        'booking_status_id' => $targetStatus->id,
                        'provider_profile_id' => $profile->id,
                        'technician_id' => $hasTechnician ? $techId : $booking->technician_id,
                        'gross_amount' => $input['gross_amount'] ?? $booking->total_amount,
                        'note' => $note,
                    ], $actor, $booking->id);
                }
            }
        });

        return __('Selected orders updated successfully.');
    }

    /**
     * إرجاع الحالات التالية المتاحة والظاهرة لمزود الخدمة حسب ترتيب دورة حياة الطلب.
     */
    public function visibleNextStatuses(string $currentCode): \Illuminate\Support\Collection
    {
        $sequence = [
            BookingStatusCode::Pending->value,
            BookingStatusCode::Confirmed->value,
            BookingStatusCode::InProgress->value,
            BookingStatusCode::Completed->value,
        ];

        $currentIndex = array_search($currentCode, $sequence, true);
        if ($currentIndex === false || $currentIndex >= count($sequence) - 1) {
            return collect();
        }

        $nextCodes = array_slice($sequence, $currentIndex + 1);

        $statusesByCode = BookingStatus::query()
            ->whereIn('code', $nextCodes)
            ->where('show_in_provider_portal', true)
            ->with('translations')
            ->get()
            ->keyBy('code');

        return collect($nextCodes)
            ->map(fn (string $code) => $statusesByCode->get($code))
            ->filter()
            ->values();
    }

    public function prices(ProviderProfile $profile): array
    {
        $prices = $profile->prices()->with([
            'subService.translations',
            'subService.service.translations',
            'region.translations',
            'cities.translations',
        ])->latest('id')->paginate(25)->withQueryString();

        return compact('prices');
    }

    private function saveProviderPrice(ProviderProfile $profile, array $input, ?int $priceId = null): SubServicePrice
    {
        return DB::transaction(function () use ($profile, $input, $priceId) {
            ProviderProfile::query()->whereKey($profile->id)->lockForUpdate()->firstOrFail();

            if (!$profile->services()->whereKey($input['service_id'])->where('services.is_active', true)->exists()) {
                throw ValidationException::withMessages(['service_id' => __('Choose an active service offered by your company.')]);
            }

            $subService = SubService::query()->whereKey($input['sub_service_id'])
                ->where('service_id', $input['service_id'])->where('is_active', true)->first();
            if (!$subService) {
                throw ValidationException::withMessages(['sub_service_id' => __('Choose an active sub service for the selected service.')]);
            }

            $region = Region::query()->available()->whereKey($input['region_id'])->first();
            if (!$region) {
                throw ValidationException::withMessages(['region_id' => __('Choose an active region.')]);
            }

            $cityIds = array_values(array_unique(array_map('intval', $input['city_ids'])));
            $validCityCount = City::query()->available()
                ->where('region_id', $region->id)->whereIn('id', $cityIds)->count();
            if ($validCityCount !== count($cityIds)) {
                throw ValidationException::withMessages(['city_ids' => __('Each selected city must belong to the selected region.')]);
            }

            $price = $priceId === null
                ? null
                : $profile->prices()->whereKey($priceId)->lockForUpdate()->firstOrFail();
            if ($price && $price->approval_status !== SubServicePrice::APPROVAL_REJECTED) {
                throw ValidationException::withMessages(['price' => __('Only rejected prices can be resubmitted.')]);
            }

            $conflict = SubServicePrice::query()
                ->when($price, fn ($query) => $query->where('id', '!=', $price->id))
                ->where('provider_profile_id', $profile->id)
                ->where('sub_service_id', $subService->id)
                ->whereHas('cities', fn ($query) => $query->whereIn('cities.id', $cityIds))
                ->lockForUpdate()->first();
            if ($conflict) {
                throw ValidationException::withMessages([
                    'city_ids' => [__('A price already exists for this service and one or more selected cities. Edit the existing price instead.')],
                ]);
            }

            $values = [
                'sub_service_id' => $subService->id,
                'region_id' => $region->id,
                'price' => $input['price'],
                'is_active' => true,
                'approval_status' => SubServicePrice::APPROVAL_PENDING,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'rejection_reason' => null,
            ];
            if ($price) {
                $price->update($values);
            } else {
                $price = $profile->prices()->create($values);
            }
            $price->cities()->sync($cityIds);

            return $price;
        });
    }

    private function emergencyAssignments(ProviderProfile $profile): Builder
    {
        return EmergencyProviderAssignment::query()
            ->where('provider_profile_id', $profile->id)
            ->whereHas('emergencyRequest.status', fn (Builder $query) => $query->where('show_in_provider_portal', true))
            ->with([
                'emergencyRequest.status.translations',
                'emergencyRequest.emergencyType.translations',
                'emergencyRequest.home.city.translations',
                'emergencyRequest.payments.status',
            ])->select('emergency_provider_assignments.*');
    }

    public function team(ProviderProfile $profile): array
    {
        $members = User::query()->with('role')->where('provider_profile_id', $profile->id)
            ->where('is_technician', false)
            ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
            ->latest('id')->paginate(20)->withQueryString();

        return [
            'members' => $members,
            'permissions' => self::PERMISSIONS,
            'ownerId' => (int) $profile->user_id,
        ];
    }

    public function teamMember(ProviderProfile $profile, int $memberId): array
    {
        $member = User::query()->where('provider_profile_id', $profile->id)
            ->where('is_technician', false)
            ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
            ->whereKey($memberId)->firstOrFail();
        abort_if((int) $member->id === (int) $profile->user_id, 403);

        return ['member' => $member, 'permissions' => self::PERMISSIONS];
    }

    public function saveTeamMember(ProviderProfile $profile, User $actor, array $input, ?int $memberId = null): int
    {
        return DB::transaction(function () use ($profile, $actor, $input, $memberId) {
            $permissions = array_values(array_unique(array_intersect($input['permissions'] ?? [], self::PERMISSIONS)));
            if (!$this->isOwner($actor, $profile) && array_diff($permissions, $actor->permissions ?? [])) {
                throw ValidationException::withMessages(['permissions' => __('Cannot grant permissions you do not have.')]);
            }

            if ($memberId === null) {
                $input['provider_profile_id'] = $profile->id;
                $input['permissions'] = $permissions;
                return $this->accounts->create($input, $actor->id)->id;
            }

            $member = User::query()->where('provider_profile_id', $profile->id)
                ->where('is_technician', false)
                ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
                ->whereKey($memberId)->lockForUpdate()->firstOrFail();
            abort_if((int) $member->id === (int) $profile->user_id, 403);
            if ((int) $member->id === (int) $actor->id) {
                throw ValidationException::withMessages(['permissions' => __('Cannot change your own provider permissions.')]);
            }
            $member->update([
                'name' => $input['name'],
                'email' => $input['email'] ?? null,
                'phone' => $input['phone'],
                'locale' => $input['locale'],
                'permissions' => $permissions,
                ...(!empty($input['password']) ? ['password' => $input['password']] : []),
            ]);

            return $memberId;
        });
    }

    public function removeTeamMember(ProviderProfile $profile, int $memberId): void
    {
        $member = User::query()->where('provider_profile_id', $profile->id)
            ->where('is_technician', false)
            ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
            ->whereKey($memberId)->firstOrFail();
        abort_if((int) $member->id === (int) $profile->user_id, 403);
        $member->update(['provider_profile_id' => null, 'permissions' => []]);
    }

    public function technicians(ProviderProfile $profile): array
    {
        $technicians = User::query()->where('provider_profile_id', $profile->id)
            ->where('is_technician', true)
            ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
            ->with(['technicianServices.translations', 'technicianSubServices.translations'])
            ->withCount(['technicianBookings as assigned_bookings_count'])
            ->latest('id')->paginate(20)->withQueryString();

        return compact('technicians');
    }

    public function technicianForm(ProviderProfile $profile, ?int $technicianId = null): array
    {
        $technician = null;
        if ($technicianId !== null) {
            $technician = User::query()->where('provider_profile_id', $profile->id)
                ->where('is_technician', true)
                ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
                ->with(['technicianServices:id', 'technicianSubServices:id'])
                ->whereKey($technicianId)->firstOrFail();
        }

        $services = $profile->services()->where('services.is_active', true)
            ->with(['translations', 'subServices' => fn ($query) => $query
                ->where('is_active', true)->with('translations')->orderBy('sort_order')->orderBy('id')])
            ->orderBy('services.code')->get();

        return compact('technician', 'services');
    }

    public function saveTechnician(ProviderProfile $profile, User $actor, array $input, ?int $technicianId = null): int
    {
        return DB::transaction(function () use ($profile, $actor, $input, $technicianId) {
            $serviceIds = collect($input['service_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            $subServiceIds = collect($input['sub_service_ids'] ?? [])->map(fn ($id) => (int) $id)->unique()->values();
            $validServiceCount = $profile->services()->where('services.is_active', true)
                ->whereIn('services.id', $serviceIds)->count();
            if ($validServiceCount !== $serviceIds->count()) {
                throw ValidationException::withMessages(['service_ids' => __('Choose only active services offered by your company.')]);
            }

            $validSubServiceCount = SubService::query()->whereIn('id', $subServiceIds)
                ->whereIn('service_id', $serviceIds)->where('is_active', true)->count();
            if ($validSubServiceCount !== $subServiceIds->count()) {
                throw ValidationException::withMessages(['sub_service_ids' => __('Choose active sub-services that belong to the selected services.')]);
            }

            if ($technicianId === null) {
                $technician = $this->accounts->create([
                    'name' => $input['name'],
                    'email' => null,
                    'phone' => $input['phone'],
                    'locale' => 'ar',
                    'password' => $input['password'],
                    'provider_profile_id' => $profile->id,
                    'permissions' => [],
                    'is_technician' => true,
                ], $actor->id);
            } else {
                $technician = User::query()->where('provider_profile_id', $profile->id)
                    ->where('is_technician', true)
                    ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
                    ->whereKey($technicianId)->lockForUpdate()->firstOrFail();
                $activeBookings = $technician->technicianBookings()
                    ->whereHas('status', fn (Builder $query) => $query->whereIn('code', [
                        BookingStatusCode::Pending->value,
                        BookingStatusCode::Confirmed->value,
                        BookingStatusCode::InProgress->value,
                    ]))->get(['service_id', 'sub_service_id']);
                foreach ($activeBookings as $booking) {
                    if (!$serviceIds->contains((int) $booking->service_id)) {
                        throw ValidationException::withMessages([
                            'service_ids' => __('Keep services required by the technician’s active orders selected.'),
                        ]);
                    }
                    if ($booking->sub_service_id !== null && !$subServiceIds->contains((int) $booking->sub_service_id)) {
                        throw ValidationException::withMessages([
                            'sub_service_ids' => __('Keep sub-services required by the technician’s active orders selected.'),
                        ]);
                    }
                }
                $technician->update([
                    'name' => $input['name'],
                    'phone' => $input['phone'],
                    ...(!empty($input['password']) ? ['password' => $input['password']] : []),
                ]);
            }

            $technician->technicianServices()->sync($serviceIds->all());
            $technician->technicianSubServices()->sync($subServiceIds->all());

            return (int) $technician->id;
        });
    }

    public function removeTechnician(ProviderProfile $profile, int $technicianId): void
    {
        DB::transaction(function () use ($profile, $technicianId) {
            $technician = User::query()->where('provider_profile_id', $profile->id)
                ->where('is_technician', true)
                ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
                ->whereKey($technicianId)->lockForUpdate()->firstOrFail();

            if ($technician->technicianBookings()->exists()) {
                throw ValidationException::withMessages([
                    'technician' => __('A technician assigned to service orders cannot be deleted.'),
                ]);
            }

            $technician->delete();
        });
    }

    public function assignTechnician(ProviderProfile $profile, int $bookingId, ?int $technicianId): void
    {
        DB::transaction(function () use ($profile, $bookingId, $technicianId) {
            $booking = $this->providerOrders($profile)->whereKey($bookingId)->lockForUpdate()->firstOrFail();
            if (!in_array($booking->status->code, [
                BookingStatusCode::Pending->value,
                BookingStatusCode::Confirmed->value,
                BookingStatusCode::InProgress->value,
            ], true)) {
                throw ValidationException::withMessages([
                    'technician_id' => __('Technicians can only be assigned to active service orders.'),
                ]);
            }
            if ($technicianId !== null) {
                $booking->loadMissing('payments.status');
                if ($booking->paymentState() !== 'paid') {
                    throw ValidationException::withMessages([
                        'technician_id' => __('Cannot assign a provider or technician to an unpaid order.'),
                    ]);
                }
                $eligible = $this->eligibleTechnicians($profile, $booking->service_id, $booking->sub_service_id)
                    ->whereKey($technicianId)->exists();
                if (!$eligible) {
                    throw ValidationException::withMessages([
                        'technician_id' => __('Choose a technician assigned to this service and sub-service.'),
                    ]);
                }
            }

            $previousTechId = $booking->technician_id ? (int) $booking->technician_id : null;
            $booking->update(['technician_id' => $technicianId]);

            if ($technicianId !== null && $previousTechId !== (int) $technicianId) {
                $assignedTechId = (int) $technicianId;
                DB::afterCommit(function () use ($bookingId, $assignedTechId): void {
                    $freshBooking = Booking::query()->find($bookingId);
                    if ($freshBooking) {
                        app(\App\Modules\Notifications\Services\TechnicianNotificationService::class)
                            ->notifyBookingAssigned($freshBooking, $assignedTechId);
                        app(\App\Modules\Notifications\Services\ResidentNotificationService::class)
                            ->notifyTechnicianAssigned($freshBooking, $assignedTechId);
                    }
                });
            }
        });
    }

    private function eligibleTechnicians(ProviderProfile $profile, int $serviceId, ?int $subServiceId): Builder
    {
        $technicians = User::query()->where('provider_profile_id', $profile->id)
            ->where('is_technician', true)
            ->whereHas('role', fn (Builder $query) => $query->where('code', RoleCode::Provider->value))
            ->whereHas('technicianServices', fn (Builder $query) => $query->where('services.id', $serviceId));

        if ($subServiceId !== null) {
            $technicians->whereHas(
                'technicianSubServices',
                fn (Builder $query) => $query->where('sub_services.id', $subServiceId),
            );
        }

        return $technicians;
    }

    private function providerOrders(ProviderProfile $profile): Builder
    {
        return Booking::query()
            ->whereHas('assignment', fn (Builder $query) => $query->where('provider_profile_id', $profile->id))
            ->whereHas('status', fn (Builder $query) => $query->where('show_in_provider_portal', true));
    }

    private function ordersQuery(ProviderProfile $profile): Builder
    {
        $locale = app()->getLocale();

        return Booking::query()
            ->join('resident_homes', 'bookings.resident_home_id', '=', 'resident_homes.id')
            ->join('users as residents', 'bookings.resident_id', '=', 'residents.id')
            ->join('homes', 'bookings.home_id', '=', 'homes.id')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->leftJoin('service_translations', function ($join) use ($locale) {
                $join->on('services.id', '=', 'service_translations.service_id')
                    ->where('service_translations.locale', $locale);
            })
            ->join('booking_statuses', function ($join) {
                $join->on('bookings.booking_status_id', '=', 'booking_statuses.id')
                    ->where('booking_statuses.show_in_provider_portal', true);
            })
            ->leftJoin('booking_status_translations', function ($join) use ($locale) {
                $join->on('booking_statuses.id', '=', 'booking_status_translations.booking_status_id')
                    ->where('booking_status_translations.locale', $locale);
            })
            ->join('booking_provider_assignments', 'bookings.id', '=', 'booking_provider_assignments.booking_id')
            ->where('booking_provider_assignments.provider_profile_id', $profile->id)
            ->leftJoin('users as technicians', 'bookings.technician_id', '=', 'technicians.id')
            ->select(
                'bookings.*', 'residents.name as resident_name', 'homes.name as home_name',
                'resident_homes.unit_label', 'services.code as service_code',
                'service_translations.name as service_name', 'booking_statuses.code as status_code',
                'booking_status_translations.name as status_name', 'technicians.name as technician_name'
            );
    }

    private function activeContract(ProviderProfile $profile): ?ProviderContract
    {
        return ProviderContract::query()
            ->join('provider_contract_statuses', 'provider_contracts.status_id', '=', 'provider_contract_statuses.id')
            ->where('provider_contracts.provider_profile_id', $profile->id)
            ->where('provider_contract_statuses.code', ContractStatusCode::Active->value)
            ->whereDate('provider_contracts.starts_on', '<=', today())
            ->where(fn (Builder $query) => $query->whereNull('provider_contracts.ends_on')->orWhereDate('provider_contracts.ends_on', '>=', today()))
            ->select('provider_contracts.*')->latest('provider_contracts.starts_on')->first();
    }
}
