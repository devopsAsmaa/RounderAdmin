<?php

namespace App\Modules\Bookings\Services;
use App\Modules\Providers\Services\CommissionService;
use App\Modules\Providers\Enums\CommissionSource;
use App\Core\Exceptions\DomainViolation;
use App\Core\Enums\FailureReason;
use App\Modules\Providers\Enums\CommissionStatusCode;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Bookings\Enums\BookingStatusCode;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingProviderAssignment;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Bookings\Models\BookingStatusHistory;
use App\Modules\Providers\Models\ProviderCommissionEntry;
use App\Modules\Providers\Models\ProviderCommissionStatus;
use App\Modules\Providers\Models\ProviderContract;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Validation\ValidationException;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use App\Modules\Bookings\Events\BookingsChanged;
use App\Modules\Bookings\Enums\Operation;
use App\Modules\Notifications\Models\ResidentNotification;
use App\Modules\Notifications\Models\NotificationType;
use App\Modules\Notifications\Services\TechnicianNotificationService;
use App\Services\SimpleXlsxGenerator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** قواعد عمل Bookings؛ تستقبل بيانات متحققاً منها دون الاعتماد على HTTP. */
class AdminServiceOrderAdminService
{
    /**
     * @param CommissionService $commissions
     * @return void
     */
    public function __construct(private readonly CommissionService $commissions) {}


    /**
     * بناء استعلام طلبات الخدمة وتطبيق جميع الفلاتر المحددة.
     *
     * @param array<string, mixed> $input
     * @param string $locale
     * @return \Illuminate\Database\Eloquent\Builder
     */
    protected function buildOrdersQuery(array $input, string $locale): \Illuminate\Database\Eloquent\Builder
    {
        $query = Booking::query()
            ->with(['bookingMedia', 'payments.status'])
            ->join('users as residents', 'bookings.resident_id', '=', 'residents.id')
            ->join('homes', 'bookings.home_id', '=', 'homes.id')
            ->join('services', 'bookings.service_id', '=', 'services.id')
            ->leftJoin('service_translations', function ($join) use ($locale) {
                $join->on('services.id', '=', 'service_translations.service_id')
                    ->where('service_translations.locale', '=', $locale);
            })
            ->join('booking_statuses', 'bookings.booking_status_id', '=', 'booking_statuses.id')
            ->leftJoin('booking_status_translations', function ($join) use ($locale) {
                $join->on('booking_statuses.id', '=', 'booking_status_translations.booking_status_id')
                    ->where('booking_status_translations.locale', '=', $locale);
            })
            ->leftJoin('booking_provider_assignments', 'bookings.id', '=', 'booking_provider_assignments.booking_id')
            ->leftJoin('provider_profiles', function ($join) {
                $join->on('provider_profiles.id', '=', DB::raw('COALESCE(booking_provider_assignments.provider_profile_id, bookings.service_provider_id)'));
            })
            ->leftJoin('users as technicians', 'bookings.technician_id', '=', 'technicians.id')
            ->leftJoin('sub_services', 'bookings.sub_service_id', '=', 'sub_services.id')
            ->leftJoin('sub_service_translations', function ($join) use ($locale) {
                $join->on('sub_services.id', '=', 'sub_service_translations.sub_service_id')
                    ->where('sub_service_translations.locale', '=', $locale);
            })
            ->select(
                'bookings.*',
                'residents.name as resident_name',
                'residents.phone as resident_phone',
                'homes.name as home_name',
                'services.code as service_code',
                'service_translations.name as service_name',
                'sub_services.code as sub_service_code',
                'sub_service_translations.name as sub_service_name',
                'booking_statuses.code as status_code',
                'booking_status_translations.name as status_name',
                'provider_profiles.id as provider_profile_id',
                'provider_profiles.company_name as provider_name',
                'technicians.name as technician_name',
                'technicians.phone as technician_phone'
            );

        // فلترة الحالة
        $statusId = $input['booking_status_id'] ?? ($input['status_id'] ?? null);
        if (!empty($statusId)) {
            $query->where('bookings.booking_status_id', (int) $statusId);
        }

        // فلترة حالة الدفع (مدفوع افتراضياً / غير مدفوع عبر الفلتر)
        $paymentStatus = !empty($input['payment_status']) ? $input['payment_status'] : 'paid';
        $query->filterPaymentStatus($paymentStatus);

        // فلترة مزود الخدمة
        if (!empty($input['provider_id'])) {
            $pId = $input['provider_id'];
            if ($pId === 'unassigned') {
                $query->whereNull('booking_provider_assignments.provider_profile_id')
                      ->whereNull('bookings.service_provider_id');
            } else {
                $query->where(function ($q) use ($pId) {
                    $q->where('booking_provider_assignments.provider_profile_id', (int) $pId)
                      ->orWhere('bookings.service_provider_id', (int) $pId)
                      ->orWhere('bookings.provider_id', (int) $pId);
                });
            }
        }

        // فلترة العميل
        if (!empty($input['resident_id'])) {
            $query->where('bookings.resident_id', (int) $input['resident_id']);
        }

        // فلترة التاريخ (من تاريخ)
        if (!empty($input['date_from'])) {
            $query->whereDate('bookings.created_at', '>=', $input['date_from']);
        }

        // فلترة التاريخ (إلى تاريخ)
        if (!empty($input['date_to'])) {
            $query->whereDate('bookings.created_at', '<=', $input['date_to']);
        }

        // بحث سريع بالرقم أو الاسم أو الجوال أو العقار أو الخدمة
        if (!empty($input['q'])) {
            $term = trim($input['q']);
            $query->where(function ($q) use ($term) {
                if (is_numeric($term)) {
                    $q->where('bookings.id', (int) $term);
                }
                $q->orWhere('residents.name', 'like', "%{$term}%")
                  ->orWhere('residents.phone', 'like', "%{$term}%")
                  ->orWhere('homes.name', 'like', "%{$term}%")
                  ->orWhere('services.code', 'like', "%{$term}%")
                  ->orWhere('bookings.notes', 'like', "%{$term}%");
            });
        }

        return $query;
    }

