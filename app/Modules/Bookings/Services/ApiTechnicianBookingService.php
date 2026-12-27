<?php

namespace App\Modules\Bookings\Services;

use App\Core\AdminActor;
use App\Core\Enums\FailureReason;
use App\Core\Exceptions\DomainViolation;
use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Enums\Operation;
use App\Modules\Bookings\Events\BookingsChanged;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingAdditionalWork;
use App\Modules\Bookings\Models\BookingProviderAssignment;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Bookings\Models\BookingStatusTranslation;
use App\Modules\Bookings\Models\BookingStatusHistory;
use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Emergencies\Services\ApiTechnicianEmergencyService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\ApiAuthService;
use App\Modules\Identity\Services\SMS;
use App\Modules\Notifications\Models\NotificationType;
use App\Modules\Notifications\Models\ResidentNotification;
use App\Modules\Providers\Enums\CommissionSource;
use App\Modules\Providers\Models\ProviderContract;
use App\Modules\Providers\Services\CommissionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** قواعد عمل طلبات الفنيين المعتمدين؛ لا تعتمد على طلبات أو استجابات HTTP. */
class ApiTechnicianBookingService
{
    public function __construct(
        private readonly CommissionService $commissions,
        private readonly BookingMediaStorage $mediaStorage,
        private readonly ?ApiTechnicianEmergencyService $emergencyService = null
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
                'payments.status',
                'bookingAdditionalWork.status.translations',
                'bookingAdditionalWork.payments.status',
            ])
            ->where('technician_id', $actor->id);

        if (!empty($input['status_id'])) {
            $query->where('booking_status_id', (int) $input['status_id']);
        }

        if (!empty($input['status_code'])) {
            $query->whereHas('status', fn ($q) => $q->where('code', $input['status_code']));
        }

        if (!empty($input['status']) && empty($input['status_code'])) {
            $query->whereHas('status', fn ($q) => $q->where('code', $input['status']));
        }

        $tab = $input['tab'] ?? null;
        $scope = $input['scope'] ?? null;
        $statusParam = $input['status'] ?? ($input['status_code'] ?? null);

        $isAcceptedAndStarted = !empty($input['accepted_and_started'])
            || !empty($input['ongoing'])
            || !empty($input['tasks'])
            || !empty($input['my_tasks'])
            || in_array($tab, ['tasks', 'my_tasks', 'ongoing', 'accepted_and_started'], true)
            || in_array($scope, ['tasks', 'my_tasks', 'ongoing', 'accepted_and_started'], true);

        $isOnlyStarted = !empty($input['started']) || !empty($input['only_started']) || ($tab === 'started') || ($statusParam === BookingStatusCode::InProgress->value);
        $isDelegateAccepted = !empty($input['delegate_accepted'])
            || !empty($input['is_delegate_accepted'])
            || !empty($input['accepted_by_delegate'])
            || !empty($input['accepted'])
            || !empty($input['only_accepted'])
            || in_array($tab, ['delegate_accepted', 'accepted_by_delegate', 'accepted'], true)
            || in_array($scope, ['delegate_accepted', 'accepted_by_delegate', 'accepted'], true)
            || in_array($statusParam, [BookingStatusCode::DelegateAccepted->value], true);

        $isPendingOnly = !empty($input['pending'])
            || !empty($input['available'])
            || in_array($tab, ['pending', 'available', 'new'], true)
            || in_array($scope, ['pending', 'available', 'new'], true)
            || ($statusParam === BookingStatusCode::Pending->value);

        $isCompleted = !empty($input['completed'])
            || !empty($input['is_completed'])
            || in_array($tab, ['completed', 'done', 'finished'], true)
            || in_array($scope, ['completed', 'done', 'finished'], true)
            || ($statusParam === BookingStatusCode::Completed->value);

        // 1. فلترة الحالات
        if ($isCompleted) {
            $query->whereHas('status', fn ($q) => $q->where('code', BookingStatusCode::Completed->value));
        } elseif ($tab === 'all' || $scope === 'all' || $statusParam === 'all') {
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
            if (empty($input['status_id']) && empty($input['status_code']) && empty($input['status'])) {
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
                  ->orWhereDate('updated_at', $today)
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

        // 4. فلترة وترتيب بحسب الأقرب لموقع الفني (lat, long)
        $hasLat = isset($input['lat']) || isset($input['latitude']);
        $hasLng = isset($input['long']) || isset($input['lng']) || isset($input['longitude']);

        $techLat = null;
        $techLng = null;

        if ($hasLat && $hasLng) {
            app(ApiAuthService::class)->rememberTechnicianLocation($actor, $input);

            $techLat = (float) ($input['lat'] ?? $input['latitude']);
            $techLng = (float) ($input['long'] ?? $input['lng'] ?? $input['longitude']);

            $query->leftJoin('homes', 'bookings.home_id', '=', 'homes.id');

            // معادلة Haversine لحساب المسافة الجغرافية بالكيلومتر
            $haversine = "(6371 * acos(least(1.0, greatest(-1.0, 
                cos(radians({$techLat})) * cos(radians(homes.latitude)) * cos(radians(homes.longitude) - radians({$techLng})) + 
                sin(radians({$techLat})) * sin(radians(homes.latitude))
            ))))";

            $query->select('bookings.*')
                  ->selectRaw("round({$haversine}, 2) AS distance_km");

            // فلترة بنصف قطر بالكيلومتر إذا تم تمريره (radius أو max_distance)
            if (!empty($input['radius']) || !empty($input['max_distance'])) {
                $radius = (float) ($input['radius'] ?? $input['max_distance']);
                $query->whereRaw("{$haversine} <= {$radius}");
            }

            // ترتيب بالأقرب أولاً لموقع الفني (مع وضع الطلبات الخالية من الإحداثيات في النهاية)
            $query->orderByRaw("CASE WHEN homes.latitude IS NULL OR homes.longitude IS NULL THEN 1 ELSE 0 END ASC")
                  ->orderByRaw("{$haversine} ASC")
                  ->orderByDesc('bookings.id');
        } else {
            $query->latest('bookings.id');
        }

        $includeEmergencies = !empty($input['include_emergencies'])
            || !empty($input['with_emergencies'])
            || in_array($input['type'] ?? '', ['all', 'both', 'emergency', 'emergencies'], true);

        $onlyEmergencies = in_array($input['type'] ?? '', ['emergency', 'emergencies'], true);

        $perPage = max(1, min((int) ($input['per_page'] ?? 15), 50));
        $locale = app()->getLocale();

        if ($includeEmergencies) {
            $emergencyService = $this->emergencyService ?: app(ApiTechnicianEmergencyService::class);

            $emergencyQuery = EmergencyRequest::query()
                ->with([
                    'emergencyType.translations',
                    'status.translations',
                    'resident',
                    'home.city',
                    'residentHome',
                    'assignment.providerProfile',
                    'emergencyRequestUpdates',
                ])
                ->where(function ($q) use ($actor) {
                    $q->where('handled_by', $actor->id);
                    if ($actor->provider_profile_id) {
                        $q->orWhere(function ($sub) use ($actor) {
                            $sub->whereNull('handled_by')
                                ->whereHas('assignment', fn ($a) => $a->where('provider_profile_id', $actor->provider_profile_id));
                        });
                    }
                });

            if (!empty($input['status_id'])) {
                $emergencyQuery->where('status_id', (int) $input['status_id']);
            }

            if (!empty($input['status_code'])) {
                $emergencyQuery->whereHas('status', fn ($q) => $q->where('code', $input['status_code']));
            }

            if (!empty($input['status']) && empty($input['status_code'])) {
                $emergencyQuery->whereHas('status', fn ($q) => $q->where('code', $input['status']));
            }

            if ($isCompleted) {
                $emergencyQuery->whereHas('status', fn ($q) => $q->where('code', EmergencyStatusCode::Resolved->value));
            } elseif ($tab === 'all' || $scope === 'all' || $statusParam === 'all') {
                // استعراض جميع البلاغات
            } elseif ($isPendingOnly) {
                $emergencyQuery->whereHas('status', fn ($q) => $q->whereIn('code', [
                    EmergencyStatusCode::Received->value,
                    EmergencyStatusCode::Assigned->value,
                ]));
            } elseif ($isDelegateAccepted) {
                $emergencyQuery->whereHas('status', fn ($q) => $q->whereIn('code', [
                    EmergencyStatusCode::DelegateAccepted->value,
                    EmergencyStatusCode::Assigned->value,
                ]));
            } elseif ($isAcceptedAndStarted) {
                $emergencyQuery->whereHas('status', fn ($q) => $q->whereIn('code', [
                    EmergencyStatusCode::Assigned->value,
                    EmergencyStatusCode::DelegateAccepted->value,
                    EmergencyStatusCode::OnTheWay->value,
                ]));
            } else {
                if (empty($input['status_id']) && empty($input['status_code']) && empty($input['status'])) {
                    $emergencyQuery->whereHas('status', fn ($q) => $q->whereIn('code', [
                        EmergencyStatusCode::Received->value,
                        EmergencyStatusCode::Assigned->value,
                        EmergencyStatusCode::DelegateAccepted->value,
                        EmergencyStatusCode::OnTheWay->value,
                    ]));
                }
            }

            if ($filterToday) {
                $today = \Illuminate\Support\Carbon::today()->toDateString();
                $emergencyQuery->where(function ($q) use ($today) {
                    $q->whereDate('requested_at', $today)
                      ->orWhereDate('updated_at', $today)
                      ->orWhereDate('created_at', $today);
                });
            }

            if (!empty($input['date'])) {
                $targetDate = \Illuminate\Support\Carbon::parse($input['date'])->toDateString();
                $emergencyQuery->where(function ($q) use ($targetDate) {
                    $q->whereDate('requested_at', $targetDate)
                      ->orWhereDate('created_at', $targetDate);
                });
            }

            if ($hasLat && $hasLng) {
                $emergencyQuery->leftJoin('homes', 'emergency_requests.home_id', '=', 'homes.id');
                $emergencyQuery->select('emergency_requests.*')
                    ->selectRaw("round({$haversine}, 2) AS distance_km");

                if (!empty($input['radius']) || !empty($input['max_distance'])) {
                    $radius = (float) ($input['radius'] ?? $input['max_distance']);
                    $emergencyQuery->whereRaw("{$haversine} <= {$radius}");
                }

                $emergencyQuery->orderByRaw("CASE WHEN homes.latitude IS NULL OR homes.longitude IS NULL THEN 1 ELSE 0 END ASC")
                    ->orderByRaw("{$haversine} ASC")
                    ->orderByDesc('emergency_requests.id');
            } else {
                $emergencyQuery->latest('emergency_requests.id');
            }

            $currentPage = max(1, (int) ($input['page'] ?? 1));

            if ($onlyEmergencies) {
                $page = $emergencyQuery->paginate($perPage);
                $items = $page->getCollection()->map(
                    fn (EmergencyRequest $e) => $emergencyService->formatEmergency($e, $locale, false, $techLat, $techLng)
                )->values();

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

            $bookingsList = $query->get()->map(
                fn (Booking $b) => $this->formatOrder($b, $locale, false, $techLat, $techLng)
            );
            $emergenciesList = $emergencyQuery->get()->map(
                fn (EmergencyRequest $e) => $emergencyService->formatEmergency($e, $locale, false, $techLat, $techLng)
            );

            $merged = $bookingsList->concat($emergenciesList);

            if ($hasLat && $hasLng) {
                $sorted = $merged->sortBy([
                    fn ($a, $b) => ($a['distance_km'] === null) <=> ($b['distance_km'] === null),
                    fn ($a, $b) => ($a['distance_km'] ?? PHP_INT_MAX) <=> ($b['distance_km'] ?? PHP_INT_MAX),
                    fn ($a, $b) => ($b['id'] ?? 0) <=> ($a['id'] ?? 0),
                ])->values();
            } else {
                $sorted = $merged->sortByDesc(function ($item) {
                    return $item['completed_at'] ?? $item['updated_at'] ?? $item['created_at'] ?? '';
                })->values();
            }

            $total = $sorted->count();
            $items = $sorted->forPage($currentPage, $perPage)->values();
            $lastPage = max(1, (int) ceil($total / $perPage));

            return [
                'status' => true,
                'data' => $items,
                'meta' => [
                    'current_page' => $currentPage,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $total,
                ],
            ];
        }

        $page = $query->paginate($perPage);

        $items = $page->getCollection()->map(
            fn (Booking $booking) => $this->formatOrder($booking, $locale, false, $techLat, $techLng)
        )->values();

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
                'payments.status',
                'bookingAdditionalWork.status.translations',
                'bookingAdditionalWork.payments.status',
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

        $completedStatus = $this->getOrCreateBookingStatus(BookingStatusCode::Completed->value);

        return DB::transaction(function () use ($booking, $bookingId, $input, $actor, $completedStatus) {
            // حفظ صورة بعد العمل (image_after)
            $imageFile = $input['image_after'] ?? null;
            $media = null;
            if ($imageFile instanceof \Illuminate\Http\UploadedFile) {
                $media = $this->mediaStorage->store($booking, $imageFile, $actor, 'after');
            }

            // تحديث حالة الحجز إلى مكتمل وضمان بقاء الفني مسنداً
            $booking->update([
                'booking_status_id' => $completedStatus->id,
                'technician_id' => $booking->technician_id ?: $actor->id,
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

            app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
                ->markOrderClosed('booking', $bookingId);

            if ($booking->resident_id) {
                $residentNotifSvc = app(\App\Modules\Notifications\Services\ResidentNotificationService::class);
                $residentLocale = $residentNotifSvc->resolveResidentLocale($booking->resident);
                $residentNotifSvc->notifyBookingStatusChanged(
                    $booking,
                    __('Service completed', [], $residentLocale),
                    __('Your order #:id has been completed successfully.', ['id' => $bookingId], $residentLocale)
                );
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

            DB::afterCommit(function () use ($actor) {
                event(new BookingsChanged(Operation::ApiTechnicianConfirmOrder, $actor?->id));
                if ($actor?->id) {
                    Cache::forever("technician_manual_availability_{$actor->id}", true);
                }
            });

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

            if ($booking->resident_id && $statusModel->code !== BookingStatusCode::DelegateRejected->value) {
                $residentNotifSvc = app(\App\Modules\Notifications\Services\ResidentNotificationService::class);
                $residentLocale = $residentNotifSvc->resolveResidentLocale($booking->resident);
                $stageName = app(\App\Modules\Bookings\Services\ApiBookingService::class)
                    ->formatStageName($statusModel->code, $residentLocale);
                $residentNotifSvc->notifyBookingStatusChanged(
                    $booking,
                    __('Booking status updated', [], $residentLocale),
                    __('Your order #:id status changed to: :status', [
                        'id' => $bookingId,
                        'status' => $stageName,
                    ], $residentLocale)
                );
            }

            if ($statusModel->code === BookingStatusCode::InProgress->value) {
                app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
                    ->startMonitoring($actor, $booking->home, 'booking', $bookingId);
            } elseif ($statusModel->code === BookingStatusCode::Completed->value) {
                app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
                    ->markOrderClosed('booking', $bookingId);
            } elseif ($statusModel->code === BookingStatusCode::Cancelled->value) {
                app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
                    ->cancelMonitoring('booking', $bookingId);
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
     * إنشاء طلب عمل إضافي من الفني وإرسال إشعار للعميل للموافقة عليه.
     *
     * @param int $bookingId
     * @param array<string, mixed> $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function requestAdditionalWork(int $bookingId, array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $booking = Booking::query()
            ->with(['resident', 'status'])
            ->where('technician_id', $actor->id)
            ->whereKey($bookingId)
            ->first();

        DomainViolation::unless($booking, FailureReason::NotFound, __('Order not found or not assigned to you.'));

        $currentCode = $booking->status?->code;
        DomainViolation::rejectIf(
            in_array($currentCode, [BookingStatusCode::Completed->value, BookingStatusCode::Cancelled->value], true),
            FailureReason::InvalidInput,
            __('Additional work cannot be requested for completed or cancelled orders.')
        );

        $pendingStatusId = BookingStatus::query()
            ->where('code', BookingStatusCode::Pending->value)
            ->value('id');
        DomainViolation::unless($pendingStatusId, FailureReason::Configuration, __('Booking pending status is not configured.'));

        $work = DB::transaction(function () use ($booking, $input, $actor, $pendingStatusId) {
            $reference = 'AW-' . $booking->id . '-' . strtoupper(Str::random(6));

            $created = BookingAdditionalWork::query()->create([
                'booking_id' => $booking->id,
                'provider_id' => $actor->id,
                'reference' => $reference,
                'description' => trim((string) $input['description']),
                'amount' => round((float) $input['amount'], 2),
                'status_id' => $pendingStatusId,
                'approved_at' => null,
            ]);

            $created->load('status.translations');

            DB::afterCommit(function () use ($booking, $created): void {
                app(\App\Modules\Notifications\Services\ResidentNotificationService::class)
                    ->notifyAdditionalWorkRequested($booking, $created);
                event(new BookingsChanged(Operation::ApiTechnicianUpdateStatus, $booking->technician_id));
            });

            return $created;
        });

        $locale = app()->getLocale();

        return [
            'status' => true,
            'message' => __('Additional work request sent to customer for approval.'),
            'data' => $work->toApiArray($locale),
        ];
    }

    /**
     * عرض طلبات العمل الإضافي للفني (لجميع طلباته أو لطلب محدد).
     *
     * @param ?int $bookingId
     * @param array<string, mixed> $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function additionalWorks(?int $bookingId, array $input, ?User $actor): array
    {
        $this->ensureTechnician($actor);

        $query = BookingAdditionalWork::query()
            ->with(['status.translations', 'payments.status'])
            ->latest('id');

        if ($bookingId !== null) {
            $exists = Booking::query()->where('technician_id', $actor->id)->whereKey($bookingId)->exists();
            DomainViolation::unless($exists, FailureReason::NotFound, __('Order not found or not assigned to you.'));
            $query->where('booking_id', $bookingId);
        } else {
            $query->where(function ($q) use ($actor) {
                $q->where('provider_id', $actor->id)
                  ->orWhereHas('booking', fn ($bq) => $bq->where('technician_id', $actor->id));
            });

            if (!empty($input['booking_id'])) {
                $query->where('booking_id', (int) $input['booking_id']);
            }
        }

        if (!empty($input['status_code'])) {
            $query->whereHas('status', fn ($q) => $q->where('code', $input['status_code']));
        }

        $locale = app()->getLocale();

        return [
            'status' => true,
            'data' => $query->get()->map(fn (BookingAdditionalWork $w) => $w->toApiArray($locale))->values(),
        ];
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
                $residentNotifSvc = app(\App\Modules\Notifications\Services\ResidentNotificationService::class);
                $residentLocale = $residentNotifSvc->resolveResidentLocale($booking->resident);
                $stageName = app(\App\Modules\Bookings\Services\ApiBookingService::class)
                    ->formatStageName(BookingStatusCode::DelegateAccepted->value, $residentLocale);
                $residentNotifSvc->notifyBookingStatusChanged(
                    $booking,
                    __('Booking status updated', [], $residentLocale),
                    __('Your booking #:id is now: :status', [
                        'id' => $bookingId,
                        'status' => $stageName,
                    ], $residentLocale)
                );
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

            app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
                ->startMonitoring($actor, $booking->home, 'booking', $bookingId);

            if ($booking->resident_id) {
                $residentNotifSvc = app(\App\Modules\Notifications\Services\ResidentNotificationService::class);
                $residentLocale = $residentNotifSvc->resolveResidentLocale($booking->resident);
                $residentNotifSvc->notifyBookingStatusChanged(
                    $booking,
                    __('Technician started work', [], $residentLocale),
                    __('Technician has started work on order #:id.', ['id' => $bookingId], $residentLocale)
                );
            }

            DB::afterCommit(function () use ($actor) {
                event(new BookingsChanged(Operation::ApiTechnicianStartOrder, $actor?->id));
                if ($actor?->id) {
                    Cache::forever("technician_manual_availability_{$actor->id}", false);
                }
            });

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
     * @param float|null $techLat
     * @param float|null $techLng
     * @return array<string, mixed>
     */
    private function formatOrder(
        Booking $booking,
        ?string $locale = null,
        bool $detailed = false,
        ?float $techLat = null,
        ?float $techLng = null
    ): array {
        $locale = $locale ?: app()->getLocale();
        $code = $booking->status?->code ?? 'pending';
        $stageName = $this->formatStageName($code, $locale);
        $resident = $booking->resident;
        $home = $booking->home;
        $residentHome = $booking->residentHome;

        $beforeMedia = $booking->bookingMedia->where('kind', 'before')->values();
        $afterMedia = $booking->bookingMedia->where('kind', 'after')->values();

        $distanceKm = null;
        if (isset($booking->distance_km) && $booking->distance_km !== null) {
            $distanceKm = round((float) $booking->distance_km, 2);
        } elseif ($home && $home->latitude !== null && $home->longitude !== null && $techLat !== null && $techLng !== null) {
            $distanceKm = $this->calculateDistance($techLat, $techLng, (float) $home->latitude, (float) $home->longitude);
        }

        $distanceText = null;
        if ($distanceKm !== null) {
            if ($locale === 'ar') {
                $distanceText = $distanceKm < 1 ? round($distanceKm * 1000) . ' م' : $distanceKm . ' كم';
            } else {
                $distanceText = $distanceKm < 1 ? round($distanceKm * 1000) . ' m' : $distanceKm . ' km';
            }
        }

        $serviceName = $booking->service?->translations->firstWhere('locale', $locale)?->name ?? $booking->service?->code;
        $subServiceName = $booking->subService?->translations->firstWhere('locale', $locale)?->name ?? $booking->subService?->code;
        $title = $subServiceName ?: ($serviceName ?: ('طلب صيانة #' . $booking->id));

        $result = [
            'id' => $booking->id,
            'order_type' => 'booking',
            'order_number' => '#' . $booking->id,
            'title' => $title,
            'service_id' => $booking->service_id,
            'service_code' => $booking->service?->code,
            'service_name' => $serviceName,
            'sub_service_id' => $booking->sub_service_id,
            'sub_service_code' => $booking->subService?->code,
            'sub_service_name' => $subServiceName,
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
                'district' => $home->district,
                'latitude' => $home->latitude !== null ? (float) $home->latitude : null,
                'longitude' => $home->longitude !== null ? (float) $home->longitude : null,
                'city_name' => $home->city?->translations->firstWhere('locale', $locale)?->name ?? $home->city?->code,
                'unit_label' => $residentHome?->unit_label,
                'floor_number' => $residentHome?->floor_number,
                'residence_type' => $residentHome?->residence_type,
            ] : null,
            'distance_km' => $distanceKm,
            'distance_text' => $distanceText,
            'scheduled_at' => $booking->scheduled_at,
            'total_amount' => $booking->total_amount,
            'payment_status' => $booking->paymentState(),
            'is_paid' => $booking->paymentState() === 'paid',
            'payment_method' => $booking->latestPaidOriginalPayment()?->payment_method,
            'is_installment' => (bool) ($booking->latestPaidOriginalPayment()?->is_installment ?? false),
            'notes' => $booking->notes,
            'additional_works' => $booking->relationLoaded('bookingAdditionalWork')
                ? $booking->bookingAdditionalWork->map(fn (BookingAdditionalWork $w) => $w->toApiArray($locale))->values()
                : [],
            'can_accept' => in_array($code, [BookingStatusCode::Pending->value, BookingStatusCode::Confirmed->value, BookingStatusCode::DelegateRejected->value], true) && $booking->technician_id,
            'can_start' => in_array($code, [BookingStatusCode::Pending->value, BookingStatusCode::Confirmed->value, BookingStatusCode::DelegateAccepted->value], true),
            'can_confirm' => in_array($code, [BookingStatusCode::Confirmed->value, BookingStatusCode::DelegateAccepted->value, BookingStatusCode::InProgress->value], true),
            'is_accepted' => in_array($code, [BookingStatusCode::DelegateAccepted->value, BookingStatusCode::Confirmed->value], true),
            'is_started' => $code === BookingStatusCode::InProgress->value,
            'is_completed' => $code === BookingStatusCode::Completed->value,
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
            'updated_at' => $booking->updated_at?->toIso8601String(),
            'completed_at' => ($code === BookingStatusCode::Completed->value) ? $booking->updated_at?->toIso8601String() : null,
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
            BookingStatusCode::Pending->value => [
                'ar' => 'قيد الانتظار',
                'en' => 'Pending',
                'ur' => 'زیر التواء',
            ],
            BookingStatusCode::Confirmed->value => [
                'ar' => 'مؤكد',
                'en' => 'Confirmed',
                'ur' => 'تصدیق شدہ',
            ],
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
            BookingStatusCode::InProgress->value => [
                'ar' => 'جاري التنفيذ',
                'en' => 'In Progress',
                'ur' => 'جاری ہے',
            ],
            BookingStatusCode::Completed->value => [
                'ar' => 'مكتمل',
                'en' => 'Completed',
                'ur' => 'مکمل',
            ],
            BookingStatusCode::Cancelled->value => [
                'ar' => 'ملغي',
                'en' => 'Cancelled',
                'ur' => 'منسوخ',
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
     * حساب المسافة بالكيلومتر بين نقطتين جغرافيتين بصيغة Haversine.
     */
    private function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371; // km
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt(max(0, $a)), sqrt(max(0, 1 - $a)));
        return round($earthRadius * $c, 2);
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
