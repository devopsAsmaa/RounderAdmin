<?php

namespace App\Modules\Bookings\Services;
use App\Core\Exceptions\DomainViolation;
use App\Core\Enums\FailureReason;
use App\Modules\Bookings\Enums\BookingStatusCode;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingAdditionalWork;
use App\Modules\Bookings\Models\BookingProviderAssignment;
use App\Modules\Bookings\Models\BookingStatus;
use App\Modules\Catalog\Models\Service;
use App\Modules\Catalog\Models\SubService;
use App\Modules\Catalog\Models\SubServicePrice;
use App\Modules\Properties\Models\Home;
use App\Modules\Properties\Models\ResidentHome;
use App\Modules\Providers\Enums\ContractStatusCode;
use App\Modules\Providers\Models\ProviderContract;
use App\Modules\Providers\Models\ProviderProfile;
use Illuminate\Validation\ValidationException;

use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use App\Modules\Bookings\Events\BookingsChanged;
use App\Modules\Bookings\Enums\Operation;

/** قواعد عمل Bookings؛ تستقبل بيانات متحققاً منها دون الاعتماد على HTTP. */
class ApiBookingService
{
    /**
     * @param BookingMediaStorage $mediaStorage
     */
    public function __construct(
        private readonly BookingMediaStorage $mediaStorage = new BookingMediaStorage()
    ) {}

