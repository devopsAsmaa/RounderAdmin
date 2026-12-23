<?php

namespace App\Modules\Identity\Services;
use App\Modules\Identity\Enums\RoleCode;
use App\Core\Enums\SupportedLocale;
use App\Core\Exceptions\DomainViolation;
use App\Core\Enums\FailureReason;
use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyRequest;
use Illuminate\Support\Facades\Schema;

use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\User;
use App\Modules\Notifications\Models\UserDeviceToken;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use App\Modules\Identity\Events\IdentityChanged;
use App\Modules\Identity\Events\TechnicianLocationUpdated;
use App\Modules\Identity\Enums\Operation;
use App\Modules\Identity\Services\SMS;
use Illuminate\Support\Facades\Log;

/** قواعد عمل Identity؛ تستقبل بيانات متحققاً منها دون الاعتماد على HTTP. */
class ApiAuthService
{

    /**
     * تنفيذ التغيير داخل معاملة؛ الحدث لا يخرج إلا بعد نجاح الحفظ.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function register(array $input, ?User $actor): mixed
    {
        return DB::transaction(function () use ($input, $actor) {
            $result = $this->performRegister($input, $actor);
            DB::afterCommit(fn () => event(new IdentityChanged(Operation::ApiAuthRegister, $actor?->id)));
            return $result;
        });
    }

    /**
     * قواعد العملية؛ المعاملة والتبليغ مسؤولية المدخل العام للخدمة.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    private function performRegister(array $input, ?User $actor): mixed
    {
        $data = $input;
        $mobile = $data['mobile'] ?? $data['phone'] ?? null;
        if ($mobile !== null) {
            $data['phone'] = $mobile;
            unset($data['mobile']);
        }

        unset($data['fcm_token'], $data['platform'], $data['device_id'], $data['fcm_enabled']);

        $role = Role::where('code', RoleCode::Resident->value)->firstOrFail();
        $user = User::create($data + ['role_id' => $role->id, 'locale' => $data['locale'] ?? SupportedLocale::Arabic->value]);
        $fcmFlags = $this->syncLoginFcmState($user, $input);

        return ['data' => [
            'user' => $user->only(['id', 'name', 'email', 'phone', 'locale']) + [
                'mobile' => $user->phone,
                'fcm_enabled' => $fcmFlags['fcm_enabled'],
                'has_fcm_token' => $fcmFlags['has_fcm_token'],
                'fcm_token_registered' => $fcmFlags['fcm_token_registered'],
            ],
            'token' => $user->createToken('rounder-mobile')->plainTextToken,
        ]];
    }

    /**
     * تنفيذ التغيير داخل معاملة؛ الحدث لا يخرج إلا بعد نجاح الحفظ.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function login(array $input, ?User $actor): mixed
    {
        return DB::transaction(function () use ($input, $actor) {
            $result = $this->performLogin($input, $actor);
            DB::afterCommit(fn () => event(new IdentityChanged(Operation::ApiAuthLogin, $actor?->id)));
            return $result;
        });
    }

    /**
     * قواعد العملية؛ المعاملة والتبليغ مسؤولية المدخل العام للخدمة.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    private function performLogin(array $input, ?User $actor): mixed
    {
        $data = $input;
        $mobile = $data['mobile'] ?? $data['phone'] ?? null;

        $user = User::with('role')
            ->where(function ($query) use ($mobile, $data) {
                if ($mobile) {
                    $international = '+966' . substr($mobile, 1);
                    $query->where('phone', $mobile)
                          ->orWhere('phone', $international)
                          ->orWhere('phone', ltrim($mobile, '0'));
                } elseif (!empty($data['email'])) {
                    $query->where('email', $data['email']);
                }
            })
            ->first();

        $isAllowed = ($user && (($user->role?->code === RoleCode::Resident->value) || (bool) $user->is_technician));
        if (!$user || !Hash::check($data['password'], $user->password) || !$isAllowed) {
            throw ValidationException::withMessages(['mobile' => __('auth.failed')]);
        }

        $fcmFlags = $this->syncLoginFcmState($user, $data);

        return ['data' => [
            'user' => $user->only(['id', 'name', 'email', 'phone', 'locale']) + [
                'mobile' => $user->phone,
                'is_technician' => (bool) $user->is_technician,
                'provider_profile_id' => $user->provider_profile_id,
                'fcm_enabled' => $fcmFlags['fcm_enabled'],
                'has_fcm_token' => $fcmFlags['has_fcm_token'],
                'fcm_token_registered' => $fcmFlags['fcm_token_registered'],
            ],
            'token' => $user->createToken('rounder-mobile')->plainTextToken,
        ]];
    }

    /**
     * تسجيل دخول الفني المعتمد.
     * @param array $input
     * @param ?User $actor
     * @return array
     */
    public function technicianLogin(array $input, ?User $actor): array
    {
        return DB::transaction(function () use ($input, $actor) {
            $result = $this->performTechnicianLogin($input, $actor);
            DB::afterCommit(fn () => event(new IdentityChanged(Operation::ApiTechnicianLogin, $actor?->id)));
            return $result;
        });
    }

