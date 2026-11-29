<?php

namespace App\Modules\Bookings\Services;

use App\Core\AdminActor;
use App\Core\Enums\FailureReason;
use App\Core\Exceptions\DomainViolation;
use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Enums\Operation;
use App\Modules\Bookings\Events\BookingsChanged;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingProviderAssignment;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Bookings\Models\BookingStatusTranslation;
use App\Modules\Bookings\Models\BookingStatusHistory;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\SMS;
use App\Modules\Notifications\Models\NotificationType;
use App\Modules\Notifications\Models\ResidentNotification;
use App\Modules\Providers\Enums\CommissionSource;
use App\Modules\Providers\Models\ProviderContract;
use App\Modules\Providers\Services\CommissionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/** قواعد عمل طلبات الفنيين المعتمدين؛ لا تعتمد على طلبات أو استجابات HTTP. */
class ApiTechnicianBookingService
{
    public function __construct(
        private readonly CommissionService $commissions,
        private readonly BookingMediaStorage $mediaStorage
    ) {
    }

    /**
     * إرجاع قائمة الحالات المتاحة للطلبات مع ترجمة التسميات.
     * @return array<string, mixed>
     */
    public function statuses(): array
    {
        $locale = app()->getLocale();

        $statuses = BookingStatus::query()
            ->with('translations')
            ->orderBy('id')
            ->get()
            ->map(fn (BookingStatus $status) => [
                'id' => $status->id,
                'code' => $status->code,
                'name' => $this->formatStageName($status->code, $locale),
            ])
            ->values();

        return [
            'status' => true,
            'data' => $statuses,
        ];
    }

