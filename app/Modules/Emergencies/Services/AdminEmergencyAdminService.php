<?php

namespace App\Modules\Emergencies\Services;
use App\Modules\Providers\Services\CommissionService;
use App\Modules\Providers\Enums\CommissionSource;
use App\Core\Exceptions\DomainViolation;
use App\Core\Enums\FailureReason;
use App\Modules\Providers\Enums\CommissionStatusCode;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Emergencies\Enums\EmergencyStatusCode;

use App\Modules\Emergencies\Models\EmergencyProviderAssignment;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Emergencies\Models\EmergencyRequestStatus;
use App\Modules\Emergencies\Models\EmergencyRequestUpdate;
use App\Modules\Emergencies\Models\EmergencyType;
use App\Modules\Providers\Models\ProviderCommissionEntry;
use App\Modules\Providers\Models\ProviderCommissionStatus;
use App\Modules\Providers\Models\ProviderContract;
use App\Modules\Providers\Models\ProviderProfile;
use App\Services\SimpleXlsxGenerator;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Models\Admin;
use Illuminate\Support\Facades\DB;
use App\Modules\Emergencies\Events\EmergenciesChanged;
use App\Modules\Emergencies\Enums\Operation;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** قواعد عمل Emergencies؛ تستقبل بيانات متحققاً منها دون الاعتماد على HTTP. */
class AdminEmergencyAdminService
{
    /**
     * @param CommissionService $commissions
     * @return void
     */
    public function __construct(private readonly CommissionService $commissions) {}


    /**
     * قراءة بيانات المجال مع الحفاظ على قيود الوصول.
     * @param array $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @param int $requestId
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function index(array $input, User|\App\Modules\Identity\Models\Admin|null $actor): mixed
    {
        $locale = app()->getLocale();
        $perPage = (int) ($input['per_page'] ?? 25);

        $requests = $this->buildIndexQuery($input, $locale)
            ->orderByDesc('emergency_requests.requested_at')
            ->orderByDesc('emergency_requests.id')
            ->paginate($perPage)
            ->withQueryString();

        $providers = ProviderProfile::query()->join('users', 'provider_profiles.user_id', '=', 'users.id')
            ->where('provider_profiles.is_approved', true)
            ->whereHas('providerContracts', function ($contractQuery) {
                $contractQuery->whereHas('status', fn ($s) => $s->where('code', ContractStatusCode::Active->value))
                    ->whereDate('starts_on', '<=', today())
                    ->where(function ($q) {
                        $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today());
                    });
            })
            ->select('provider_profiles.id', 'provider_profiles.company_name', 'users.name')
            ->orderBy('provider_profiles.company_name')->get();

        $statuses = EmergencyRequestStatus::query()->leftJoin('emergency_request_status_translations', function ($join) use ($locale) {
            $join->on('emergency_request_statuses.id', '=', 'emergency_request_status_translations.emergency_request_status_id')
                ->where('emergency_request_status_translations.locale', '=', $locale);
        })->select(
            'emergency_request_statuses.id',
            'emergency_request_statuses.code',
            DB::raw("COALESCE(emergency_request_status_translations.name, emergency_request_statuses.code) as name")
        )->get();

        $types = EmergencyType::query()->leftJoin('emergency_type_translations', function ($join) use ($locale) {
            $join->on('emergency_types.id', '=', 'emergency_type_translations.emergency_type_id')
                ->where('emergency_type_translations.locale', '=', $locale);
        })->select(
            'emergency_types.id',
            'emergency_types.code',
            DB::raw("COALESCE(emergency_type_translations.name, emergency_types.code) as name")
        )->orderBy('emergency_types.id')->get();

        $technicians = User::query()->where('is_technician', true)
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

        return compact('requests', 'providers', 'statuses', 'types', 'technicians', 'input');
    }

    /**
     * تصدير طلبات الطوارئ المفلترة إلى ملف إكسل رسمي (.xlsx) يدعم RTL وسطر الإجمالي.
     *
     * @param array<string, mixed> $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @return BinaryFileResponse
     */
    public function export(array $input, User|\App\Modules\Identity\Models\Admin|null $actor): BinaryFileResponse
    {
        $locale = app()->getLocale();
        $requests = $this->buildIndexQuery($input, $locale)
            ->orderByDesc('emergency_requests.requested_at')
            ->orderByDesc('emergency_requests.id')
            ->get();

        $columns = [
            ['title' => 'المرجع', 'width' => 18, 'align' => 'center'],
            ['title' => 'العميل', 'width' => 26, 'align' => 'right'],
            ['title' => 'رقم الجوال', 'width' => 18, 'align' => 'center'],
            ['title' => 'المنزل / العقار', 'width' => 24, 'align' => 'right'],
            ['title' => 'نوع الطوارئ', 'width' => 22, 'align' => 'center'],
            ['title' => 'تفاصيل الموقع', 'width' => 30, 'align' => 'right'],
            ['title' => 'الوصف', 'width' => 32, 'align' => 'right'],
            ['title' => 'الحالة', 'width' => 20, 'align' => 'center'],
            ['title' => 'حالة الدفع', 'width' => 16, 'align' => 'center'],
            ['title' => 'مزود الخدمة', 'width' => 28, 'align' => 'right'],
            ['title' => 'الفني / المندوب', 'width' => 22, 'align' => 'right'],
            ['title' => 'تاريخ ووقت الطلب', 'width' => 22, 'align' => 'center'],
        ];

        $rows = [];
        foreach ($requests as $item) {
            $requestedAt = $item->requested_at
                ? (is_string($item->requested_at) ? $item->requested_at : $item->requested_at->format('Y-m-d H:i'))
                : '—';

            $rows[] = [
                '#' . ($item->reference ?: $item->id),
                $item->resident_name ?: '—',
                $item->contact_phone ?: ($item->resident_phone ?: '—'),
                $item->home_name ?: '—',
                $item->type_name ?: '—',
                $item->location_details ?: '—',
                $item->description ?: '',
                $item->status_name ?: '—',
                $item->paymentState() === 'paid' ? 'مدفوع' : 'غير مدفوع',
                $item->provider_name ?: 'غير معيّن',
                $item->technician_name ?: '—',
                $requestedAt,
            ];
        }

        $totalRow = [
            'الإجمالي',
            'عدد الطلبات: ' . $requests->count(),
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
        ];

        $filename = 'emergency-requests-' . date('Y-m-d') . '.xlsx';
        $generator = app(SimpleXlsxGenerator::class);

        return $generator->download(
            $filename,
            'طلبات الطوارئ',
            $columns,
            $rows,
            $totalRow
        );
    }

