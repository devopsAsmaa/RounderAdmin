<?php

namespace App\Modules\Finance\Services;

use App\Core\Enums\FailureReason;
use App\Core\Exceptions\DomainViolation;
use App\Modules\Bookings\Enums\BookingStatusCode;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingAdditionalWork;
use App\Modules\Emergencies\Enums\EmergencyStatusCode;
use App\Modules\Emergencies\Models\EmergencyRequest;
use App\Modules\Emergencies\Services\EmergencyAutoAssignmentService;
use App\Modules\Finance\Enums\PaymentStatusCode;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\PaymentStatus;
use App\Modules\Identity\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** قواعد دفع الحجوزات. */
class BookingPaymentService
{
    public function __construct(private PaymobService $paymob) {}

    public function start(User $user, int $bookingId, ?int $methodId = null): array
    {
        // الحجز لازم يكون ملك المستخدم، والمبلغ من قاعدة البيانات وليس من التطبيق.
        $booking = Booking::where('resident_id', $user->id)->find($bookingId);
        DomainViolation::unless($booking, FailureReason::NotFound, 'الحجز غير موجود.');

        DomainViolation::rejectIf($booking->status?->code === 'cancelled', FailureReason::InvalidInput, 'الحجز ملغي.');
        DomainViolation::rejectIf($this->isOriginalPaid($booking->id), FailureReason::InvalidInput, 'الحجز مدفوع بالفعل.');

        return $this->initiatePaymobPayment($user, $booking->id, null, null, (float) $booking->total_amount, $methodId);
    }

    /** بدء عملية دفع مستقلة لطلب عمل إضافي معتمد. */
    public function startAdditionalWork(User $user, int $bookingId, int $workId, ?int $methodId = null): array
    {
        $booking = Booking::where('resident_id', $user->id)->find($bookingId);
        DomainViolation::unless($booking, FailureReason::NotFound, 'الحجز غير موجود.');

        $work = BookingAdditionalWork::with('status')
            ->where('booking_id', $booking->id)
            ->find($workId);
        DomainViolation::unless($work, FailureReason::NotFound, 'طلب العمل الإضافي غير موجود.');

        DomainViolation::rejectIf(
            $work->status?->code !== BookingStatusCode::Confirmed->value,
            FailureReason::InvalidInput,
            'الطلب الإضافي غير معتمد للدفع.'
        );
        DomainViolation::rejectIf(
            $this->isAdditionalWorkPaid($work->id),
            FailureReason::InvalidInput,
            'الطلب الإضافي مدفوع بالفعل.'
        );

        return $this->initiatePaymobPayment($user, $booking->id, $work->id, null, (float) $work->amount, $methodId);
    }

    /** بدء عملية دفع لبلاغ طوارئ. */
    public function startEmergency(User $user, int $emergencyId, ?int $methodId = null): array
    {
        $emergency = EmergencyRequest::with('status')
            ->where('resident_id', $user->id)
            ->find($emergencyId);
        DomainViolation::unless($emergency, FailureReason::NotFound, 'بلاغ الطوارئ غير موجود.');

        DomainViolation::rejectIf(
            $emergency->status?->code === EmergencyStatusCode::Cancelled->value,
            FailureReason::InvalidInput,
            'بلاغ الطوارئ ملغي.'
        );
        DomainViolation::rejectIf(
            $this->isEmergencyPaid($emergency->id),
            FailureReason::InvalidInput,
            'بلاغ الطوارئ مدفوع بالفعل.'
        );

        return $this->initiatePaymobPayment($user, null, null, $emergency->id, (float) $emergency->total_amount, $methodId);
    }

    private function initiatePaymobPayment(
        User $user,
        ?int $bookingId,
        ?int $additionalWorkId,
        ?int $emergencyRequestId,
        float $amount,
        ?int $methodId
    ): array {
        $cents = (int) round($amount * 100);
        DomainViolation::rejectIf($cents <= 0, FailureReason::InvalidInput, 'لا يوجد مبلغ مستحق.');

        $intention = $this->paymob->createIntention($user, $cents, $methodId);

        // صف جديد لكل محاولة، و reference = رقم الطلب في Paymob.
        $payment = Payment::create([
            'booking_id' => $bookingId,
            'booking_additional_work_id' => $additionalWorkId,
            'emergency_request_id' => $emergencyRequestId,
            'payment_status_id' => $this->statusId(PaymentStatusCode::Pending),
            'amount' => $amount,
            'reference' => $intention['order_id'],
            'payment_method_id' => $methodId,
        ]);

        return ['payment_id' => $payment->id, 'payment_url' => $intention['payment_url']];
    }