    /**
     * إرجاع قائمة الطلبات المسندة إلى الفني الحالي مع دعم الفلترة والتقسيم.
     * @param array $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function index(array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $query = Booking::query()
            ->with([
                'service.translations',
                'subService.translations',
                'status.translations',
                'resident',
                'home.city',
                'residentHome',
                'bookingMedia',
            ])
            ->where('technician_id', $actor->id);

        if (!empty($input['status_id'])) {
            $query->where('booking_status_id', (int) $input['status_id']);
        }

        if (!empty($input['status_code'])) {
            $query->whereHas('status', fn ($q) => $q->where('code', $input['status_code']));
        }

        $tab = $input['tab'] ?? null;
        $scope = $input['scope'] ?? null;

        $isAcceptedAndStarted = !empty($input['accepted_and_started'])
            || !empty($input['ongoing'])
            || !empty($input['tasks'])
            || !empty($input['my_tasks'])
            || in_array($tab, ['tasks', 'my_tasks', 'ongoing', 'accepted_and_started'], true)
            || in_array($scope, ['tasks', 'my_tasks', 'ongoing', 'accepted_and_started'], true);

        $isOnlyStarted = !empty($input['started']) || !empty($input['only_started']) || ($tab === 'started');
        $isDelegateAccepted = !empty($input['delegate_accepted'])
            || !empty($input['is_delegate_accepted'])
            || !empty($input['accepted_by_delegate'])
            || !empty($input['accepted'])
            || !empty($input['only_accepted'])
            || in_array($tab, ['delegate_accepted', 'accepted_by_delegate', 'accepted'], true)
            || in_array($scope, ['delegate_accepted', 'accepted_by_delegate', 'accepted'], true);

        $isPendingOnly = !empty($input['pending'])
            || !empty($input['available'])
            || in_array($tab, ['pending', 'available', 'new'], true)
            || in_array($scope, ['pending', 'available', 'new'], true);

        // 1. فلترة الحالات
        if ($tab === 'completed' || $scope === 'completed') {
            $query->whereHas('status', fn ($q) => $q->where('code', BookingStatusCode::Completed->value));
        } elseif ($tab === 'all' || $scope === 'all') {
            // استعراض جميع الحالات دون استثناء
        } elseif ($isPendingOnly) {
            // الطلبات المتاحة والمعلقة فقط بانتظار قبول أو اعتذار الفني (شاشة الطلبات المتاحة)
            $query->whereHas('status', fn ($q) => $q->where('code', BookingStatusCode::Pending->value));
        } elseif ($isDelegateAccepted) {
            // فلاج الطلبات المقبولة من قبل المندوب فقط (بانتظار البدء)
            $query->whereHas('status', fn ($q) => $q->whereIn('code', [
                BookingStatusCode::DelegateAccepted->value,
                BookingStatusCode::Confirmed->value,
            ]));
        } elseif ($isOnlyStarted) {
            $query->whereHas('status', fn ($q) => $q->where('code', BookingStatusCode::InProgress->value));
        } elseif ($isAcceptedAndStarted) {
            // فلاج الطلبات المقبولة والتي تم البدء فيها فقط من قبل الفني (يستثني pending المعلقة ويستثني المكتملة)
            $query->whereHas('status', fn ($q) => $q->whereIn('code', [
                BookingStatusCode::Confirmed->value,
                BookingStatusCode::DelegateAccepted->value,
                BookingStatusCode::InProgress->value,
            ]));
        } else {
            // الافتراضي للشاشة الرئيسية والطلبات المتاحة (active / home / today أو بدون تحديد تبويب)
            if (empty($input['status_id']) && empty($input['status_code'])) {
                $query->whereHas('status', fn ($q) => $q->whereIn('code', [
                    BookingStatusCode::Pending->value,
                    BookingStatusCode::Confirmed->value,
                    BookingStatusCode::DelegateAccepted->value,
                    BookingStatusCode::InProgress->value,
                ]));
            }
        }

        // 2. فلترة طلبات اليوم (الشاشة الرئيسية / فلاج اليوم)
        $filterToday = !empty($input['today'])
            || !empty($input['is_today'])
            || in_array($tab, ['today', 'home'], true)
            || in_array($scope, ['today', 'home'], true);

        if ($filterToday) {
            $today = \Illuminate\Support\Carbon::today()->toDateString();
            $query->where(function ($q) use ($today) {
                $q->whereDate('scheduled_at', $today)
                  ->orWhere(function ($sub) use ($today) {
                      $sub->whereNull('scheduled_at')->whereDate('created_at', $today);
                  });
            });
        }

        // 3. فلترة بتاريخ محدد
        if (!empty($input['date'])) {
            $targetDate = \Illuminate\Support\Carbon::parse($input['date'])->toDateString();
            $query->where(function ($q) use ($targetDate) {
                $q->whereDate('scheduled_at', $targetDate)
                  ->orWhere(function ($sub) use ($targetDate) {
                      $sub->whereNull('scheduled_at')->whereDate('created_at', $targetDate);
                  });
            });
        }

        $perPage = max(1, min((int) ($input['per_page'] ?? 15), 50));
        $page = $query->latest('id')->paginate($perPage);
        $locale = app()->getLocale();

        $items = $page->getCollection()->map(fn (Booking $booking) => $this->formatOrder($booking, $locale))->values();

        return [
            'status' => true,
            'data' => $items,
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
            ],
        ];
    }

    /**
     * إرجاع تفاصيل طلب محدد للفني.
     * @param int $bookingId
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function show(int $bookingId, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $booking = Booking::query()
            ->with([
                'service.translations',
                'subService.translations',
                'status.translations',
                'resident',
                'home.city',
                'residentHome',
                'bookingMedia',
                'statusHistory.status.translations',
            ])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $locale = app()->getLocale();

        return [
            'status' => true,
            'data' => $this->formatOrder($booking, $locale, true),
        ];
    }

    /**
     * توليد وإرسال رمز تحقق OTP للعميل لإنهاء الخدمة وتأكيدها.
     * @param int $bookingId
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function sendOtp(int $bookingId, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $booking = Booking::query()
            ->with(['resident', 'status'])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $statusCode = $booking->status?->code;
        $confirmableStatuses = [
            BookingStatusCode::Confirmed->value,
            BookingStatusCode::DelegateAccepted->value,
            BookingStatusCode::InProgress->value,
        ];

        DomainViolation::unless(
            in_array($statusCode, $confirmableStatuses, true),
            FailureReason::Conflict,
            __('Cannot send completion OTP for an order that is not active.')
        );

        $resident = $booking->resident;
        DomainViolation::unless($resident && !empty($resident->phone), FailureReason::InvalidInput, __('Client mobile number is missing.'));

        // توليد رمز التحقق
        $otp = (app()->environment('local', 'testing') || config('app.debug'))
            ? '542187'
            : str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        // حفظ الكود في Cache لمدة 15 دقيقة
        Cache::put('order_completion_otp_' . $bookingId, $otp, now()->addMinutes(15));

        // محاولة إرسال الرسالة النصية
        try {
            SMS::send($resident->phone, "رمز تأكيد إتمام الخدمة للطلب #{$bookingId} مع الفني هو: {$otp}");
        } catch (\Throwable $e) {
            Log::warning('Failed to send completion OTP SMS', [
                'booking_id' => $bookingId,
                'phone' => $resident->phone,
                'error' => $e->getMessage(),
            ]);
        }

        // إنشاء إشعار داخل التطبيق للساكن
        $typeId = NotificationType::query()->where('code', 'booking_status_changed')->value('id');
        if ($typeId) {
            ResidentNotification::query()->create([
                'user_id' => $resident->id,
                'notification_type_id' => $typeId,
                'reference_type' => 'booking',
                'reference_id' => $bookingId,
                'title' => __('Service completion OTP'),
                'body' => __('Your completion OTP for order #:id is: :otp', [
                    'id' => $bookingId,
                    'otp' => $otp,
                ]),
                'read_at' => null,
            ]);
        }

        $response = [
            'status' => true,
            'message' => __('Verification OTP sent to client successfully.'),
            'data' => [
                'booking_id' => $bookingId,
                'client_phone' => $resident->phone,
                'expires_in_minutes' => 15,
            ],
        ];

        if (app()->environment('local', 'testing') || config('app.debug')) {
            $response['data']['otp'] = $otp;
        }

        return $response;
    }

    /**
     * تأكيد إنهاء الطلب برفع صورة العمل المنفذ والتحقق من OTP العميل.
     * @param int $bookingId
     * @param array $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function confirmOrder(int $bookingId, array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $booking = Booking::query()
            ->with(['resident', 'status', 'serviceProvider', 'assignment'])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $statusCode = $booking->status?->code;
        $confirmableStatuses = [
            BookingStatusCode::Confirmed->value,
            BookingStatusCode::DelegateAccepted->value,
            BookingStatusCode::InProgress->value,
        ];

        DomainViolation::unless(
            in_array($statusCode, $confirmableStatuses, true),
            FailureReason::Conflict,
            __('This order cannot be completed in its current status.')
        );

        // التحقق من صحة OTP العميل
        $cachedOtp = Cache::get('order_completion_otp_' . $bookingId);
        $enteredOtp = trim((string) ($input['otp'] ?? ''));

        $isMatch = (is_string($cachedOtp) && hash_equals($cachedOtp, $enteredOtp))
            || ((app()->environment('local', 'testing') || config('app.debug')) && hash_equals('542187', $enteredOtp));

        if (!$isMatch) {
            throw ValidationException::withMessages([
                'otp' => __('رمز التحقق من العميل غير صحيح أو منتهي الصلاحية.'),
            ]);
        }

        // مسح رمز التحقق بعد استخدامه
        Cache::forget('order_completion_otp_' . $bookingId);

        $completedStatus = BookingStatus::query()
            ->where('code', BookingStatusCode::Completed->value)
            ->firstOrFail();

        return DB::transaction(function () use ($booking, $bookingId, $input, $actor, $completedStatus) {
            // حفظ صورة بعد العمل (image_after)
            $imageFile = $input['image_after'] ?? null;
            $media = null;
            if ($imageFile instanceof \Illuminate\Http\UploadedFile) {
                $media = $this->mediaStorage->store($booking, $imageFile, $actor, 'after');
            }

            // تحديث حالة الحجز إلى مكتمل
            $booking->update([
                'booking_status_id' => $completedStatus->id,
                'updated_at' => now(),
            ]);

            // تحديث وقت إتمام التكليف
            BookingProviderAssignment::query()->where('booking_id', $bookingId)->update([
                'completed_at' => now(),
                'updated_at' => now(),
            ]);

            // تسجيل حركة الحالة في السجل
            BookingStatusHistory::query()->create([
                'booking_id' => $bookingId,
                'booking_status_id' => $completedStatus->id,
                ...AdminActor::attributes($actor, 'changed_by'),
                'note' => $input['note'] ?? __('Completed by technician with client OTP confirmation.'),
                'created_at' => now(),
            ]);

            // إرسال إشعار للساكن باكتمال الخدمة
            if ($booking->resident_id) {
                $typeId = NotificationType::query()->where('code', 'booking_status_changed')->value('id');
                if ($typeId) {
                    ResidentNotification::query()->create([
                        'user_id' => $booking->resident_id,
                        'notification_type_id' => $typeId,
                        'reference_type' => 'booking',
                        'reference_id' => $bookingId,
                        'title' => __('Service completed'),
                        'body' => __('Your order #:id has been completed successfully.', ['id' => $bookingId]),
                        'read_at' => null,
                    ]);
                }
            }

            // حساب العمولة لمزود الخدمة في حال وجود عقد سارٍ
            $contractId = $booking->assignment?->provider_contract_id;
            $providerProfileId = $booking->service_provider_id ?? $booking->assignment?->provider_profile_id;
            if ($providerProfileId) {
                $contract = $contractId
                    ? ProviderContract::query()->find($contractId)
                    : ProviderContract::query()->where('provider_profile_id', $providerProfileId)
                        ->whereHas('status', fn ($query) => $query->where('code', \App\Modules\Providers\Enums\ContractStatusCode::Active->value))
                        ->whereDate('starts_on', '<=', today())
                        ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))
                        ->latest('starts_on')
                        ->first();

                if ($contract) {
                    $amount = (float) ($booking->total_amount ?? 0);
                    $this->commissions->record(
                        CommissionSource::Booking,
                        $bookingId,
                        $contract,
                        (int) $providerProfileId,
                        $amount,
                        $actor?->id
                    );
                }
            }

            DB::afterCommit(fn () => event(new BookingsChanged(Operation::ApiTechnicianConfirmOrder, $actor?->id)));

            $refreshed = $booking->fresh([
                'service.translations',
                'subService.translations',
                'status.translations',
                'resident',
                'home.city',
                'residentHome',
                'bookingMedia',
            ]);

            return [
                'status' => true,
                'message' => __('Order completed and confirmed successfully.'),
                'data' => [
                    'order' => $this->formatOrder($refreshed),
                    'after_image' => $media ? [
                        'id' => $media->id,
                        'url' => $media->url,
                        'kind' => $media->kind,
                    ] : null,
                ],
            ];
        });
    }

    /**
     * تحديث حالة الطلب من قبل الفني (مثلاً: الفني في الطريق أو تأكيد الإتمام).
     * @param int $bookingId
     * @param array $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function updateStatus(int $bookingId, array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $targetStatus = $input['status'];
        if ($targetStatus === BookingStatusCode::Completed->value) {
            return $this->confirmOrder($bookingId, $input, $actor);
        }

        $booking = Booking::query()
            ->with(['resident', 'status'])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $statusModel = BookingStatus::query()->where('code', $targetStatus)->firstOrFail();

        return DB::transaction(function () use ($booking, $bookingId, $input, $actor, $statusModel) {
            $booking->update([
                'booking_status_id' => $statusModel->id,
                'updated_at' => now(),
            ]);

            BookingStatusHistory::query()->create([
                'booking_id' => $bookingId,
                'booking_status_id' => $statusModel->id,
                ...AdminActor::attributes($actor, 'changed_by'),
                'note' => $input['note'] ?? __('Status updated by technician.'),
                'created_at' => now(),
            ]);

            if ($booking->resident_id) {
                $typeId = NotificationType::query()->where('code', 'booking_status_changed')->value('id');
                if ($typeId) {
                    $locale = app()->getLocale();
                    $stageName = $this->formatStageName($statusModel->code, $locale);
                    ResidentNotification::query()->create([
                        'user_id' => $booking->resident_id,
                        'notification_type_id' => $typeId,
                        'reference_type' => 'booking',
                        'reference_id' => $bookingId,
                        'title' => __('Booking status updated'),
                        'body' => __('Your order #:id status changed to: :status', [
                            'id' => $bookingId,
                            'status' => $stageName,
                        ]),
                        'read_at' => null,
                    ]);
                }
            }

            DB::afterCommit(fn () => event(new BookingsChanged(Operation::ApiTechnicianUpdateStatus, $actor?->id)));

            $refreshed = $booking->fresh([
                'service.translations',
                'subService.translations',
                'status.translations',
                'resident',
                'home.city',
                'residentHome',
                'bookingMedia',
            ]);

            return [
                'status' => true,
                'message' => __('Order status updated successfully.'),
                'data' => [
                    'order' => $this->formatOrder($refreshed),
                ],
            ];
        });
    }

    /**
     * قبول الفني للطلب المسند إليه.
     * @param int $bookingId
     * @param array $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function acceptOrder(int $bookingId, array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $booking = Booking::query()
            ->with(['resident', 'status'])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $acceptedStatus = $this->getOrCreateBookingStatus(BookingStatusCode::DelegateAccepted->value);

        return DB::transaction(function () use ($booking, $bookingId, $input, $actor, $acceptedStatus) {
            $booking->update([
                'booking_status_id' => $acceptedStatus->id,
                'updated_at' => now(),
            ]);

            BookingStatusHistory::query()->create([
                'booking_id' => $bookingId,
                'booking_status_id' => $acceptedStatus->id,
                ...AdminActor::attributes($actor, 'changed_by'),
                'note' => $input['note'] ?? __('Order accepted by technician/delegate.'),
                'created_at' => now(),
            ]);

            if ($booking->resident_id) {
                $typeId = NotificationType::query()->where('code', 'booking_status_changed')->value('id');
                if ($typeId) {
                    $locale = app()->getLocale();
                    $stageName = $this->formatStageName($acceptedStatus->code, $locale);
                    ResidentNotification::query()->create([
                        'user_id' => $booking->resident_id,
                        'notification_type_id' => $typeId,
                        'reference_type' => 'booking',
                        'reference_id' => $bookingId,
                        'title' => __('Order accepted'),
                        'body' => __('Your order #:id has been accepted by technician/delegate.', ['id' => $bookingId]),
                        'read_at' => null,
                    ]);
                }
            }

            DB::afterCommit(fn () => event(new BookingsChanged(Operation::ApiTechnicianAcceptOrder, $actor?->id)));

            $refreshed = $booking->fresh([
                'service.translations',
                'subService.translations',
                'status.translations',
                'resident',
                'home.city',
                'residentHome',
                'bookingMedia',
            ]);

            return [
                'status' => true,
                'message' => __('Order accepted successfully.'),
                'data' => [
                    'order' => $this->formatOrder($refreshed),
                ],
            ];
        });
    }

    /**
     * اعتذار / رفض الفني للطلب المسند إليه.
     * @param int $bookingId
     * @param array $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function declineOrder(int $bookingId, array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $booking = Booking::query()
            ->with(['resident', 'status'])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $reason = $input['reason'] ?? $input['note'] ?? __('Assignment declined by technician.');
        $rejectedStatus = $this->getOrCreateBookingStatus(BookingStatusCode::DelegateRejected->value);

        return DB::transaction(function () use ($booking, $bookingId, $actor, $reason, $rejectedStatus) {
            // تحديث حالة الطلب إلى (تم الرفض من قبل المندوب) وإلغاء إسناد الفني
            $booking->update([
                'booking_status_id' => $rejectedStatus->id,
                'technician_id' => null,
                'updated_at' => now(),
            ]);

            BookingStatusHistory::query()->create([
                'booking_id' => $bookingId,
                'booking_status_id' => $rejectedStatus->id,
                ...AdminActor::attributes($actor, 'changed_by'),
                'note' => __('Technician :name declined order. Reason: :reason', [
                    'name' => $actor->name,
                    'reason' => $reason,
                ]),
                'created_at' => now(),
            ]);

            DB::afterCommit(fn () => event(new BookingsChanged(Operation::ApiTechnicianDeclineOrder, $actor?->id)));

            return [
                'status' => true,
                'message' => __('Order declined and unassigned successfully.'),
                'data' => [
                    'booking_id' => $bookingId,
                    'is_assigned' => false,
                    'reason' => $reason,
                ],
            ];
        });
    }

    /**
     * بدء تنفيذ الطلب ورفع صورة قبل العمل (image_before).
     * @param int $bookingId
     * @param array $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function startOrder(int $bookingId, array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $booking = Booking::query()
            ->with(['resident', 'status'])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $inProgressStatus = BookingStatus::query()->where('code', BookingStatusCode::InProgress->value)->firstOrFail();

        return DB::transaction(function () use ($booking, $bookingId, $input, $actor, $inProgressStatus) {
            $imageFile = $input['image_before'] ?? null;
            $media = null;
            if ($imageFile instanceof \Illuminate\Http\UploadedFile) {
                $media = $this->mediaStorage->store($booking, $imageFile, $actor, 'before');
            }

            $booking->update([
                'booking_status_id' => $inProgressStatus->id,
                'updated_at' => now(),
            ]);

            BookingStatusHistory::query()->create([
                'booking_id' => $bookingId,
                'booking_status_id' => $inProgressStatus->id,
                ...AdminActor::attributes($actor, 'changed_by'),
                'note' => $input['note'] ?? __('Order started by technician with before work image.'),
                'created_at' => now(),
            ]);

            if ($booking->resident_id) {
                $typeId = NotificationType::query()->where('code', 'booking_status_changed')->value('id');
                if ($typeId) {
                    $locale = app()->getLocale();
                    $stageName = $this->formatStageName($inProgressStatus->code, $locale);
                    ResidentNotification::query()->create([
                        'user_id' => $booking->resident_id,
                        'notification_type_id' => $typeId,
                        'reference_type' => 'booking',
                        'reference_id' => $bookingId,
                        'title' => __('Technician started work'),
                        'body' => __('Technician has started work on order #:id.', ['id' => $bookingId]),
                        'read_at' => null,
                    ]);
                }
            }

            DB::afterCommit(fn () => event(new BookingsChanged(Operation::ApiTechnicianStartOrder, $actor?->id)));

            $refreshed = $booking->fresh([
                'service.translations',
                'subService.translations',
                'status.translations',
                'resident',
                'home.city',
                'residentHome',
                'bookingMedia',
            ]);

            return [
                'status' => true,
                'message' => __('Order started successfully with before image.'),
                'data' => [
                    'order' => $this->formatOrder($refreshed),
                    'before_image' => $media ? [
                        'id' => $media->id,
                        'url' => $media->url,
                        'kind' => $media->kind,
                    ] : null,
                ],
            ];
        });
    }

    /**
     * تشكيل كائن الطلب للعرض في الـ API.
     * @param Booking $booking
     * @param string|null $locale
     * @param bool $detailed
     * @return array<string, mixed>
     */
    private function formatOrder(Booking $booking, ?string $locale = null, bool $detailed = false): array
    {
        $locale = $locale ?: app()->getLocale();
        $code = $booking->status?->code ?? 'pending';
        $stageName = $this->formatStageName($code, $locale);
        $resident = $booking->resident;
        $home = $booking->home;
        $residentHome = $booking->residentHome;

        $beforeMedia = $booking->bookingMedia->where('kind', 'before')->values();
        $afterMedia = $booking->bookingMedia->where('kind', 'after')->values();

        $result = [
            'id' => $booking->id,
            'order_number' => '#' . $booking->id,
            'service_id' => $booking->service_id,
            'service_code' => $booking->service?->code,
            'service_name' => $booking->service?->translations->firstWhere('locale', $locale)?->name ?? $booking->service?->code,
            'sub_service_id' => $booking->sub_service_id,
            'sub_service_code' => $booking->subService?->code,
            'sub_service_name' => $booking->subService?->translations->firstWhere('locale', $locale)?->name ?? $booking->subService?->code,
            'status' => [
                'id' => $booking->booking_status_id,
                'code' => $code,
                'name' => $stageName,
            ],
            'client' => $resident ? [
                'id' => $resident->id,
                'name' => $resident->name,
                'phone' => $resident->phone,
                'mobile' => $resident->phone,
            ] : null,
            'home' => $home ? [
                'id' => $home->id,
                'name' => $home->name,
                'address' => $home->address,
                'city_name' => $home->city?->translations->firstWhere('locale', $locale)?->name ?? $home->city?->code,
                'unit_label' => $residentHome?->unit_label,
                'floor_number' => $residentHome?->floor_number,
                'residence_type' => $residentHome?->residence_type,
            ] : null,
            'scheduled_at' => $booking->scheduled_at,
            'total_amount' => $booking->total_amount,
            'notes' => $booking->notes,
            'can_accept' => in_array($code, [BookingStatusCode::Pending->value, BookingStatusCode::Confirmed->value, BookingStatusCode::DelegateRejected->value], true) && $booking->technician_id,
            'can_start' => in_array($code, [BookingStatusCode::Pending->value, BookingStatusCode::Confirmed->value, BookingStatusCode::DelegateAccepted->value], true),
            'can_confirm' => in_array($code, [BookingStatusCode::Confirmed->value, BookingStatusCode::DelegateAccepted->value, BookingStatusCode::InProgress->value], true),
            'is_accepted' => in_array($code, [BookingStatusCode::DelegateAccepted->value, BookingStatusCode::Confirmed->value], true),
            'is_started' => $code === BookingStatusCode::InProgress->value,
            'has_before_image' => $beforeMedia->isNotEmpty(),
            'has_after_image' => $afterMedia->isNotEmpty(),
            'before_images' => $beforeMedia->map(fn ($m) => [
                'id' => $m->id,
                'url' => $m->url,
                'kind' => $m->kind,
            ])->values(),
            'after_images' => $afterMedia->map(fn ($m) => [
                'id' => $m->id,
                'url' => $m->url,
                'kind' => $m->kind,
            ])->values(),
            'images' => $booking->bookingMedia->map(fn ($m) => [
                'id' => $m->id,
                'url' => $m->url,
                'kind' => $m->kind,
                'mime_type' => $m->mime_type,
                'size_bytes' => $m->size_bytes,
            ])->values(),
            'created_at' => $booking->created_at?->toIso8601String(),
        ];

        if ($detailed) {
            $result['status_history'] = $booking->statusHistory->map(fn ($history) => [
                'id' => $history->id,
                'status_code' => $history->status?->code,
                'status_name' => $this->formatStageName($history->status?->code, $locale),
                'note' => $history->note,
                'created_at' => $history->created_at?->toIso8601String(),
            ])->values();
        }

        return $result;
    }