    /**
     * قراءة بيانات المجال مع الحفاظ على قيود الوصول.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function index(array $input, ?User $actor): mixed
    {
        $query = Booking::with(['home', 'service.translations', 'subService.translations', 'status.translations', 'serviceProvider.user', 'rating', 'bookingMedia', 'payments.status', 'bookingAdditionalWork.status.translations', 'bookingAdditionalWork.payments.status'])
            ->where('resident_id', $actor->id);

        if (!empty($input['status_id'])) {
            $query->where('booking_status_id', $input['status_id']);
        }

        if (!empty($input['status_code'])) {
            $query->whereHas('status', fn ($q) => $q->where('code', $input['status_code']));
        }

        if (!empty($input['resident_home_id'])) {
            $query->where('resident_home_id', $input['resident_home_id']);
        }

        $query->filterPaymentStatus($input['payment_status'] ?? null);

        $page = $query->latest()->paginate(max(1, min((int) ($input['per_page'] ?? 15), 50)));
        $locale = app()->getLocale();
        $stageStatusIds = BookingStatus::query()->pluck('id', 'code');
        $items = $page->getCollection()->map(function (Booking $booking) use ($locale, $stageStatusIds) {
            $rawCode = $booking->status?->code ?? BookingStatusCode::Pending->value;
            $code = $this->resolveCustomerStage($rawCode);
            $stageId = (int) ($stageStatusIds[$code] ?? $booking->booking_status_id);
            $stageName = $this->formatStageName($code, $locale);
            $provider = $booking->serviceProvider;

            $providerData = $provider ? [
                'id' => $provider->id,
                'company_name' => $provider->company_name,
                'contact_name' => $provider->user?->name,
                'phone' => $provider->user?->phone,
                'email' => $provider->user?->email,
            ] : null;

            $existingRating = $booking->rating;
            $paymentState = $booking->paymentState();
            $paidPayment = $booking->latestPaidOriginalPayment();

            return [
                'id' => $booking->id,
                'home_id' => $booking->home_id,
                'home_name' => $booking->home?->name,
                'service_id' => $booking->service_id,
                'service_name' => $booking->service?->translations->firstWhere('locale', $locale)?->name ?? $booking->service?->code,
                'sub_service_id' => $booking->sub_service_id,
                'sub_service_name' => $booking->subService?->translations->firstWhere('locale', $locale)?->name ?? $booking->subService?->code,
                'status_id' => $stageId,
                'status_code' => $code,
                'status_name' => $stageName,
                'scheduled_at' => $booking->scheduled_at,
                'total_amount' => $booking->total_amount,
                'payment_status' => $paymentState,
                'is_paid' => $paymentState === 'paid',
                'payment_method' => $paidPayment?->payment_method,
                'is_installment' => (bool) ($paidPayment?->is_installment ?? false),
                'can_pay' => $paymentState !== 'paid' && $code !== BookingStatusCode::Cancelled->value && $booking->total_amount > 0,
                'additional_works' => $booking->bookingAdditionalWork->map(fn (BookingAdditionalWork $w) => $w->toApiArray($locale))->values(),
                'service_provider_id' => $booking->service_provider_id,
                'service_provider_name' => $provider?->company_name,
                'service_provider' => $providerData,
                'provider' => $providerData,
                'can_cancel' => in_array($code, [BookingStatusCode::Pending->value, BookingStatusCode::Confirmed->value], true),
                'is_rated' => $existingRating !== null,
                'can_rate' => $existingRating === null,
                'rating' => $existingRating ? [
                    'id' => $existingRating->id,
                    'score' => $existingRating->score,
                    'comment' => $existingRating->comment,
                    'tags' => $this->formatTags($existingRating->tags ?? [], $locale),
                    'created_at' => $existingRating->created_at?->toIso8601String(),
                ] : null,
                'current_stage' => [
                    'id' => $stageId,
                    'code' => $code,
                    'name' => $stageName,
                ],
                'images' => $booking->bookingMedia->map(fn ($m) => [
                    'id' => $m->id,
                    'url' => $m->url,
                    'kind' => $m->kind,
                    'mime_type' => $m->mime_type,
                    'size_bytes' => $m->size_bytes,
                ])->values(),
            ];
        })->values();

        return ['data' => $items, 'meta' => [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(), 'total' => $page->total(),
        ]];
    }

    /**
     * إرجاع تفاصيل طلب محدد للساكن متضمناً مراحل التتبع (Stages) الأربع.
     * @param int $bookingId
     * @param ?User $actor
     * @return array
     */
    public function show(int $bookingId, ?User $actor): array
    {
        $booking = Booking::with([
            'home',
            'residentHome',
            'service.translations',
            'subService.translations',
            'status.translations',
            'serviceProvider.user',
            'rating',
            'bookingMedia',
            'statusHistory',
            'payments.status',
            'bookingAdditionalWork.status.translations',
            'bookingAdditionalWork.payments.status',
        ])
        ->where('resident_id', $actor->id)
        ->findOrFail($bookingId);

        $locale = app()->getLocale();
        $rawCode = $booking->status?->code ?? BookingStatusCode::Pending->value;
        $code = $this->resolveCustomerStage($rawCode);
        $stageId = (int) (BookingStatus::query()->where('code', $code)->value('id') ?? $booking->booking_status_id);
        $stageName = $this->formatStageName($code, $locale);
        $provider = $booking->serviceProvider;

        $providerData = $provider ? [
            'id' => $provider->id,
            'company_name' => $provider->company_name,
            'contact_name' => $provider->user?->name,
            'phone' => $provider->user?->phone,
            'email' => $provider->user?->email,
        ] : null;

        $existingRating = $booking->rating;
        $paymentState = $booking->paymentState();

        return [
            'data' => [
                'id' => $booking->id,
                'home_id' => $booking->home_id,
                'home_name' => $booking->home?->name,
                'unit_label' => $booking->residentHome?->unit_label,
                'service_id' => $booking->service_id,
                'service_name' => $booking->service?->translations->firstWhere('locale', $locale)?->name ?? $booking->service?->code,
                'sub_service_id' => $booking->sub_service_id,
                'sub_service_name' => $booking->subService?->translations->firstWhere('locale', $locale)?->name ?? $booking->subService?->code,
                'status_id' => $stageId,
                'status_code' => $code,
                'status_name' => $stageName,
                'current_stage' => [
                    'id' => $stageId,
                    'code' => $code,
                    'name' => $stageName,
                ],
                'scheduled_at' => $booking->scheduled_at,
                'total_amount' => $booking->total_amount,
                'payment_status' => $paymentState,
                'is_paid' => $paymentState === 'paid',
                'payment_method' => $paidPayment?->payment_method,
                'is_installment' => (bool) ($paidPayment?->is_installment ?? false),
                'can_pay' => $paymentState !== 'paid' && $code !== BookingStatusCode::Cancelled->value && $booking->total_amount > 0,
                'additional_works' => $booking->bookingAdditionalWork->map(fn (BookingAdditionalWork $w) => $w->toApiArray($locale))->values(),
                'service_provider_id' => $booking->service_provider_id,
                'service_provider_name' => $provider?->company_name,
                'service_provider' => $providerData,
                'provider' => $providerData,
                'is_rated' => $existingRating !== null,
                'can_rate' => $existingRating === null,
                'rating' => $existingRating ? [
                    'id' => $existingRating->id,
                    'score' => $existingRating->score,
                    'comment' => $existingRating->comment,
                    'tags' => $this->formatTags($existingRating->tags ?? [], $locale),
                    'created_at' => $existingRating->created_at?->toIso8601String(),
                ] : null,
                'notes' => $booking->notes,
                'can_cancel' => in_array($code, [BookingStatusCode::Pending->value, BookingStatusCode::Confirmed->value], true),
                'images' => $booking->bookingMedia->map(fn ($m) => [
                    'id' => $m->id,
                    'url' => $m->url,
                    'kind' => $m->kind,
                    'mime_type' => $m->mime_type,
                    'size_bytes' => $m->size_bytes,
                ])->values(),
                'created_at' => $booking->created_at?->toIso8601String(),
            ],
        ];
    }

