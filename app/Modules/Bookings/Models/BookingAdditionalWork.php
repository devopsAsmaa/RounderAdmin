<?php

namespace App\Modules\Bookings\Models;

use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Finance\Models\Payment;
use App\Modules\Identity\Models\User;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** يمثل بيانات booking_additional_work وعلاقاتها بالمفاتيح الأجنبية في قاعدة البيانات. */
class BookingAdditionalWork extends Model
{
    protected $table = 'booking_additional_work';

    /** الحقول المسموح حفظها؛ يجب تمرير البيانات المتحقق منها فقط من طبقة الطلب. */
    protected $fillable = [
        'booking_id',
        'provider_id',
        'reference',
        'description',
        'amount',
        'status_id',
        'approved_at',
    ];

    /**
     * أنواع البيانات المسموح إرجاعها وحفظها عبر Eloquent.
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_id' => 'integer',
            'provider_id' => 'integer',
            'amount' => 'decimal:2',
            'status_id' => 'integer',
            'approved_at' => 'datetime:Y-m-d H:i:s',
        ];
    }

    /**
     * السجل المرتبط عبر booking_id.
     * @return BelongsTo
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class, 'booking_id');
    }

    /**
     * السجل المرتبط عبر provider_id.
     * @return BelongsTo
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'provider_id');
    }

    /**
     * السجل المرتبط عبر status_id.
     * @return BelongsTo
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(BookingStatus::class, 'status_id');
    }

    /** عمليات الدفع المستقلة الخاصة بهذا العمل الإضافي. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'booking_additional_work_id');
    }

    /** حالة دفع العمل الإضافي: unpaid أو pending أو failed أو paid أو refunded. */
    public function paymentState(): string
    {
        $codes = $this->payments->sortByDesc('id')->map(fn ($p) => $p->status?->code);

        if ($codes->contains('paid')) {
            return 'paid';
        }

        return $codes->first() ?? 'unpaid';
    }

    /** آخر عملية دفع ناجحة لهذا العمل الإضافي. */
    public function latestPaidPayment(): ?Payment
    {
        return $this->payments
            ->sortByDesc('id')
            ->first(fn ($p) => $p->status?->code === \App\Modules\Finance\Enums\PaymentStatusCode::Paid->value);
    }

    /**
     * تمثيل موحّد للعمل الإضافي في واجهات API.
     *
     * @return array<string, mixed>
     */
    public function toApiArray(string $locale = 'ar'): array
    {
        $statusCode = $this->status?->code ?? 'pending';
        $statusName = $this->status?->translations->firstWhere('locale', $locale)?->name ?? $statusCode;
        $paymentState = $this->paymentState();
        $paidPayment = $this->latestPaidPayment();

        return [
            'id' => $this->id,
            'booking_id' => $this->booking_id,
            'reference' => $this->reference,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'status_code' => $statusCode,
            'status_name' => $statusName,
            'is_approved' => $statusCode === BookingStatusCode::Confirmed->value,
            'is_rejected' => $statusCode === BookingStatusCode::Cancelled->value,
            'payment_status' => $paymentState,
            'is_paid' => $paymentState === 'paid',
            'payment_method' => $paidPayment?->payment_method,
            'is_installment' => (bool) ($paidPayment?->is_installment ?? false),
            'can_pay' => $paymentState !== 'paid'
                && $statusCode === BookingStatusCode::Confirmed->value
                && (float) $this->amount > 0,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

}