    /**
     * ترجمة اسم المرحلة/الحالة بحسب تصميم التطبيق المعتمد.
     * @param ?string $code
     * @param string $locale
     * @return string
     */
    public function formatStageName(?string $code, string $locale = 'ar'): string
    {
        $code = $code ?? BookingStatusCode::Pending->value;
        $names = [
            BookingStatusCode::Pending->value => [
                'ar' => 'تم إرسال طلبك',
                'en' => 'Order Submitted',
                'ur' => 'آپ کا آرڈر جمع کر دیا گیا ہے',
            ],
            BookingStatusCode::Confirmed->value => [
                'ar' => 'تم قبول الطلب',
                'en' => 'Order Accepted',
                'ur' => 'آرڈر قبول کر لیا گیا ہے',
            ],
            BookingStatusCode::DelegateAccepted->value => [
                'ar' => 'تم القبول من قبل المندوب',
                'en' => 'Accepted by Delegate',
                'ur' => 'نمائندے کی طرف سے قبول کر لیا گیا',
            ],
            BookingStatusCode::DelegateRejected->value => [
                'ar' => 'تم الرفض من قبل المندوب',
                'en' => 'Rejected by Delegate',
                'ur' => 'نمائندے کی طرف سے مسترد کر دیا گیا',
            ],
            BookingStatusCode::InProgress->value => [
                'ar' => 'الفني في الطريق',
                'en' => 'Technician On The Way',
                'ur' => 'ٹیکنیشن راستے میں ہے',
            ],
            BookingStatusCode::Completed->value => [
                'ar' => 'اكتملت الخدمة',
                'en' => 'Service Completed',
                'ur' => 'سروس مکمل ہو گئی ہے',
            ],
            BookingStatusCode::Cancelled->value => [
                'ar' => 'تم إلغاء الحجز',
                'en' => 'Booking Cancelled',
                'ur' => 'بکنگ منسوخ کر دی گئی',
            ],
        ];

        return $names[$code][$locale] ?? ($names[$code]['ar'] ?? $code);
    }