    /**
     * ترجمة الأوصاف السريعة (Tags) بحسب لغة الطلب.
     * @param ?array $tags
     * @param string $locale
     * @return array<string>
     */
    public function formatTags(?array $tags, string $locale): array
    {
        if (empty($tags)) {
            return [];
        }

        $map = [
            'حسن التعامل' => ['ar' => 'حسن التعامل', 'en' => 'Good Communication', 'ur' => 'اچھا رویہ'],
            'good communication' => ['ar' => 'حسن التعامل', 'en' => 'Good Communication', 'ur' => 'اچھا رویہ'],
            'دقة الموعد' => ['ar' => 'دقة الموعد', 'en' => 'Punctuality', 'ur' => 'وقت کی پابندی'],
            'punctuality' => ['ar' => 'دقة الموعد', 'en' => 'Punctuality', 'ur' => 'وقت کی پابندی'],
            'جودة التنفيذ' => ['ar' => 'جودة التنفيذ', 'en' => 'Quality of Work', 'ur' => 'کام کا معیار'],
            'quality of work' => ['ar' => 'جودة التنفيذ', 'en' => 'Quality of Work', 'ur' => 'کام کا معیار'],
        ];

        return array_values(array_map(function ($tag) use ($map, $locale) {
            $key = mb_strtolower(trim($tag));
            return $map[$key][$locale] ?? $tag;
        }, $tags));
    }

    /**
     * تحويل الحالة الداخلية للطلب إلى المرحلة الظاهرة للعميل في تطبيق الموبايل.
     */
    private function resolveCustomerStage(string $code): string
    {
        return match ($code) {
            BookingStatusCode::Pending->value,
            BookingStatusCode::DelegateRejected->value => BookingStatusCode::Pending->value,
            BookingStatusCode::Confirmed->value => BookingStatusCode::Confirmed->value,
            BookingStatusCode::DelegateAccepted->value,
            BookingStatusCode::InProgress->value => BookingStatusCode::InProgress->value,
            BookingStatusCode::Completed->value => BookingStatusCode::Completed->value,
            BookingStatusCode::Cancelled->value => BookingStatusCode::Cancelled->value,
            default => BookingStatusCode::Pending->value,
        };
    }