    /**
     * قراءة بيانات المجال مع تطبيق الفلاتر وحساب إحصائيات لوحة التحكم.
     *
     * @param array<string, mixed> $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @return array<string, mixed>
     */
    public function index(array $input, User|\App\Modules\Identity\Models\Admin|null $actor): array
    {
        $locale = app()->getLocale();
        $query = $this->buildOrdersQuery($input, $locale);

        // حساب الإحصائيات (KPIs) بناءً على نتائج الفلترة المطبقة
        $kpiQuery = clone $query;
        $totalOrders = (clone $kpiQuery)->count('bookings.id');
        $totalAmount = (float) (clone $kpiQuery)->sum('bookings.total_amount');
        $completedOrders = (clone $kpiQuery)->where('booking_statuses.code', BookingStatusCode::Completed->value)->count('bookings.id');
        $pendingOrders = (clone $kpiQuery)->whereIn('booking_statuses.code', [
            BookingStatusCode::Pending->value,
            BookingStatusCode::Confirmed->value,
            BookingStatusCode::DelegateAccepted->value,
            BookingStatusCode::InProgress->value,
        ])->count('bookings.id');

        $kpiStats = [
            'total_orders' => $totalOrders,
            'total_amount' => $totalAmount,
            'completed_orders' => $completedOrders,
            'pending_orders' => $pendingOrders,
        ];

        $orders = $query->orderByDesc('bookings.created_at')
            ->paginate((int) ($input['per_page'] ?? 25))
            ->withQueryString();

        $providers = $this->activeApprovedProviders();

        $statuses = BookingStatus::query()->join('booking_status_translations', function ($join) use ($locale) {
            $join->on('booking_statuses.id', '=', 'booking_status_translations.booking_status_id')
                ->where('booking_status_translations.locale', '=', $locale);
        })->select('booking_statuses.id', 'booking_statuses.code', 'booking_status_translations.name')->get();

        $technicians = User::query()->where('is_technician', true)
            ->with(['technicianServices:id', 'technicianSubServices:id'])
            ->join('provider_profiles', 'users.provider_profile_id', '=', 'provider_profiles.id')
            ->where('provider_profiles.is_approved', true)
            ->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('provider_contracts')
                    ->join('provider_contract_statuses', 'provider_contracts.status_id', '=', 'provider_contract_statuses.id')
                    ->whereColumn('provider_contracts.provider_profile_id', 'provider_profiles.id')
                    ->where('provider_contract_statuses.code', ContractStatusCode::Active->value)
                    ->whereDate('provider_contracts.starts_on', '<=', today())
                    ->where(function ($q) {
                        $q->whereNull('provider_contracts.ends_on')
                            ->orWhereDate('provider_contracts.ends_on', '>=', today());
                    });
            })
            ->select('users.id', 'users.name', 'users.phone', 'users.provider_profile_id', 'provider_profiles.company_name as provider_name')
            ->orderBy('users.name')->get();

        $residents = User::query()
            ->whereIn('id', Booking::query()->select('resident_id')->distinct())
            ->orderBy('name')
            ->get(['id', 'name', 'phone']);

        return compact('orders', 'providers', 'statuses', 'technicians', 'residents', 'kpiStats', 'input');
    }

    /**
     * تصدير طلبات الخدمات إلى ملف إكسل رسمي (.xlsx) متوافق مع الفلاتر ويدعم RTL وعرض الأعمدة وسطر الإجمالي.
     *
     * @param array<string, mixed> $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @return BinaryFileResponse
     */
    public function export(array $input, User|\App\Modules\Identity\Models\Admin|null $actor): BinaryFileResponse
    {
        $locale = app()->getLocale();
        $orders = $this->buildOrdersQuery($input, $locale)
            ->orderByDesc('bookings.created_at')
            ->get();

        $totalCount = $orders->count();
        $totalSum = (float) $orders->sum('total_amount');

        $columns = [
            ['title' => '#', 'width' => 10, 'align' => 'center'],
            ['title' => 'العميل', 'width' => 26, 'align' => 'right'],
            ['title' => 'رقم الجوال', 'width' => 18, 'align' => 'center'],
            ['title' => 'العقار', 'width' => 22, 'align' => 'right'],
            ['title' => 'الخدمة الرئيسية', 'width' => 25, 'align' => 'right'],
            ['title' => 'الخدمة الفرعية', 'width' => 25, 'align' => 'right'],
            ['title' => 'مزود الخدمة', 'width' => 32, 'align' => 'right'],
            ['title' => 'المندوب / الفني', 'width' => 22, 'align' => 'right'],
            ['title' => 'حالة الطلب', 'width' => 20, 'align' => 'center'],
            ['title' => 'حالة الدفع', 'width' => 16, 'align' => 'center'],
            ['title' => 'المبلغ (ر.س)', 'width' => 20, 'align' => 'center', 'is_amount' => true],
            ['title' => 'تاريخ ووقت الطلب', 'width' => 22, 'align' => 'center'],
            ['title' => 'الموعد المجدول', 'width' => 22, 'align' => 'center'],
            ['title' => 'ملاحظات', 'width' => 30, 'align' => 'right'],
        ];

        $rows = [];
        foreach ($orders as $o) {
            $serviceName = $o->service_name ?: ($o->service_code ?: '—');
            $subServiceName = $o->sub_service_name ?: ($o->sub_service_code ?: '—');
            $providerName = $o->provider_name ?: 'غير معيّن';
            $technicianName = $o->technician_name ?: '—';
            $statusName = $o->status_name ?: $o->status_code;
            $paymentLabel = $o->paymentState() === 'paid' ? 'مدفوع' : 'غير مدفوع';
            $amountStr = number_format((float) $o->total_amount, 2, '.', '') . ' ر.س';
            $createdStr = $o->created_at ? $o->created_at->format('Y-m-d H:i') : '—';
            $scheduledStr = $o->scheduled_at ? date('Y-m-d H:i', strtotime($o->scheduled_at)) : '—';

            $rows[] = [
                '#' . $o->id,
                $o->resident_name ?: '—',
                $o->resident_phone ?: '—',
                $o->home_name ?: '—',
                $serviceName,
                $subServiceName,
                $providerName,
                $technicianName,
                $statusName,
                $paymentLabel,
                $amountStr,
                $createdStr,
                $scheduledStr,
                $o->notes ?: '',
            ];
        }

        $totalRow = [
            'الإجمالي',
            'عدد الطلبات: ' . $totalCount,
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            number_format($totalSum, 2, '.', '') . ' ر.س',
            '',
            '',
            '',
        ];

        $filename = 'service-orders-' . date('Y-m-d') . '.xlsx';
        $generator = app(SimpleXlsxGenerator::class);

        return $generator->download(
            $filename,
            'طلبات الخدمات',
            $columns,
            $rows,
            $totalRow
        );
    }

    /**
     * استرجاع تفاصيل حجز الخدمة وجميع العلاقات المرتبطة به للعرض في لوحة الإدارة.
     * @param int $bookingId
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @return array<string, mixed>
     * @throws \Throwable عند عدم العثور على الحجز.
     */
    public function show(int $bookingId, User|\App\Modules\Identity\Models\Admin|null $actor): array
    {
        $locale = app()->getLocale();
        $booking = Booking::query()
            ->with([
                'resident',
                'home.city.translations',
                'residentHome.unit',
                'service.translations',
                'service.category.translations',
                'subService.translations',
                'subServicePrice',
                'status.translations',
                'provider',
                'serviceProvider.user',
                'assignment.providerProfile.user',
                'assignment.providerContract',
                'assignment.assignedBy',
                'assignment.adminActor',
                'bookingMedia.uploadedBy',
                'bookingMedia.adminUploadedBy',
                'bookingStatusHistory' => fn ($q) => $q->orderByDesc('created_at'),
                'bookingStatusHistory.status.translations',
                'bookingStatusHistory.changedBy',
                'bookingStatusHistory.adminActor',
                'payments.status',
                'providerCommissionEntries.status',
                'providerCommissionEntries.providerProfile',
                'bookingAdditionalWork.status',
                'bookingAdditionalWork.payments.status',
                'bookingAdditionalWork.provider',
                'bookingRatings.resident',
                'bookingWarranties.provider',
            ])
            ->where('id', $bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound);

        $providers = $this->activeApprovedProviders((int) $booking->service_id);

        $statuses = BookingStatus::query()->join('booking_status_translations', function ($join) use ($locale) {
            $join->on('booking_statuses.id', '=', 'booking_status_translations.booking_status_id')
                ->where('booking_status_translations.locale', '=', $locale);
        })->select('booking_statuses.id', 'booking_statuses.code', 'booking_status_translations.name')->get();

        $technicians = User::query()->where('is_technician', true)
            ->whereHas('technicianServices', fn ($q) => $q->where('services.id', $booking->service_id))
            ->when($booking->sub_service_id !== null, fn ($q) => $q->whereHas(
                'technicianSubServices',
                fn ($sub) => $sub->where('sub_services.id', $booking->sub_service_id)
            ))
            ->join('provider_profiles', 'users.provider_profile_id', '=', 'provider_profiles.id')
            ->where('provider_profiles.is_approved', true)
            ->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('provider_contracts')
                    ->join('provider_contract_statuses', 'provider_contracts.status_id', '=', 'provider_contract_statuses.id')
                    ->whereColumn('provider_contracts.provider_profile_id', 'provider_profiles.id')
                    ->where('provider_contract_statuses.code', ContractStatusCode::Active->value)
                    ->whereDate('provider_contracts.starts_on', '<=', today())
                    ->where(function ($q) {
                        $q->whereNull('provider_contracts.ends_on')
                            ->orWhereDate('provider_contracts.ends_on', '>=', today());
                    });
            })
            ->select('users.id', 'users.name', 'users.phone', 'users.provider_profile_id', 'provider_profiles.company_name as provider_name')
            ->orderBy('users.name')->get();

        return compact('booking', 'providers', 'statuses', 'technicians');
    }

    /**
     * استرجاع مزودي الخدمة المعتمدين الذين لديهم عقد نشط وساري حالياً فقط.
     *
     * @param int|null $serviceId
     * @return \Illuminate\Database\Eloquent\Collection<int, ProviderProfile>
     */
    private function activeApprovedProviders(?int $serviceId = null)
    {
        return ProviderProfile::query()
            ->with('services:id')
            ->join('users', 'provider_profiles.user_id', '=', 'users.id')
            ->where('provider_profiles.is_approved', true)
            ->whereHas('providerContracts', function ($query) {
                $query->whereHas('status', fn ($s) => $s->where('code', ContractStatusCode::Active->value))
                    ->whereDate('starts_on', '<=', today())
                    ->where(function ($q) {
                        $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today());
                    });
            })
            ->when($serviceId !== null, fn ($q) => $q->whereHas('services', fn ($s) => $s->where('services.id', $serviceId)))
            ->select('provider_profiles.id', 'provider_profiles.company_name', 'users.name')
            ->orderBy('provider_profiles.company_name')
            ->get();
    }

    /**
     * تنفيذ التغيير داخل معاملة؛ الحدث لا يخرج إلا بعد نجاح الحفظ.
     * @param array $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @param int $bookingId
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function update(array $input, User|\App\Modules\Identity\Models\Admin|null $actor, int $bookingId): mixed
    {
        return DB::transaction(function () use ($input, $actor, $bookingId) {
            $result = $this->performUpdate($input, $actor, $bookingId);
            DB::afterCommit(fn () => event(new BookingsChanged(Operation::AdminOrderAdminServiceUpdate, $actor?->id)));
            return $result;
        });
    }

    /**
     * قواعد العملية؛ المعاملة والتبليغ مسؤولية المدخل العام للخدمة.
     * @param array $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @param int $bookingId
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    private function performUpdate(array $input, User|\App\Modules\Identity\Models\Admin|null $actor, int $bookingId): mixed
    {
        $data = $input;

        $booking = Booking::query()->where('id', $bookingId)->first();
        DomainViolation::unless($booking, FailureReason::NotFound);
        
        $targetStatus = BookingStatus::query()->where('id', $data['booking_status_id'])->first();
      $previousStatusId = (int) $booking->booking_status_id;
        $previousTechnicianId = $booking->technician_id ? (int) $booking->technician_id : null;
        $assignment = BookingProviderAssignment::query()->where('booking_id', $bookingId)->first();
        $providerId = $data['provider_profile_id'] ?? $assignment?->provider_profile_id;
        $hasTechnician = array_key_exists('technician_id', $data);
        $technicianId = $hasTechnician ? (!empty($data['technician_id']) && $data['technician_id'] !== 'unassign' ? (int) $data['technician_id'] : null) : null;
        if (!$providerId && $technicianId) {
            $techUser = User::query()->where('id', $technicianId)->first();
            if ($techUser?->provider_profile_id) {
                $providerId = $techUser->provider_profile_id;
            }
        }
        $contract = null;

        $booking->loadMissing('payments.status');
        $isPaid = $booking->paymentState() === 'paid';
        $assigningNewProvider = !empty($data['provider_profile_id']) && (int) $data['provider_profile_id'] !== (int) ($assignment?->provider_profile_id ?? 0);
        $assigningNewTechnician = $hasTechnician && $technicianId !== null && (int) $technicianId !== (int) ($previousTechnicianId ?? 0);
        if (!$isPaid && ($assigningNewProvider || $assigningNewTechnician)) {
            throw ValidationException::withMessages([
                'payment_status' => __('Cannot assign a provider or technician to an unpaid order.'),
            ]);
        }

        if ($providerId) {
            DomainViolation::unless(ProviderProfile::query()->where('id', $providerId)->where('is_approved', true)->exists(), FailureReason::InvalidInput, __('Choose an approved provider.'));
            $offersService = ProviderProfile::query()
                ->where('id', $providerId)
                ->whereHas('services', fn ($q) => $q->where('services.id', $booking->service_id))
                ->exists();
            if (!$offersService) {
                throw ValidationException::withMessages([
                    'provider_profile_id' => __('Choose a provider assigned to this service.'),
                ]);
            }
            if ($assignment && (int) $assignment->provider_profile_id === (int) $providerId) {
                $contract = ProviderContract::query()->where('id', $assignment->provider_contract_id)->first();
            } else {
                $contract = ProviderContract::query()
                    ->join('provider_contract_statuses', 'provider_contracts.status_id', '=', 'provider_contract_statuses.id')
                    ->where('provider_contracts.provider_profile_id', $providerId)
                    ->where('provider_contract_statuses.code', ContractStatusCode::Active->value)
                    ->whereDate('provider_contracts.starts_on', '<=', today())
                    ->where(function ($query) {
                        $query->whereNull('provider_contracts.ends_on')->orWhereDate('provider_contracts.ends_on', '>=', today());
                    })->orderByDesc('provider_contracts.starts_on')->select('provider_contracts.*')->first();
            }
            DomainViolation::unless($contract, FailureReason::InvalidInput, __('Provider needs an active contract before assignment.'));
        }
        if ($hasTechnician && $technicianId) {
            $eligibleTech = User::query()
                ->where('id', $technicianId)
                ->where('is_technician', true)
                ->when($providerId, fn ($q) => $q->where('provider_profile_id', $providerId))
                ->whereHas('technicianServices', fn ($q) => $q->where('services.id', $booking->service_id))
                ->when($booking->sub_service_id !== null, fn ($q) => $q->whereHas(
                    'technicianSubServices',
                    fn ($sub) => $sub->where('sub_services.id', $booking->sub_service_id)
                ))
                ->exists();

            if (!$eligibleTech) {
                throw ValidationException::withMessages([
                    'technician_id' => __('Choose a technician assigned to this service and sub-service.'),
                ]);
            }
        }
        if ($targetStatus->code === BookingStatusCode::Confirmed->value && !$providerId) {
            throw ValidationException::withMessages(['provider_profile_id' => __('Select a provider before confirming this booking.')]);
        }
        if ($targetStatus->code === BookingStatusCode::Completed->value && (!$providerId || ($data['gross_amount'] ?? null) === null)) {
            throw ValidationException::withMessages(['gross_amount' => __('Assign a provider and enter the final amount before completing this booking.')]);
        }

        DB::transaction(function () use ($input, $actor, $booking, $bookingId, $data, $targetStatus, $providerId, $contract, $assignment, $previousStatusId, $previousTechnicianId, $hasTechnician, $technicianId) {
            if ($providerId && $contract) {
                $providerUserId = ProviderProfile::query()->where('id', $providerId)->value('user_id');
                BookingProviderAssignment::query()->updateOrCreate(
                    ['booking_id' => $bookingId],
                    [
                        'provider_profile_id' => $providerId,
                        'provider_contract_id' => $contract->id,
                        ...\App\Core\AdminActor::attributes($actor, 'assigned_by'),
                        'assigned_at' => $assignment?->assigned_at ?? now(),
                        'completed_at' => $targetStatus->code === BookingStatusCode::Completed->value ? now() : null,
                        'provider_note' => $data['note'] ?? null,
                        'updated_at' => now(),
                        'created_at' => $assignment?->created_at ?? now(),
                    ]
                );
                Booking::query()->where('id', $bookingId)->update([
                    'provider_id' => $providerUserId,
                    'updated_at' => now(),
                ]);
            }

            $bookingUpdateData = [
                'booking_status_id' => $targetStatus->id,
                'updated_at' => now(),
            ];
            if ($hasTechnician) {
                $bookingUpdateData['technician_id'] = $technicianId;
            }
            Booking::query()->where('id', $bookingId)->update($bookingUpdateData);

            $images = $input['images'] ?? [];
            if (!empty($images) && is_array($images)) {
                $storage = new \App\Modules\Bookings\Services\BookingMediaStorage();
                foreach ($images as $image) {
                    if ($image instanceof \Illuminate\Http\UploadedFile) {
                        $storage->store($booking, $image, $actor, 'photo');
                    }
                }
            }

            BookingStatusHistory::query()->create([
                'booking_id' => $bookingId,
                'booking_status_id' => $targetStatus->id,
                ...\App\Core\AdminActor::attributes($actor, 'changed_by'),
                'note' => $data['note'] ?? null,
                'created_at' => now(),
            ]);
            if (
                $previousStatusId !== (int) $targetStatus->id
                && $booking->resident_id
                && $targetStatus->code !== BookingStatusCode::DelegateRejected->value
            ) {
                $residentNotifSvc = app(\App\Modules\Notifications\Services\ResidentNotificationService::class);
                $residentLocale = $residentNotifSvc->resolveResidentLocale($booking->resident);
                $statusName = app(\App\Modules\Bookings\Services\ApiBookingService::class)
                    ->formatStageName($targetStatus->code, $residentLocale);

                $residentNotifSvc->notifyBookingStatusChanged(
                    $booking,
                    __('Booking status updated', [], $residentLocale),
                    __('Your booking #:id is now: :status', [
                        'id' => $bookingId,
                        'status' => $statusName,
                    ], $residentLocale)
                );
            }

            if ($targetStatus->code === BookingStatusCode::Completed->value && $providerId && $contract) {
                $this->commissions->record(CommissionSource::Booking, $bookingId, $contract,
                    (int) $providerId, (float) $data['gross_amount'], $actor?->id);
            }

            $overstaySvc = app(\App\Modules\Notifications\Services\TechnicianOverstayService::class);
            $effectiveTechId = $hasTechnician ? $technicianId : $previousTechnicianId;
            if ($previousTechnicianId && (int) $previousTechnicianId !== (int) $effectiveTechId) {
                $overstaySvc->cancelMonitoring('booking', $bookingId, (int) $previousTechnicianId);
            }
            if ($targetStatus->code === BookingStatusCode::InProgress->value && $effectiveTechId) {
                $techModel = \App\Modules\Identity\Models\User::query()->find($effectiveTechId);
                if ($techModel) {
                    $booking->loadMissing('home');
                    $overstaySvc->startMonitoring($techModel, $booking->home, 'booking', $bookingId);
                }
            } elseif ($targetStatus->code === BookingStatusCode::Completed->value) {
                $overstaySvc->markOrderClosed('booking', $bookingId);
            } elseif ($targetStatus->code === BookingStatusCode::Cancelled->value) {
                $overstaySvc->cancelMonitoring('booking', $bookingId);
            }

            if ($hasTechnician && $technicianId && $previousTechnicianId !== (int) $technicianId) {
                $assignedTechId = (int) $technicianId;
                DB::afterCommit(function () use ($bookingId, $assignedTechId): void {
                    $freshBooking = Booking::query()->find($bookingId);
                    if ($freshBooking) {
                        app(TechnicianNotificationService::class)->notifyBookingAssigned($freshBooking, $assignedTechId);
                        app(\App\Modules\Notifications\Services\ResidentNotificationService::class)->notifyTechnicianAssigned($freshBooking, $assignedTechId);
                    }
                });
            }
        });

        return __('Service order updated and commission recalculated when completed.');
    }

    /**
     * تحديث جماعي لحالة أو مندوب أو مزود خدمة لعدة طلبات خدمة في نفس الوقت.
     * @param array $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @return string
     * @throws \Throwable
     */
    public function bulkUpdate(array $input, User|\App\Modules\Identity\Models\Admin|null $actor): string
    {
        $orderIds = $input['order_ids'] ?? [];
        if (empty($orderIds) || !is_array($orderIds)) {
            throw ValidationException::withMessages(['order_ids' => __('Select at least one order.')]);
        }

        $targetStatusId = !empty($input['booking_status_id']) ? (int) $input['booking_status_id'] : null;
        $hasTechnician = array_key_exists('technician_id', $input) && $input['technician_id'] !== '' && $input['technician_id'] !== null && $input['technician_id'] !== 'no_change';
        $technicianId = $hasTechnician ? ($input['technician_id'] === 'unassign' ? null : (int) $input['technician_id']) : null;
        $providerProfileId = !empty($input['provider_profile_id']) ? (int) $input['provider_profile_id'] : null;
        $note = $input['note'] ?? null;

        if (!$targetStatusId && !$hasTechnician && !$providerProfileId) {
            throw ValidationException::withMessages(['bulk' => __('Select a status, a technician, or a provider to update.')]);
        }

        return DB::transaction(function () use ($orderIds, $targetStatusId, $hasTechnician, $technicianId, $providerProfileId, $note, $actor, $input) {
            foreach ($orderIds as $bookingId) {
                $booking = Booking::query()->where('id', $bookingId)->first();
                if (!$booking) {
                    continue;
                }

                $updatePayload = [];
                $updatePayload['booking_status_id'] = $targetStatusId ?? $booking->booking_status_id;
                if ($providerProfileId) {
                    $updatePayload['provider_profile_id'] = $providerProfileId;
                }
                if ($hasTechnician) {
                    $updatePayload['technician_id'] = $technicianId;
                }
                if ($note) {
                    $updatePayload['note'] = $note;
                }
                if (!empty($input['gross_amount'])) {
                    $updatePayload['gross_amount'] = $input['gross_amount'];
                }

                $this->performUpdate($updatePayload, $actor, (int) $bookingId);
            }

            DB::afterCommit(fn () => event(new BookingsChanged(Operation::AdminOrderAdminServiceUpdate, $actor?->id)));

            return __('Selected orders updated successfully.');
        });
    }
}