    private function performTechnicianLogin(array $input, ?User $actor): array
    {
        $data = $input;
        $mobile = $data['mobile'] ?? $data['phone'] ?? null;

        $user = User::with(['role', 'providerProfile'])
            ->where(function ($query) use ($mobile, $data) {
                if ($mobile) {
                    $international = '+966' . substr($mobile, 1);
                    $query->where('phone', $mobile)
                          ->orWhere('phone', $international)
                          ->orWhere('phone', ltrim($mobile, '0'));
                } elseif (!empty($data['email'])) {
                    $query->where('email', $data['email']);
                }
            })
            ->first();

        if (!$user || !Hash::check($data['password'], $user->password) || !(bool) $user->is_technician) {
            throw ValidationException::withMessages([
                'mobile' => __('auth.failed'),
            ]);
        }

        $fcmFlags = $this->syncLoginFcmState($user, $data);

        $this->rememberTechnicianLocation($user, $data);

        $availability = $this->technicianAvailability($user);

        return [
            'status' => true,
            'message' => __('Login successful.'),
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'mobile' => $user->phone,
                    'locale' => $user->locale,
                    'is_technician' => true,
                    'provider_profile_id' => $user->provider_profile_id,
                    'provider_name' => $user->providerProfile?->company_name,
                    'is_available' => $availability['is_available'],
                    'available' => $availability['available'],
                    'availability_status' => $availability['availability_status'],
                    'availability_label' => $availability['availability_label'],
                    'is_busy' => $availability['is_busy'],
                    'availability' => $availability,
                    'fcm_enabled' => $fcmFlags['fcm_enabled'],
                    'has_fcm_token' => $fcmFlags['has_fcm_token'],
                    'fcm_token_registered' => $fcmFlags['fcm_token_registered'],
                ],
                'token' => $user->createToken('rounder-technician')->plainTextToken,
            ],
        ];
    }

    /**
     * إرجاع بيانات الملف الشخصي للفني مع التخصصات والإحصائيات.
     * @param ?User $actor
     * @return array
     */
    public function technicianProfile(?User $actor): array
    {
        DomainViolation::unless($actor && (bool) $actor->is_technician, FailureReason::Forbidden, __('Technician profile not found.'));

        $locale = app()->getLocale();
        $actor->loadMissing([
            'providerProfile',
            'technicianServices.translations',
            'technicianSubServices.translations',
        ]);

        $activeOrdersCount = $actor->technicianBookings()
            ->whereHas('status', fn ($q) => $q->whereIn('code', [
                BookingStatusCode::Pending->value,
                BookingStatusCode::Confirmed->value,
                BookingStatusCode::InProgress->value,
            ]))->count();

        $completedOrdersCount = $actor->technicianBookings()
            ->whereHas('status', fn ($q) => $q->where('code', BookingStatusCode::Completed->value))->count();

        $emergencyQuery = \App\Modules\Emergencies\Models\EmergencyRequest::query()
            ->where(function ($q) use ($actor) {
                $q->where('handled_by', $actor->id);
                if ($actor->provider_profile_id) {
                    $q->orWhere(function ($sub) use ($actor) {
                        $sub->whereNull('handled_by')
                            ->whereHas('assignment', fn ($a) => $a->where('provider_profile_id', $actor->provider_profile_id));
                    });
                }
            });

        $activeEmergenciesCount = (clone $emergencyQuery)
            ->whereHas('status', fn ($q) => $q->whereIn('code', [
                \App\Modules\Emergencies\Enums\EmergencyStatusCode::Received->value,
                \App\Modules\Emergencies\Enums\EmergencyStatusCode::Assigned->value,
                \App\Modules\Emergencies\Enums\EmergencyStatusCode::OnTheWay->value,
            ]))->count();

        $resolvedEmergenciesCount = (clone $emergencyQuery)
            ->whereHas('status', fn ($q) => $q->where('code', \App\Modules\Emergencies\Enums\EmergencyStatusCode::Resolved->value))->count();

        $services = $actor->technicianServices->map(fn ($service) => [
            'id' => $service->id,
            'code' => $service->code,
            'name' => $service->translations->firstWhere('locale', $locale)?->name ?? $service->code,
        ])->values();

        $subServices = $actor->technicianSubServices->map(fn ($sub) => [
            'id' => $sub->id,
            'service_id' => $sub->service_id,
            'code' => $sub->code,
            'name' => $sub->translations->firstWhere('locale', $locale)?->name ?? $sub->code,
        ])->values();

        $availability = $this->technicianAvailability($actor);

        return [
            'status' => true,
            'data' => [
                'id' => $actor->id,
                'name' => $actor->name,
                'email' => $actor->email,
                'phone' => $actor->phone,
                'mobile' => $actor->phone,
                'locale' => $actor->locale,
                'is_technician' => true,
                'is_available' => $availability['is_available'],
                'available' => $availability['available'],
                'availability_status' => $availability['availability_status'],
                'availability_label' => $availability['availability_label'],
                'is_busy' => $availability['is_busy'],
                'availability' => $availability,
                'provider' => $actor->providerProfile ? [
                    'id' => $actor->providerProfile->id,
                    'company_name' => $actor->providerProfile->company_name,
                    'trade_name' => $actor->providerProfile->trade_name,
                    'provider_type' => $actor->providerProfile->provider_type,
                ] : null,
                'services' => $services,
                'sub_services' => $subServices,
                'stats' => [
                    'assigned_orders_count' => $actor->technicianBookings()->count(),
                    'active_orders_count' => $activeOrdersCount,
                    'completed_orders_count' => $completedOrdersCount,
                    'assigned_emergencies_count' => $emergencyQuery->count(),
                    'active_emergencies_count' => $activeEmergenciesCount,
                    'resolved_emergencies_count' => $resolvedEmergenciesCount,
                ],
            ],
        ];
    }

    /**
     * إرجاع حالة توفر الفني المباشرة مع فحص الطلبات الجاري تنفيذها.
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function technicianAvailability(?User $actor): array
    {
        DomainViolation::unless($actor && (bool) $actor->is_technician, FailureReason::Forbidden, __('Technician profile not found.'));

        $locale = $actor->locale ?: app()->getLocale();

        // 1. فحص هل الفني شغال في أوردر صيانة قيد التنفيذ حالياً (in_progress)
        $activeInProgressBooking = $actor->technicianBookings()
            ->with(['service.translations', 'subService.translations', 'home.city'])
            ->whereHas('status', fn ($q) => $q->where('code', BookingStatusCode::InProgress->value))
            ->latest('updated_at')
            ->first();

        // 2. فحص هل الفني شغال في بلاغ طوارئ مباشر في الطريق/قيد المباشرة (on_the_way)
        $activeInProgressEmergency = EmergencyRequest::query()
            ->with(['emergencyType.translations', 'home.city'])
            ->where('handled_by', $actor->id)
            ->whereHas('status', fn ($q) => $q->where('code', EmergencyStatusCode::OnTheWay->value))
            ->latest('updated_at')
            ->first();

        $isBusyWithOrder = ($activeInProgressBooking !== null || $activeInProgressEmergency !== null);

        // تفاصيل الطلب الجاري تنفيذه إن وجد
        $currentOrder = null;
        if ($activeInProgressBooking) {
            $serviceName = $activeInProgressBooking->subService?->translations->firstWhere('locale', $locale)?->name
                ?? $activeInProgressBooking->service?->translations->firstWhere('locale', $locale)?->name
                ?? $activeInProgressBooking->service?->code;

            $currentOrder = [
                'id' => $activeInProgressBooking->id,
                'order_type' => 'booking',
                'order_number' => '#' . $activeInProgressBooking->id,
                'title' => $serviceName ?: ('طلب صيانة #' . $activeInProgressBooking->id),
                'status' => BookingStatusCode::InProgress->value,
                'status_name' => ($locale === 'ar') ? 'جارٍ التنفيذ' : 'In Progress',
                'started_at' => $activeInProgressBooking->updated_at?->toIso8601String(),
            ];
        } elseif ($activeInProgressEmergency) {
            $typeName = $activeInProgressEmergency->emergencyType?->translations->firstWhere('locale', $locale)?->name
                ?? $activeInProgressEmergency->emergencyType?->code;

            $currentOrder = [
                'id' => $activeInProgressEmergency->id,
                'order_type' => 'emergency',
                'order_number' => $activeInProgressEmergency->reference ?: ('EM-' . $activeInProgressEmergency->id),
                'title' => $typeName ?: ('بلاغ طوارئ #' . $activeInProgressEmergency->id),
                'status' => EmergencyStatusCode::OnTheWay->value,
                'status_name' => ($locale === 'ar') ? 'الفريق في الطريق' : 'Team on the way',
                'started_at' => $activeInProgressEmergency->updated_at?->toIso8601String(),
            ];
        }

        // 3. التفضيل اليدوي للفني (إذا قام الفني بتعديل حالته يدوياً عبر الـ API)
        $manualAvailability = Cache::get("technician_manual_availability_{$actor->id}");
        if ($manualAvailability === null && Schema::hasColumn('users', 'is_available')) {
            $manualAvailability = $actor->is_available;
        }

        // الحالة الفعلية النهائية:
        // إذا قام الفني بتحديد حالته يدوياً عبر الـ API -> نعتمد رغبة الفني مباشرة
        // إذا لم يحدد يدوياً -> إذا كان شغال في أوردر يكون أوفلاين/مشغول، غير كدا يكون أونلاين/جاهز للخدمة
        if ($manualAvailability !== null) {
            $available = (bool) $manualAvailability;
            if ($available) {
                $status = 'online';
                $label = ($locale === 'ar') ? 'جاهز للخدمة' : 'Available';
            } else {
                $status = $isBusyWithOrder ? 'busy' : 'offline';
                $label = $isBusyWithOrder
                    ? (($locale === 'ar') ? 'مشغول في طلب' : 'Busy with order')
                    : (($locale === 'ar') ? 'غير متاح' : 'Offline');
            }
        } else {
            if ($isBusyWithOrder) {
                $available = false;
                $status = 'busy';
                $label = ($locale === 'ar') ? 'مشغول في طلب' : 'Busy with order';
            } else {
                $available = true;
                $status = 'online';
                $label = ($locale === 'ar') ? 'جاهز للخدمة' : 'Available';
            }
        }

        return [
            'available' => $available,
            'is_available' => $available,
            'status' => $status,
            'availability_status' => $status,
            'availability_label' => $label,
            'is_busy' => $isBusyWithOrder,
            'manual_availability' => ($manualAvailability !== null) ? (bool) $manualAvailability : null,
            'current_order' => $currentOrder,
        ];
    }

    /**
     * تحديث رغبة الفني في التوفر يدوياً (جاهز للخدمة / غير متاح).
     * @param array<string, mixed> $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function updateTechnicianAvailability(array $input, ?User $actor): array
    {
        DomainViolation::unless($actor && (bool) $actor->is_technician, FailureReason::Forbidden, __('Technician profile not found.'));

        $locale = $actor->locale ?: app()->getLocale();

        // استخراج القيمة المطلوبة
        $desiredAvailable = null;
        if (array_key_exists('available', $input)) {
            $desiredAvailable = filter_var($input['available'], FILTER_VALIDATE_BOOLEAN);
        } elseif (array_key_exists('is_available', $input)) {
            $desiredAvailable = filter_var($input['is_available'], FILTER_VALIDATE_BOOLEAN);
        } elseif (array_key_exists('status', $input)) {
            $statusInput = strtolower(trim((string) $input['status']));
            $desiredAvailable = in_array($statusInput, ['online', 'available'], true);
        }

        // إذا لم يُرسل أي قيمة، يتم التبديل العكسي Toggle
        if ($desiredAvailable === null) {
            $currentData = $this->technicianAvailability($actor);
            $desiredAvailable = !$currentData['available'];
        }

        // حفظ الرغبة اليدوية في Cache وفي قاعدة البيانات إن وجد العمود
        Cache::forever("technician_manual_availability_{$actor->id}", $desiredAvailable);

        if (Schema::hasColumn('users', 'is_available')) {
            $actor->update(['is_available' => $desiredAvailable]);
        }

        $this->rememberTechnicianLocation($actor, $input);

        $availability = $this->technicianAvailability($actor);

        $message = $availability['available']
            ? (($locale === 'ar') ? 'أنت الآن جاهز للخدمة وفي وضع الاتصال.' : 'You are now online and ready for service.')
            : ($availability['is_busy']
                ? (($locale === 'ar') ? 'تم إيقاف وضع الاستعداد بنجاح (مشغول في طلب).' : 'You are now offline (busy with order).')
                : (($locale === 'ar') ? 'تم إيقاف وضع الاستعداد بنجاح (غير متاح).' : 'You are now offline.'));

        return [
            'status' => true,
            'message' => $message,
            'data' => $availability,
        ];
    }

    /**
     * تسجيل أو تحديث رمز إشعارات Firebase (FCM Token) لجهاز الفني.
     *
     * @param array<string, mixed> $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function updateTechnicianDeviceToken(array $input, ?User $actor): array
    {
        DomainViolation::unless($actor && (bool) $actor->is_technician, FailureReason::Forbidden, __('Technician profile not found.'));

        if (Schema::hasTable('user_device_tokens')) {
            UserDeviceToken::registerToken(
                $actor->id,
                (string) $input['fcm_token'],
                $input['platform'] ?? null,
                $input['device_id'] ?? null
            );
        }

        return [
            'status' => true,
            'message' => __('Device token updated successfully.'),
        ];
    }

    /**
     * تحديث أو تسجيل رمز إشعارات Firebase للعميل.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateUserDeviceToken(array $input, ?User $actor): array
    {
        DomainViolation::unless($actor !== null, FailureReason::Unauthorized);

        if (Schema::hasTable('user_device_tokens') && !empty($input['fcm_token'])) {
            UserDeviceToken::registerToken(
                $actor->id,
                (string) $input['fcm_token'],
                $input['platform'] ?? null,
                $input['device_id'] ?? null
            );
        }

        return [
            'status' => true,
            'message' => __('Device token updated successfully.'),
        ];
    }

    /**
     * مزامنة حالة وتوكن Firebase لمستخدم بعد تسجيل الدخول (بما في ذلك الدخول الاجتماعي).
     *
     * @param array<string, mixed> $data
     * @return array{fcm_enabled: bool, has_fcm_token: bool, fcm_token_registered: bool}
     */
    public function syncUserFcmState(User $user, array $data): array
    {
        return $this->syncLoginFcmState($user, $data);
    }

    /**
     * التحقق من تفعيل إشعارات Firebase للمستخدم (القيمة الافتراضية true).
     */
    public function isFcmEnabled(User $user): bool
    {
        $cached = Cache::get("user_fcm_enabled_{$user->id}");
        if ($cached !== null) {
            return (bool) $cached;
        }

        if (Schema::hasColumn('users', 'fcm_enabled') && $user->fcm_enabled !== null) {
            return (bool) $user->fcm_enabled;
        }

        return true;
    }

    /**
     * تسجيل أو تعطيل رمز إشعارات Firebase أثناء تسجيل الدخول وإرجاع أعلام الحالة.
     *
     * @param User $user
     * @param array<string, mixed> $data
     * @return array{fcm_enabled: bool, has_fcm_token: bool, fcm_token_registered: bool}
     */
    private function syncLoginFcmState(User $user, array $data): array
    {
        if (array_key_exists('fcm_enabled', $data) && $data['fcm_enabled'] !== null) {
            $fcmEnabled = filter_var($data['fcm_enabled'], FILTER_VALIDATE_BOOLEAN);
            Cache::forever("user_fcm_enabled_{$user->id}", $fcmEnabled);

            if (Schema::hasColumn('users', 'fcm_enabled')) {
                $user->forceFill(['fcm_enabled' => $fcmEnabled])->saveQuietly();
            }
        } else {
            $fcmEnabled = $this->isFcmEnabled($user);
        }

        $tokenRegisteredNow = false;
        $hasFcmToken = false;

        if (Schema::hasTable('user_device_tokens')) {
            if (!$fcmEnabled) {
                if (!empty($data['fcm_token'])) {
                    UserDeviceToken::query()
                        ->where('user_id', $user->id)
                        ->where('token_hash', hash('sha256', trim((string) $data['fcm_token'])))
                        ->delete();
                } elseif (!empty($data['device_id'])) {
                    UserDeviceToken::query()
                        ->where('user_id', $user->id)
                        ->where('device_id', trim((string) $data['device_id']))
                        ->delete();
                }
            } elseif (!empty($data['fcm_token'])) {
                UserDeviceToken::registerToken(
                    $user->id,
                    (string) $data['fcm_token'],
                    $data['platform'] ?? null,
                    $data['device_id'] ?? null
                );
                $tokenRegisteredNow = true;
            }

            $hasFcmToken = UserDeviceToken::query()
                ->where('user_id', $user->id)
                ->exists();
        }

        return [
            'fcm_enabled' => $fcmEnabled,
            'has_fcm_token' => $hasFcmToken,
            'fcm_token_registered' => $tokenRegisteredNow,
        ];
    }

    /**
     * تحديث موقع الفني في قاعدة البيانات وبث التحديث لحظياً بعد نجاح الحفظ.
     *
     * @param array<string, mixed> $input
     * @param User $technician
     * @return array<string, mixed>
     * @throws \Throwable
     */
    public function updateTechnicianLocation(array $input, User $technician): array
    {
        DomainViolation::unless((bool) $technician->is_technician, FailureReason::Forbidden, __('Technician access required.'));

        $updated = DB::transaction(function () use ($technician, $input): User {
            $this->rememberTechnicianLocation($technician, $input);
            if ($technician->latitude !== null && $technician->longitude !== null) {
                app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
                    ->evaluateLocation($technician, (float) $technician->latitude, (float) $technician->longitude);
            }
            $technician->loadMissing('providerProfile:id,company_name');

            DB::afterCommit(function () use ($technician): void {
                try {
                    broadcast(new TechnicianLocationUpdated($technician));
                } catch (\Throwable $e) {
                    Log::warning('Technician location broadcast failed.', [
                        'technician_id' => $technician->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            });

            return $technician;
        });

        $tracking = app(\App\Modules\Notifications\Services\TechnicianOverstayService::class)
            ->trackingStatusForTechnician((int) $updated->id);

        return [
            'status' => true,
            'message' => __('Location updated successfully.'),
            'data' => [
                'latitude' => $updated->latitude !== null ? (float) $updated->latitude : null,
                'longitude' => $updated->longitude !== null ? (float) $updated->longitude : null,
                'location_updated_at' => $updated->location_updated_at?->toIso8601String(),
                'should_track_location' => $tracking['should_track_location'],
                'tracking_status' => $tracking['tracking_status'],
            ],
        ];
    }

    /**
     * حفظ آخر إحداثيات معروفة للفني (من قوائم الطلبات أو التوفر أو تسجيل الدخول).
     *
     * @param User $technician
     * @param array<string, mixed> $input
     */
    public function rememberTechnicianLocation(User $technician, array $input): void
    {
        if (!(bool) $technician->is_technician) {
            return;
        }

        $rawLat = $input['lat'] ?? $input['latitude'] ?? null;
        $rawLng = $input['long'] ?? $input['lng'] ?? $input['longitude'] ?? null;

        if (!is_numeric($rawLat) || !is_numeric($rawLng)) {
            return;
        }

        $lat = (float) $rawLat;
        $lng = (float) $rawLng;

        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            return;
        }

        Cache::forever("technician_last_location_{$technician->id}", [
            'latitude' => $lat,
            'longitude' => $lng,
            'updated_at' => now()->toIso8601String(),
        ]);

        $columns = self::locationColumns();
        if ($columns['latitude'] && $columns['longitude']) {
            $payload = [
                'latitude' => $lat,
                'longitude' => $lng,
            ];
            if ($columns['location_updated_at']) {
                $payload['location_updated_at'] = now();
            }
            $technician->forceFill($payload)->saveQuietly();
        }
    }

    /** @var array{latitude: bool, longitude: bool, location_updated_at: bool}|null */
    private static ?array $locationColumnsCache = null;

    /**
     * فحص أعمدة الموقع مرة واحدة لكل عملية PHP بدلاً من 3 استعلامات لكل طلب.
     *
     * @return array{latitude: bool, longitude: bool, location_updated_at: bool}
     */
    private static function locationColumns(): array
    {
        if (self::$locationColumnsCache === null) {
            $existing = array_flip(Schema::getColumnListing('users'));
            self::$locationColumnsCache = [
                'latitude' => isset($existing['latitude']),
                'longitude' => isset($existing['longitude']),
                'location_updated_at' => isset($existing['location_updated_at']),
            ];
        }

        return self::$locationColumnsCache;
    }

    /**
     * إرجاع آخر إحداثيات معروفة للفني إن وُجدت.
     *
     * @param User $technician
     * @return array{latitude: float, longitude: float}|null
     */
    public function technicianLastLocation(User $technician): ?array
    {
        if ($technician->latitude !== null && $technician->longitude !== null) {
            return [
                'latitude' => (float) $technician->latitude,
                'longitude' => (float) $technician->longitude,
            ];
        }

        $cached = Cache::get("technician_last_location_{$technician->id}");
        if (is_array($cached) && isset($cached['latitude'], $cached['longitude'])) {
            return [
                'latitude' => (float) $cached['latitude'],
                'longitude' => (float) $cached['longitude'],
            ];
        }

        return null;
    }

    /**
     * تنفيذ التغيير داخل معاملة؛ الحدث لا يخرج إلا بعد نجاح الحفظ.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function logout(array $input, ?User $actor): mixed
    {
        return DB::transaction(function () use ($input, $actor) {
            $result = $this->performLogout($input, $actor);
            DB::afterCommit(fn () => event(new IdentityChanged(Operation::ApiAuthLogout, $actor?->id)));
            return $result;
        });
    }

    /**
     * قواعد العملية؛ المعاملة والتبليغ مسؤولية المدخل العام للخدمة.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    private function performLogout(array $input, ?User $actor): mixed
    {
        if (!empty($input['fcm_token']) && $actor && Schema::hasTable('user_device_tokens')) {
            UserDeviceToken::query()
                ->where('user_id', $actor->id)
                ->where('token_hash', hash('sha256', trim((string) $input['fcm_token'])))
                ->delete();
        }

        $actor->currentAccessToken()?->delete();

        return ['message' => 'Signed out'];
    }

    /**
     * حذف حساب المستخدم نهائياً بطريقة الحذف المرن (Soft Delete).
     * @param array $input
     * @param ?User $actor
     * @return array
     * @throws \Throwable
     */
    public function deleteAccount(array $input, ?User $actor): array
    {
        return DB::transaction(function () use ($input, $actor): array {
            $result = $this->performDeleteAccount($input, $actor);
            DB::afterCommit(fn () => event(new IdentityChanged(Operation::ApiAuthDeleteAccount, $actor?->id)));
            return $result;
        });
    }

    /**
     * قواعد عملية حذف الحساب؛ إلغاء الرموز وتطبيق الحذف المرن.
     * @param array $input
     * @param ?User $actor
     * @return array
     */
    private function performDeleteAccount(array $input, ?User $actor): array
    {
        if (!$actor) {
            throw ValidationException::withMessages([
                'account' => __('Unauthenticated.'),
            ]);
        }

        // إلغاء جميع رموز الوصول (Sanctum Tokens)
        $actor->tokens()->delete();

        // تنفيذ الحذف المرن (Soft Delete)
        $actor->delete();

        return [
            'message' => __('Account deleted successfully.'),
        ];
    }

    /**
     * قراءة بيانات المجال مع الحفاظ على قيود الوصول.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function me(array $input, ?User $actor): mixed
    {
        return ['data' => $actor->only(['id', 'name', 'email', 'phone', 'locale']) + [
            'mobile' => $actor->phone,
            'is_technician' => (bool) $actor->is_technician,
            'provider_profile_id' => $actor->provider_profile_id,
        ]];
    }

    /**
     * التحقق من صحة رقم الجوال وهل هو مسجل مسبقاً.
     * @param array $input
     * @param ?User $actor
     * @return array
     */
    public function validateMobile(array $input, ?User $actor): array
    {
        $mobile = $input['mobile'] ?? $input['phone'] ?? '';
        $international = '+966' . substr($mobile, 1);

        $user = User::where(function ($q) use ($mobile, $international) {
            $q->where('phone', $mobile)
              ->orWhere('phone', $international)
              ->orWhere('phone', ltrim($mobile, '0'));
        })->first();

        return [
            'status' => true,
            'message' => 'رقم الجوال صحيح ومقبول.',
            'data' => [
                'mobile' => $mobile,
                'formatted_mobile' => $international,
                'is_registered' => (bool) $user,
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                ] : null,
            ],
        ];
    }

    /**
     * إرسال رمز تحقق OTP مكون من 6 أرقام.
     * @param array $input
     * @param ?User $actor
     * @return array
     */
    public function sendOtp(array $input, ?User $actor): array
    {
        $mobile = $input['mobile'] ?? $input['phone'] ?? '';
        $international = '+966' . substr($mobile, 1);

        // $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otp = '542187'; // رمز التحقق الثابت لأغراض الاختبار
        try {
            SMS::send($mobile, 'Your OTP code is ' . $otp);
        } catch (\Throwable $e) {
            Log::error('Failed to send OTP', [
                'mobile' => $mobile,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        // حفظ الكود في Cache لمدة 3 دقائق
        Cache::put('otp_' . $mobile, $otp, now()->addMinutes(3));
        Cache::put('otp_' . $international, $otp, now()->addMinutes(3));

        $response = [
            'status' => true,
            'message' => 'تم إرسال رمز التحقق المكون من 6 أرقام بنجاح.',
            'data' => [
                'mobile' => $mobile,
                'formatted_mobile' => $international,
                'expires_in_seconds' => 180,
            ],
        ];

        // إرجاع الكود في بيئة التطوير لتسهيل التجربة في Postman والتطبيق
        if (app()->environment('local', 'testing') || config('app.debug')) {
            $response['data']['otp'] = $otp;
        }

        return $response;
    }

    /**
     * التحقق من صحة رمز OTP وتأكيد الدخول.
     * @param array $input
     * @param ?User $actor
     * @return array
     * @throws ValidationException
     */
    public function verifyOtp(array $input, ?User $actor): array
    {
        $mobile = $input['mobile'] ?? $input['phone'] ?? '';
        $international = '+966' . substr($mobile, 1);
        $otp = (string) ($input['otp'] ?? '');

        $cachedOtp = Cache::get('otp_' . $mobile) ?? Cache::get('otp_' . $international);

        $isMatch = is_string($cachedOtp) && hash_equals($cachedOtp, $otp);

        if (!$isMatch) {
            throw ValidationException::withMessages([
                'otp' => 'رمز التحقق غير صحيح أو منتهي الصلاحية.',
            ]);
        }

        // مسح الكود بعد الاستخدام
        Cache::forget('otp_' . $mobile);
        Cache::forget('otp_' . $international);

        // فحص وجود المستخدم
        $user = User::with('role')->where(function ($q) use ($mobile, $international) {
            $q->where('phone', $mobile)
              ->orWhere('phone', $international)
              ->orWhere('phone', ltrim($mobile, '0'));
        })->first();

        if ($user) {
            $fcmFlags = $this->syncLoginFcmState($user, $input);
            $token = $user->createToken('rounder-mobile')->plainTextToken;
            return [
                'status' => true,
                'message' => 'تم التحقق بنجاح وتسجيل الدخول.',
                'data' => [
                    'is_registered' => true,
                    'user' => $user->only(['id', 'name', 'email', 'phone', 'locale']) + [
                        'mobile' => $user->phone,
                        'is_technician' => (bool) $user->is_technician,
                        'provider_profile_id' => $user->provider_profile_id,
                        'fcm_enabled' => $fcmFlags['fcm_enabled'],
                        'has_fcm_token' => $fcmFlags['has_fcm_token'],
                        'fcm_token_registered' => $fcmFlags['fcm_token_registered'],
                    ],
                    'token' => $token,
                ],
            ];
        }

        return [
            'status' => true,
            'message' => 'تم التحقق من رقم الجوال بنجاح، يُرجى إكمال إنشاء الحساب.',
            'data' => [
                'is_registered' => false,
                'mobile' => $mobile,
                'formatted_mobile' => $international,
            ],
        ];
    }

    /**
     * طلب رمز استعادة كلمة المرور للعميل (المقيم).
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws \Throwable
     */
    public function forgotPassword(array $input, ?User $actor): array
    {
        $result = $this->performForgotPassword($input, 'resident');
        event(new IdentityChanged(Operation::ApiAuthForgotPassword, $actor?->id));

        return $result;
    }

    /**
     * إعادة تعيين كلمة المرور للعميل (المقيم) عبر رمز OTP.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws \Throwable
     */
    public function resetPassword(array $input, ?User $actor): array
    {
        return DB::transaction(function () use ($input, $actor): array {
            $result = $this->performResetPassword($input, 'resident');
            DB::afterCommit(fn () => event(new IdentityChanged(Operation::ApiAuthResetPassword, $actor?->id)));

            return $result;
        });
    }

    /**
     * طلب رمز استعادة كلمة المرور للفني.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws \Throwable
     */
    public function technicianForgotPassword(array $input, ?User $actor): array
    {
        $result = $this->performForgotPassword($input, 'technician');
        event(new IdentityChanged(Operation::ApiTechnicianForgotPassword, $actor?->id));

        return $result;
    }

    /**
     * إعادة تعيين كلمة المرور للفني عبر رمز OTP.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     * @throws \Throwable
     */
    public function technicianResetPassword(array $input, ?User $actor): array
    {
        return DB::transaction(function () use ($input, $actor): array {
            $result = $this->performResetPassword($input, 'technician');
            DB::afterCommit(fn () => event(new IdentityChanged(Operation::ApiTechnicianResetPassword, $actor?->id)));

            return $result;
        });
    }

    /**
     * منطق مشترك لإرسال رمز استعادة كلمة المرور وفق نوع الحساب.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function performForgotPassword(array $input, string $scope): array
    {
        $mobile = (string) ($input['mobile'] ?? $input['phone'] ?? '');
        $international = '+966' . substr($mobile, 1);

        $this->findScopedUserByMobile($mobile, $international, $scope);

        $otp = '542187';
        try {
            SMS::send($mobile, 'Your password reset OTP code is ' . $otp);
        } catch (\Throwable $e) {
            Log::error('Failed to send password reset OTP', [
                'mobile' => $mobile,
                'scope' => $scope,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        $ttlSeconds = 300;
        Cache::put("password_reset_otp_{$scope}_{$mobile}", $otp, now()->addSeconds($ttlSeconds));
        Cache::put("password_reset_otp_{$scope}_{$international}", $otp, now()->addSeconds($ttlSeconds));

        $response = [
            'status' => true,
            'message' => __('Password reset verification code sent successfully.'),
            'data' => [
                'mobile' => $mobile,
                'formatted_mobile' => $international,
                'expires_in_seconds' => $ttlSeconds,
            ],
        ];

        if (app()->environment('local', 'testing') || config('app.debug')) {
            $response['data']['otp'] = $otp;
        }

        return $response;
    }

    /**
     * منطق مشترك للتحقق من رمز الاستعادة وتحديث كلمة المرور وإلغاء الجلسات السابقة.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function performResetPassword(array $input, string $scope): array
    {
        $mobile = (string) ($input['mobile'] ?? $input['phone'] ?? '');
        $international = '+966' . substr($mobile, 1);
        $otp = (string) ($input['otp'] ?? '');

        $user = $this->findScopedUserByMobile($mobile, $international, $scope);

        $localKey = "password_reset_otp_{$scope}_{$mobile}";
        $intlKey = "password_reset_otp_{$scope}_{$international}";
        $cachedOtp = Cache::get($localKey) ?? Cache::get($intlKey);

        if (!is_string($cachedOtp) || !hash_equals($cachedOtp, $otp)) {
            throw ValidationException::withMessages([
                'otp' => __('Invalid or expired verification code.'),
            ]);
        }

        $user->forceFill([
            'password' => Hash::make((string) $input['password']),
        ])->save();

        Cache::forget($localKey);
        Cache::forget($intlKey);

        $user->tokens()->delete();

        return [
            'status' => true,
            'message' => __('Password has been reset successfully.'),
        ];
    }

    /**
     * البحث عن المستخدم برقم الجوال والتحقق من مطابقة نوع الحساب (عميل أو فني).
     */
    private function findScopedUserByMobile(string $mobile, string $international, string $scope): User
    {
        $user = User::with('role')
            ->where(function ($query) use ($mobile, $international) {
                $query->where('phone', $mobile)
                    ->orWhere('phone', $international)
                    ->orWhere('phone', ltrim($mobile, '0'));
            })
            ->first();

        $isAllowed = match ($scope) {
            'technician' => $user && (bool) $user->is_technician,
            default => $user && ($user->role?->code === RoleCode::Resident->value) && !(bool) $user->is_technician,
        };

        if (!$isAllowed) {
            throw ValidationException::withMessages([
                'mobile' => __('No account found for this mobile number.'),
            ]);
        }

        return $user;
    }
}