    /**
     * ترجمة اسم المرحلة/الحالة بحسب تصميم الفيجما المعتمد لتطبيق الموبايل.
     * @param ?string $code
     * @param string $locale
     * @return string
     */
    public function formatStageName(?string $code, string $locale = 'ar'): string
    {
        $code = $this->resolveCustomerStage($code ?? BookingStatusCode::Pending->value);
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
     * جلب قائمة حالات الحجوزات لتطبيق الجوال مع ترجمة الاسم بحسب لغة المستخدم.
     * @return array<string, mixed>
     */
    public function statuses(): array
    {
        $locale = app()->getLocale();

        $statuses = BookingStatus::with('translations')
            ->whereNotIn('code', [
                BookingStatusCode::DelegateAccepted->value,
                BookingStatusCode::DelegateRejected->value,
            ])
            ->orderBy('id')
            ->get()
            ->map(fn (BookingStatus $status) => [
                'id' => $status->id,
                'code' => $status->code,
                'name' => $this->formatStageName($status->code, $locale),
            ])
            ->values();

        return ['data' => $statuses];
    }

    /**
     * جلب قائمة مزودي الخدمة المعتمدين لتطبيق الجوال مع السعر بحسب المدينة والخدمة الفرعية.
     * @param array|int|null $input
     * @param ?User $actor
     * @return array<string, mixed>
     */
    public function serviceProvidersOld(array|int|null $input = null, ?User $actor = null): array
    {
        if (is_int($input)) {
            $input = ['service_id' => $input];
        } else {
            $input = (array) $input;
        }

        $serviceId = !empty($input['service_id']) ? (int) $input['service_id'] : null;
        $subServiceRaw = $input['sub_service'] ?? $input['sub_service_id'] ?? $input['sub_services_id'] ?? null;
        $homeId = !empty($input['home_id']) ? (int) $input['home_id'] : null;

        $subServiceId = null;
        if (!empty($subServiceRaw)) {
            if (is_numeric($subServiceRaw)) {
                $subServiceId = (int) $subServiceRaw;
            } else {
                $subServiceId = SubService::where('code', $subServiceRaw)->value('id');
            }
        }

        if (!$serviceId && $subServiceId) {
            $serviceId = SubService::where('id', $subServiceId)->value('service_id');
        }

        $cityId = !empty($input['city_id']) ? (int) $input['city_id'] : null;
        if (!$cityId && $homeId) {
            $cityId = Home::where('id', $homeId)->value('city_id');
        } elseif (!$cityId && $actor) {
            $cityId = ResidentHome::with('home')
                ->where('user_id', $actor->id)
                ->orderByDesc('is_primary')
                ->first()?->home?->city_id;
        }

        // جلب الأسعار المعتمدة فقط إذا توفرت الخدمة الفرعية (مع مطابقة المدينة إن وُجدت)
        $prices = collect();
        if ($subServiceId) {
            $pricesQuery = SubServicePrice::query()
                ->where('sub_service_id', $subServiceId)
                ->where('is_active', true)
                ->where('approval_status', SubServicePrice::APPROVAL_APPROVED);

            if ($cityId) {
                $pricesQuery->whereHas('cities', fn ($q) => $q->where('cities.id', $cityId));
            }

            $prices = $pricesQuery->get()->keyBy('provider_profile_id');
        }

        $providersQuery = ProviderProfile::query()
            ->where('is_approved', true)
            ->whereHas('providerContracts', function ($contractQuery) {
                $contractQuery->whereHas('status', fn ($s) => $s->where('code', ContractStatusCode::Active->value))
                    ->whereDate('starts_on', '<=', today())
                    ->where(function ($q) {
                        $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today());
                    });
            })
            ->when($serviceId, fn ($query) => $query->whereHas('services', fn ($services) => $services->whereKey($serviceId)))
            ->with('user:id,name,phone')
            ->orderBy('company_name');

        // إذا تم تحديد خدمة فرعية: يتم قصر النتائج حصراً على مزودي الخدمة الذين لديهم سعر معتمد ونشط
        if ($subServiceId) {
            $approvedProviderIds = $prices->keys()->all();
            $providersQuery->whereIn('id', $approvedProviderIds);
        }

        $providers = $providersQuery
            ->get()
            ->map(function (ProviderProfile $p) use ($prices) {
                $priceRecord = $prices->get($p->id);

                return [
                    'id' => $p->id,
                    'company_name' => $p->company_name,
                    'contact_name' => $p->user?->name,
                    'phone' => $p->user?->phone,
                    'price' => $priceRecord ? (float) $priceRecord->price : null,
                    'price_id' => $priceRecord?->id,
                ];
            });

        // فلترة نهائية: استبعاد أي مزود ليس له سعر معتمد ومطابق
        if ($subServiceId) {
            $providers = $providers->filter(fn ($p) => $p['price'] !== null && $p['price'] > 0)->values();
        }

        return ['data' => $providers];
    }
    public function serviceProviders(array|int|null $input = null, ?User $actor = null): array
{
    if (is_int($input)) {
        $input = ['service_id' => $input];
    } else {
        $input = (array) $input;
    }

    $serviceId = !empty($input['service_id']) ? (int) $input['service_id'] : null;
    $subServiceRaw = $input['sub_service'] ?? $input['sub_service_id'] ?? $input['sub_services_id'] ?? null;
    $homeId = !empty($input['home_id']) ? (int) $input['home_id'] : null;

    $subServiceId = null;
    if (!empty($subServiceRaw)) {
        if (is_numeric($subServiceRaw)) {
            $subServiceId = (int) $subServiceRaw;
        } else {
            $subServiceId = SubService::where('code', $subServiceRaw)->value('id');
        }
    }

    if (!$serviceId && $subServiceId) {
        $serviceId = SubService::where('id', $subServiceId)->value('service_id');
    }

    $cityId = !empty($input['city_id']) ? (int) $input['city_id'] : null;
    if (!$cityId && $homeId) {
        $cityId = Home::where('id', $homeId)->value('city_id');
    } elseif (!$cityId && $actor) {
        $cityId = ResidentHome::with('home')
            ->where('user_id', $actor->id)
            ->orderByDesc('is_primary')
            ->first()?->home?->city_id;
    }

    // السعر العام الثابت للخدمة الفرعية (معتمد ونشط، مع مطابقة المدينة إن وُجدت)
    $priceRecord = null;
    if ($subServiceId) {
        $priceRecord = SubServicePrice::query()
            ->where('sub_service_id', $subServiceId)
            ->where('is_active', true)
            ->where('approval_status', SubServicePrice::APPROVAL_APPROVED)
            ->where('price', '>', 0)
            ->when($cityId, fn ($q) => $q->whereHas('cities', fn ($c) => $c->where('cities.id', $cityId)))
            ->orderByDesc('id')
            ->first();

        // خدمة فرعية من غير سعر معتمد = مفيش مزودين
        if (!$priceRecord) {
            return ['data' => collect()];
        }
    }

    // كل المزودين المعتمدين المربوطين بالخدمة (provider_services) ولديهم عقد نشط وساري
    $providers = ProviderProfile::query()
        ->where('is_approved', true)
        ->whereHas('providerContracts', function ($contractQuery) {
            $contractQuery->whereHas('status', fn ($s) => $s->where('code', ContractStatusCode::Active->value))
                ->whereDate('starts_on', '<=', today())
                ->where(function ($q) {
                    $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today());
                });
        })
        ->when($serviceId, fn ($query) => $query->whereHas('services', fn ($services) => $services->whereKey($serviceId)))
        ->with('user:id,name,phone')
        ->orderBy('company_name')
        ->get()
        ->map(fn (ProviderProfile $p) => [
            'id' => $p->id,
            'company_name' => $p->company_name,
            'contact_name' => $p->user?->name,
            'phone' => $p->user?->phone,
            'price' => $priceRecord ? (float) $priceRecord->price : null,
            'price_id' => $priceRecord?->id,
        ])
        ->values();