    /** يستدعى فقط بعد التحقق من التوقيع. */
    public function handleTransaction(array $obj): void
    {
        DB::transaction(function () use ($obj) {
            // order.id داخل التوقيع، بعكس merchant_order_id.
            $payment = Payment::where('reference', (string) data_get($obj, 'order.id'))
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                Log::warning('Paymob: payment not found', ['order' => data_get($obj, 'order.id')]);

                return;
            }

            if ($payment->booking_id !== null) {
                Booking::whereKey($payment->booking_id)->lockForUpdate()->first();
            } elseif ($payment->emergency_request_id !== null) {
                EmergencyRequest::whereKey($payment->emergency_request_id)->lockForUpdate()->first();
            }
            $current = $payment->status->code;

            if (data_get($obj, 'is_refunded') === true || data_get($obj, 'is_voided') === true) {
                if ($current === PaymentStatusCode::Paid->value) {
                    $this->setStatus($payment, PaymentStatusCode::Refunded);
                }

                return;
            }

            // تجاهل المعلق، والتكرار، وأي تحديث بعد الدفع أو الاسترداد.
            if (data_get($obj, 'pending') === true
                || in_array($current, [PaymentStatusCode::Paid->value, PaymentStatusCode::Refunded->value], true)) {
                return;
            }

            $this->recordMethodMetadata($payment, $obj);

            if (data_get($obj, 'success') !== true) {
                $this->setStatus($payment, PaymentStatusCode::Failed);

                return;
            }

            $expected = (int) round((float) $payment->amount * 100);

            if ((int) data_get($obj, 'amount_cents') !== $expected
                || data_get($obj, 'currency') !== config('paymob.currency')) {
                Log::critical('Paymob: amount or currency mismatch', ['payment_id' => $payment->id]);

                return;
            }

            $alreadyPaid = match (true) {
                $payment->emergency_request_id !== null => $this->isEmergencyPaid($payment->emergency_request_id),
                $payment->booking_additional_work_id !== null => $this->isAdditionalWorkPaid($payment->booking_additional_work_id),
                default => $this->isOriginalPaid((int) $payment->booking_id),
            };

            if ($alreadyPaid) {
                Log::critical('Paymob: booking paid twice, refund needed', ['payment_id' => $payment->id]);
            }

            $this->setStatus($payment, PaymentStatusCode::Paid);

            // التعيين التلقائي لطلب الطوارئ يتم فقط بعد تأكيد الدفع من الويبهوك
            if ($payment->emergency_request_id !== null && ! $alreadyPaid) {
                $emergency = EmergencyRequest::with('payments.status')
                    ->find($payment->emergency_request_id);

                if ($emergency) {
                    app(EmergencyAutoAssignmentService::class)->assignIfMatched($emergency);
                }
            }
        });
    }

    private function isOriginalPaid(int $bookingId): bool
    {
        return Payment::where('booking_id', $bookingId)
            ->whereNull('booking_additional_work_id')
            ->where('payment_status_id', $this->statusId(PaymentStatusCode::Paid))
            ->exists();
    }

    private function isAdditionalWorkPaid(int $workId): bool
    {
        return Payment::where('booking_additional_work_id', $workId)
            ->where('payment_status_id', $this->statusId(PaymentStatusCode::Paid))
            ->exists();
    }

    private function isEmergencyPaid(int $emergencyId): bool
    {
        return Payment::where('emergency_request_id', $emergencyId)
            ->where('payment_status_id', $this->statusId(PaymentStatusCode::Paid))
            ->exists();
    }

    private function statusId(PaymentStatusCode $code): int
    {
        return PaymentStatus::where('code', $code->value)->firstOrFail()->id;
    }

    private function recordMethodMetadata(Payment $payment, array $obj): void
    {
        $subType = trim((string) data_get($obj, 'source_data.sub_type', ''));
        $type = trim((string) data_get($obj, 'source_data.type', ''));
        $integrationId = data_get($obj, 'integration_id');

        $methodName = $subType !== '' ? $subType : ($type !== '' ? $type : null);
        $combined = strtolower($subType . ' ' . $type);
        $isInstallment = str_contains($combined, 'tabby') || str_contains($combined, 'tamara');

        $updates = ['is_installment' => $isInstallment];
        if ($methodName !== null) {
            $updates['payment_method'] = substr($methodName, 0, 50);
        }
        if (is_numeric($integrationId) && (int) $integrationId > 0) {
            $updates['payment_method_id'] = (int) $integrationId;
        }

        $payment->update($updates);
    }

    private function setStatus(Payment $payment, PaymentStatusCode $code): void
    {
        $payment->update(['payment_status_id' => $this->statusId($code)]);
    }
}