    /**
     * بناء استعلام طلبات الطوارئ المشترك بين شاشة العرض والتصدير مع جميع الفلاتر.
     *
     * @param array<string, mixed> $input
     * @param string $locale
     * @return Builder
     */
    private function buildIndexQuery(array $input, string $locale): Builder
    {
        $query = EmergencyRequest::query()
            ->with(['payments.status'])
            ->leftJoin('users', 'emergency_requests.resident_id', '=', 'users.id')
            ->leftJoin('homes', 'emergency_requests.home_id', '=', 'homes.id')
            ->leftJoin('emergency_types', 'emergency_requests.emergency_type_id', '=', 'emergency_types.id')
            ->leftJoin('emergency_type_translations', function ($join) use ($locale) {
                $join->on('emergency_types.id', '=', 'emergency_type_translations.emergency_type_id')
                    ->where('emergency_type_translations.locale', '=', $locale);
            })
            ->leftJoin('emergency_request_statuses', 'emergency_requests.status_id', '=', 'emergency_request_statuses.id')
            ->leftJoin('emergency_request_status_translations', function ($join) use ($locale) {
                $join->on('emergency_request_statuses.id', '=', 'emergency_request_status_translations.emergency_request_status_id')
                    ->where('emergency_request_status_translations.locale', '=', $locale);
            })
            ->leftJoin('emergency_provider_assignments', 'emergency_requests.id', '=', 'emergency_provider_assignments.emergency_request_id')
            ->leftJoin('provider_profiles', 'emergency_provider_assignments.provider_profile_id', '=', 'provider_profiles.id')
            ->leftJoin('users as technicians', 'emergency_requests.handled_by', '=', 'technicians.id')
            ->select(
                'emergency_requests.*',
                'users.name as resident_name',
                'users.phone as resident_phone',
                'homes.name as home_name',
                DB::raw("COALESCE(emergency_type_translations.name, emergency_types.code, 'طوارئ') as type_name"),
                DB::raw("COALESCE(emergency_request_status_translations.name, emergency_request_statuses.code, 'غير محدد') as status_name"),
                'emergency_request_statuses.code as status_code',
                'provider_profiles.company_name as provider_name',
                'provider_profiles.id as provider_profile_id',
                'emergency_provider_assignments.provider_contract_id',
                'technicians.id as technician_id',
                'technicians.name as technician_name',
                'technicians.phone as technician_phone'
            );

        if (!empty($input['q'])) {
            $term = trim((string) $input['q']);
            $query->where(function (Builder $q) use ($term) {
                $q->where('emergency_requests.reference', 'like', "%{$term}%")
                    ->orWhere('emergency_requests.contact_phone', 'like', "%{$term}%")
                    ->orWhere('users.name', 'like', "%{$term}%")
                    ->orWhere('users.phone', 'like', "%{$term}%")
                    ->orWhere('homes.name', 'like', "%{$term}%")
                    ->orWhere('emergency_requests.location_details', 'like', "%{$term}%")
                    ->orWhere('emergency_requests.description', 'like', "%{$term}%");
            });
        }

        if (!empty($input['resident_home_id'])) {
            $query->where('emergency_requests.home_id', (int) $input['resident_home_id']);
        }

        if (!empty($input['emergency_type_id'])) {
            $query->where('emergency_requests.emergency_type_id', (int) $input['emergency_type_id']);
        }

        if (!empty($input['status_id'])) {
            $query->where('emergency_requests.status_id', (int) $input['status_id']);
        }

        // فلترة حالة الدفع (مدفوع افتراضياً / غير مدفوع عبر الفلتر)
        $paymentStatus = !empty($input['payment_status']) ? $input['payment_status'] : 'paid';
        $query->filterPaymentStatus($paymentStatus);

        if (!empty($input['provider_id'])) {
            if ($input['provider_id'] === 'unassigned') {
                $query->whereNull('emergency_provider_assignments.provider_profile_id');
            } elseif (ctype_digit((string) $input['provider_id'])) {
                $query->where('emergency_provider_assignments.provider_profile_id', (int) $input['provider_id']);
            }
        }

        if (!empty($input['technician_id'])) {
            if ($input['technician_id'] === 'unassigned') {
                $query->whereNull('emergency_requests.handled_by');
            } elseif (ctype_digit((string) $input['technician_id'])) {
                $query->where('emergency_requests.handled_by', (int) $input['technician_id']);
            }
        }

        if (!empty($input['date_from'])) {
            $query->where('emergency_requests.requested_at', '>=', $input['date_from'] . ' 00:00:00');
        }

        if (!empty($input['date_to'])) {
            $query->where('emergency_requests.requested_at', '<=', $input['date_to'] . ' 23:59:59');
        }

        return $query;
    }