    /**
     * إرجاع كائن الحالة أو إنشاؤه مع الترجمات إن لم يكن موجوداً.
     * @param string $code
     * @return BookingStatus
     */
    public function getOrCreateBookingStatus(string $code): BookingStatus
    {
        $status = BookingStatus::query()->where('code', $code)->first();
        if ($status) {
            return $status;
        }

        $names = [
            BookingStatusCode::DelegateAccepted->value => [
                'ar' => 'تم القبول من قبل المندوب',
                'en' => 'Accepted by delegate',
                'ur' => 'نمائندے کی طرف سے قبول',
            ],
            BookingStatusCode::DelegateRejected->value => [
                'ar' => 'تم الرفض من قبل المندوب',
                'en' => 'Rejected by delegate',
                'ur' => 'نمائندے کی طرف سے مسترد',
            ],
        ];

        $status = BookingStatus::query()->create(['code' => $code]);
        if (isset($names[$code])) {
            foreach ($names[$code] as $locale => $name) {
                BookingStatusTranslation::query()->updateOrCreate(
                    ['booking_status_id' => $status->id, 'locale' => $locale],
                    ['name' => $name]
                );
            }
        }

        return $status;
    }

    /**
     * التحقق من أن المستخدم فني معتمد.
     * @param ?User $actor
     * @return void
     */
    private function ensureTechnician(?User $actor): void
    {
        DomainViolation::unless($actor && (bool) $actor->is_technician, FailureReason::Forbidden, __('Access denied. Technicians only.'));
    }
}
