<?php

namespace App\Modules\Finance\Models;

use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingAdditionalWork;
use App\Modules\Catalog\Models\ResidentSubscription;
use App\Modules\Emergencies\Models\EmergencyRequest;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** يمثل بيانات payments وعلاقاتها بالمفاتيح الأجنبية في قاعدة البيانات. */
class Payment extends Model
{
    protected $table = 'payments';

    /** الحقول المسموح حفظها؛ يجب تمرير البيانات المتحقق منها فقط من طبقة الطلب. */
    protected $fillable = [
        'booking_id',
        'booking_additional_work_id',
        'emergency_request_id',
        'payment_status_id',
        'amount',
        'reference',
        'payment_method',
        'payment_method_id',
        'is_installment',
    ];

    /**
     * أنواع البيانات المسموح إرجاعها وحفظها عبر Eloquent.
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'booking_id' => 'integer',
            'booking_additional_work_id' => 'integer',
            'emergency_request_id' => 'integer',
            'payment_status_id' => 'integer',
            'amount' => 'decimal:2',
            'payment_method_id' => 'integer',
            'is_installment' => 'boolean',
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

    /** العمل الإضافي المرتبط بالدفع . */
    public function additionalWork(): BelongsTo
    {
        return $this->belongsTo(BookingAdditionalWork::class, 'booking_additional_work_id');
    }

    /** بلاغ الطوارئ المرتبط بالدفع . */
    public function emergencyRequest(): BelongsTo
    {
        return $this->belongsTo(EmergencyRequest::class, 'emergency_request_id');
    }

    /**
     * السجل المرتبط عبر payment_status_id.
     * @return BelongsTo
     */
    public function status(): BelongsTo
    {
        return $this->belongsTo(PaymentStatus::class, 'payment_status_id');
    }

    /**
     * السجلات التابعة عبر payment_id.
     * @return HasMany
     */
    public function associationLedgerEntries(): HasMany
    {
        return $this->hasMany(AssociationLedgerEntry::class, 'payment_id');
    }

    /**
     * السجلات التابعة عبر payment_id.
     * @return HasMany
     */
    public function residentSubscriptions(): HasMany
    {
        return $this->hasMany(ResidentSubscription::class, 'payment_id');
    }

}