    /**
     * تنفيذ التغيير داخل معاملة؛ الحدث لا يخرج إلا بعد نجاح الحفظ.
     * @param array $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function update(array $input, User|\App\Modules\Identity\Models\Admin|null $actor, int $requestId): mixed
    {
        return DB::transaction(function () use ($input, $actor, $requestId) {
            $result = $this->performUpdate($input, $actor, $requestId);
            DB::afterCommit(fn () => event(new EmergenciesChanged(Operation::AdminEmergencyAdminUpdate, $actor?->id)));
            return $result;
        });
    }

    /**
     * قواعد العملية؛ المعاملة والتبليغ مسؤولية المدخل العام للخدمة.
     * @param array $input
     * @param User|\App\Modules\Identity\Models\Admin|null $actor
     * @param int $requestId
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    private function performUpdate(array $input, User|\App\Modules\Identity\Models\Admin|null $actor, int $requestId): mixed
    {
        $data = $input;

        $emergency = EmergencyRequest::query()->where('id', $requestId)->first();
        DomainViolation::unless($emergency, FailureReason::NotFound);

        
        $status = EmergencyRequestStatus::query()->where('id', $data['status_id'])->first();
        $assignment = EmergencyProviderAssignment::query()->where('emergency_request_id', $emergency->id)->first();
        $providerId = $data['provider_profile_id'] ?? $assignment?->provider_profile_id;
        $contract = null;

        $hasTechnician = array_key_exists('technician_id', $data) || array_key_exists('handled_by', $data);
        $technicianId = null;
        if ($hasTechnician) {
            $rawTech = $data['technician_id'] ?? $data['handled_by'] ?? null;
            if ($rawTech !== null && $rawTech !== '' && $rawTech !== 'unassign') {
                $technicianId = (int) $rawTech;
                $techUser = User::query()->where('id', $technicianId)->where('is_technician', true)->first();
                DomainViolation::unless($techUser, FailureReason::InvalidInput, __('Selected technician is invalid.'));
                if (!$providerId && $techUser->provider_profile_id) {
                    $providerId = (int) $techUser->provider_profile_id;
                }
                if ($providerId && $techUser->provider_profile_id && (int) $techUser->provider_profile_id !== (int) $providerId) {
                    throw ValidationException::withMessages(['technician_id' => __('The selected technician does not belong to the chosen provider.')]);
                }
            } else {
                $technicianId = null;
            }
        }

        $emergency->loadMissing('payments.status');
        $isPaid = $emergency->paymentState() === 'paid';
        $assigningNewProvider = !empty($data['provider_profile_id']) && (int) $data['provider_profile_id'] !== (int) ($assignment?->provider_profile_id ?? 0);
        $assigningNewTechnician = $hasTechnician && $technicianId !== null && (int) $technicianId !== (int) ($emergency->handled_by ?? 0);
        if (!$isPaid && ($assigningNewProvider || $assigningNewTechnician)) {
            throw ValidationException::withMessages([
                'payment_status' => __('Cannot assign a provider or technician to an unpaid order.'),
            ]);
        }

        if ($providerId) {
            $provider = ProviderProfile::query()->where('id', $providerId)->where('is_approved', true)->first();
            DomainViolation::unless($provider, FailureReason::InvalidInput, __('Choose an approved provider.'));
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

        if ($status->code === EmergencyStatusCode::Assigned->value && !$providerId) {
            throw ValidationException::withMessages(['provider_profile_id' => __('Select a provider before assignment.')]);
        }
        if ($status->code === EmergencyStatusCode::Resolved->value && (!$providerId || ($data['gross_amount'] ?? null) === null)) {
            throw ValidationException::withMessages(['gross_amount' => __('Assign a provider and enter the final amount before resolving.')]);
        }

        DB::transaction(function () use ($input, $actor, $requestId, $emergency, $data, $status, $providerId, $contract, $assignment, $hasTechnician, $technicianId) {
            if ($providerId && $contract) {
                EmergencyProviderAssignment::query()->updateOrCreate(
                    ['emergency_request_id' => $requestId],
                    [
                        'provider_profile_id' => $providerId,
                        'provider_contract_id' => $contract->id,
                        ...\App\Core\AdminActor::attributes($actor, 'assigned_by'),
                        'assigned_at' => $assignment?->assigned_at ?? now(),
                        'completed_at' => $status->code === EmergencyStatusCode::Resolved->value ? now() : null,
                        'provider_note' => $data['note'] ?? null,
                        'updated_at' => now(),
                        'created_at' => $assignment?->created_at ?? now(),
                    ]
                );
            }
            $emergencyUpdate = [
                'status_id' => $status->id,
                'admin_handled_by' => $actor instanceof Admin ? $actor->id : null,
                'dispatched_at' => in_array($status->code, [EmergencyStatusCode::Assigned->value, EmergencyStatusCode::OnTheWay->value, EmergencyStatusCode::Resolved->value], true) ? ($emergency->dispatched_at ?? now()) : null,
                'resolved_at' => $status->code === EmergencyStatusCode::Resolved->value ? now() : null,
                'updated_at' => now(),
            ];
            if ($hasTechnician) {
                $emergencyUpdate['handled_by'] = $technicianId;
            }
            EmergencyRequest::query()->where('id', $requestId)->update($emergencyUpdate);
            EmergencyRequestUpdate::query()->create([
                'emergency_request_id' => $requestId,
                'status_id' => $status->id,
                ...\App\Core\AdminActor::attributes($actor, 'updated_by'),
                'note' => $data['note'] ?? null,
                'created_at' => now(),
            ]);

            if ($status->code === EmergencyStatusCode::Resolved->value && $providerId && $contract) {
                $this->commissions->record(CommissionSource::Emergency, $requestId, $contract,
                    (int) $providerId, (float) $data['gross_amount'], $actor?->id);
            }

            $overstaySvc = app(\App\Modules\Notifications\Services\TechnicianOverstayService::class);
            $prevTechId = $emergency->handled_by ? (int) $emergency->handled_by : null;
            $effectiveTechId = $hasTechnician ? ($technicianId ? (int) $technicianId : null) : $prevTechId;
            if ($prevTechId && $prevTechId !== $effectiveTechId) {
                $overstaySvc->cancelMonitoring('emergency', $requestId, $prevTechId);
            }
            if ($status->code === EmergencyStatusCode::OnTheWay->value && $effectiveTechId) {
                $techModel = \App\Modules\Identity\Models\User::query()->find($effectiveTechId);
                if ($techModel) {
                    $emergency->loadMissing('home');
                    $overstaySvc->startMonitoring($techModel, $emergency->home, 'emergency', $requestId);
                }
            } elseif ($status->code === EmergencyStatusCode::Resolved->value) {
                $overstaySvc->markOrderClosed('emergency', $requestId);
            } elseif ($status->code === EmergencyStatusCode::Cancelled->value) {
                $overstaySvc->cancelMonitoring('emergency', $requestId);
            }

            if ($hasTechnician && $technicianId && (int) $emergency->handled_by !== (int) $technicianId) {
                DB::afterCommit(function () use ($requestId, $technicianId): void {
                    $fresh = EmergencyRequest::query()->find($requestId);
                    if ($fresh) {
                        app(EmergencyAutoAssignmentService::class)->notifyTechnician($fresh, (int) $technicianId);
                    }
                });
            }
        });

        return __('Emergency request updated.');
    }
}