    return ['data' => $providers];
}

    /**
     * تنفيذ التغيير داخل معاملة؛ الحدث لا يخرج إلا بعد نجاح الحفظ.
     * @param array $input
     * @param ?User $actor
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function store(array $input, ?User $actor): mixed
    {
        return DB::transaction(function () use ($input, $actor) {
            $result = $this->performStore($input, $actor);
            DB::afterCommit(fn () => event(new BookingsChanged(Operation::ApiBookingStore, $actor?->id)));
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
    private function performStore(array $input, ?User $actor): mixed
    {
        $images = $input['images'] ?? [];
        $data = $input;
        unset($data['images']);

        $booking = DB::transaction(function () use ($input, $actor, $data, $images) {
            $pending = BookingStatus::where('code', BookingStatusCode::Pending->value)->firstOrFail();
            $service = Service::where('is_active', true)->lockForUpdate()->findOrFail($data['service_id']);

            $providerUserId = null;
            $serviceProviderId = null;
            $contract = null;

            if (!empty($data['service_provider_id'])) {
                $providerProfile = ProviderProfile::where('id', $data['service_provider_id'])
                    ->where('is_approved', true)
                    ->first();
                if (!$providerProfile) {
                    throw ValidationException::withMessages([
                        'service_provider_id' => __('Choose an approved provider.'),
                    ]);
                }

                $offersService = $providerProfile->services()
                    ->where('services.id', $service->id)
                    ->exists();
                if (!$offersService) {
                    throw ValidationException::withMessages([
                        'service_provider_id' => __('Choose a provider assigned to this service.'),
                    ]);
                }

                $contract = ProviderContract::query()
                    ->where('provider_profile_id', $providerProfile->id)
                    ->whereHas('status', fn ($s) => $s->where('code', ContractStatusCode::Active->value))
                    ->whereDate('starts_on', '<=', today())
                    ->where(function ($q) {
                        $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today());
                    })
                    ->orderByDesc('starts_on')
                    ->first();
                if (!$contract) {
                    throw ValidationException::withMessages([
                        'service_provider_id' => __('Provider needs an active contract before assignment.'),
                    ]);
                }

                $serviceProviderId = $providerProfile->id;
                $providerUserId = $providerProfile->user_id;
            }

            $residentHomeId = $data['resident_home_id'] ?? null;
            if (!$residentHomeId && !empty($data['home_id'])) {
                $residentHomeId = ResidentHome::where('home_id', $data['home_id'])
                    ->where('user_id', $actor->id)
                    ->value('id');
            }
            $homeId = $data['home_id'] ?? null;
            if (!$homeId && $residentHomeId) {
                $homeId = ResidentHome::where('id', $residentHomeId)->value('home_id');
            }

            $subServicePriceId = $data['sub_service_price_id'] ?? $data['price_id'] ?? null;
            $dynamicPrice = null;

            if ($subServicePriceId) {
                $priceRecord = SubServicePrice::query()
                    ->where('id', $subServicePriceId)
                    ->where('is_active', true)
                    ->where('approval_status', SubServicePrice::APPROVAL_APPROVED)
                    ->first();
                if ($priceRecord) {
                    $dynamicPrice = $priceRecord->price;
                    $subServicePriceId = $priceRecord->id;
                } else {
                    $subServicePriceId = null;
                }
            }

            if ($dynamicPrice === null && !empty($data['sub_service_id']) && $serviceProviderId) {
                $cityId = null;
                if (!empty($homeId)) {
                    $cityId = Home::where('id', $homeId)->value('city_id');
                } elseif ($residentHomeId) {
                    $cityId = ResidentHome::with('home')->find($residentHomeId)?->home?->city_id;
                }
                if ($cityId) {
                    $priceRecord = SubServicePrice::query()
                        ->where('provider_profile_id', $serviceProviderId)
                        ->where('sub_service_id', $data['sub_service_id'])
                        ->where('is_active', true)
                        ->where('approval_status', SubServicePrice::APPROVAL_APPROVED)
                        ->whereHas('cities', fn ($q) => $q->where('cities.id', $cityId))
                        ->first();
                    if ($priceRecord) {
                        $dynamicPrice = $priceRecord->price;
                        $subServicePriceId = $priceRecord->id;
                    }
                }
            }

            $booking = $actor->bookings()->create($data + [
                'home_id' => $homeId,
                'booking_status_id' => $pending->id,
                'total_amount' => $dynamicPrice ?? $service->base_price,
                'sub_service_price_id' => $subServicePriceId,
                'provider_id' => $providerUserId,
                'service_provider_id' => $serviceProviderId,
                'resident_home_id' => $residentHomeId,
            ]);

            if (!empty($images) && is_array($images)) {
                foreach ($images as $image) {
                    if ($image instanceof \Illuminate\Http\UploadedFile) {
                        $this->mediaStorage->store($booking, $image, $actor, 'photo');
                    }
                }
            }

            $booking->statusHistory()->create([
                'booking_status_id' => $pending->id,
                'changed_by' => $actor->id,
                'note' => 'Created by resident',
            ]);

            if ($serviceProviderId && $contract) {
                BookingProviderAssignment::query()->create([
                    'booking_id' => $booking->id,
                    'provider_profile_id' => $serviceProviderId,
                    'provider_contract_id' => $contract->id,
                    'assigned_at' => now(),
                    'provider_note' => $data['notes'] ?? null,
                ]);
            }

            return $booking;
        });

        $booking->load(['service.translations', 'subService.translations', 'status.translations', 'serviceProvider.user', 'home', 'bookingMedia']);

        // الحجز الجديد لم تبدأ له أي عملية دفع.
        return ['data' => array_merge($booking->toArray(), [
            'payment_status' => 'unpaid',
            'is_paid' => false,
            'can_pay' => $booking->total_amount > 0,
        ])];
    }

    /**
     * تنفيذ التغيير داخل معاملة؛ الحدث لا يخرج إلا بعد نجاح الحفظ.
     * @param array $input
     * @param ?User $actor
     * @param int $bookingId
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function cancel(array $input, ?User $actor, int $bookingId): mixed
    {
        return DB::transaction(function () use ($input, $actor, $bookingId) {
            $result = $this->performCancel($input, $actor, $bookingId);
            DB::afterCommit(fn () => event(new BookingsChanged(Operation::ApiBookingCancel, $actor?->id)));
            return $result;
        });
    }

    /**
     * قواعد العملية؛ المعاملة والتبليغ مسؤولية المدخل العام للخدمة.
     * @param array $input
     * @param ?User $actor
     * @param int $bookingId
     * @return mixed
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    private function performCancel(array $input, ?User $actor, int $bookingId): mixed
    {
        $data = $input;

        
        $booking = DB::transaction(function () use ($input, $actor, $bookingId, $data) {
            $booking = $actor->bookings()->lockForUpdate()->findOrFail($bookingId);
            DomainViolation::unless(in_array($booking->status()->value('code'), [BookingStatusCode::Pending->value, BookingStatusCode::Confirmed->value], true), FailureReason::Conflict, __('This booking can no longer be cancelled.'));
            $cancelled = BookingStatus::where('code', BookingStatusCode::Cancelled->value)->firstOrFail();
            $booking->update([
                'booking_status_id' => $cancelled->id,
                'notes' => trim(($booking->notes ? $booking->notes."\n" : '').'Cancellation: '.$data['reason']),
            ]);
            $booking->statusHistory()->create([
                'booking_status_id' => $cancelled->id,
                'changed_by' => $actor->id, 'note' => $data['reason'],
            ]);

            return $booking;
        });

        return ['data' => $booking->fresh()->load('status.translations')];
    }

    /** عرض طلبات العمل الإضافي للعميل (لجميع طلباته أو لطلب محدد). */
    public function additionalWorks(?int $bookingId, array $input, ?User $actor): array
    {
        DomainViolation::unless($actor, FailureReason::Unauthorized, __('Unauthenticated.'));

        $query = BookingAdditionalWork::query()
            ->with(['status.translations', 'payments.status'])
            ->whereHas('booking', fn ($q) => $q->where('resident_id', $actor->id))
            ->latest('id');

        if ($bookingId !== null) {
            $exists = Booking::query()->where('resident_id', $actor->id)->whereKey($bookingId)->exists();
            DomainViolation::unless($exists, FailureReason::NotFound, __('Booking not found.'));
            $query->where('booking_id', $bookingId);
        } elseif (!empty($input['booking_id'])) {
            $query->where('booking_id', (int) $input['booking_id']);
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

    /** موافقة العميل على طلب العمل الإضافي وإضافة تكلفته لإجمالي الطلب. */
    public function approveAdditionalWork(int $bookingId, int $workId, ?User $actor): array
    {
        return $this->decideAdditionalWork($bookingId, $workId, $actor, true);
    }

    /** رفض العميل لطلب العمل الإضافي. */
    public function rejectAdditionalWork(int $bookingId, int $workId, ?User $actor): array
    {
        return $this->decideAdditionalWork($bookingId, $workId, $actor, false);
    }

    /**
     * تنفيذ قرار العميل (موافقة أو رفض) على طلب العمل الإضافي.
     *
     * @return array<string, mixed>
     */
    private function decideAdditionalWork(int $bookingId, int $workId, ?User $actor, bool $approve): array
    {
        DomainViolation::unless($actor, FailureReason::Unauthorized, __('Unauthenticated.'));

        $targetCode = $approve ? BookingStatusCode::Confirmed->value : BookingStatusCode::Cancelled->value;
        $targetStatusId = BookingStatus::query()->where('code', $targetCode)->value('id');
        DomainViolation::unless($targetStatusId, FailureReason::Configuration, __('Target booking status is not configured.'));

        $result = DB::transaction(function () use ($bookingId, $workId, $actor, $approve, $targetStatusId) {
            $booking = Booking::query()
                ->where('resident_id', $actor->id)
                ->whereKey($bookingId)
                ->lockForUpdate()
                ->first();

            DomainViolation::unless($booking, FailureReason::NotFound, __('Booking not found.'));

            $work = BookingAdditionalWork::query()
                ->with('status')
                ->where('booking_id', $booking->id)
                ->whereKey($workId)
                ->lockForUpdate()
                ->first();

            DomainViolation::unless($work, FailureReason::NotFound, __('Additional work request not found.'));
            DomainViolation::unless(
                $work->status?->code === BookingStatusCode::Pending->value,
                FailureReason::Conflict,
                __('This additional work request has already been processed.')
            );

            $work->update([
                'status_id' => $targetStatusId,
                'approved_at' => $approve ? now() : null,
            ]);

            $freshBooking = $booking->fresh(['payments.status', 'bookingAdditionalWork.status.translations', 'bookingAdditionalWork.payments.status']);
            $freshWork = $work->fresh(['status.translations', 'payments.status']);

            DB::afterCommit(function () use ($freshBooking, $freshWork, $approve, $actor): void {
                app(\App\Modules\Notifications\Services\TechnicianNotificationService::class)
                    ->notifyAdditionalWorkDecision($freshBooking, $freshWork, $approve);
                event(new BookingsChanged(Operation::ApiBookingAdditionalWorkDecision, $actor->id));
            });

            return [$freshBooking, $freshWork];
        });

        /** @var Booking $freshBooking */
        /** @var BookingAdditionalWork $freshWork */
        [$freshBooking, $freshWork] = $result;
        $locale = app()->getLocale();

        return [
            'status' => true,
            'message' => $approve
                ? __('Additional work approved. You can pay for it separately.')
                : __('Additional work rejected.'),
            'data' => [
                'additional_work' => $freshWork->toApiArray($locale),
                'total_amount' => $freshBooking->total_amount,
            ],
        ];
    }
}
