<?php

namespace App\Modules\Finance\Services;

use App\Modules\Bookings\Models\Booking;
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
        $booking = Booking::where('resident_id', $user->id)->findOrFail($bookingId);

        abort_if($booking->status?->code === 'cancelled', 422, 'الحجز ملغي.');
        abort_if($this->isPaid($booking->id), 422, 'الحجز مدفوع بالفعل.');

        $cents = (int) round((float) $booking->total_amount * 100);
        abort_if($cents <= 0, 422, 'لا يوجد مبلغ مستحق.');

        $intention = $this->paymob->createIntention($user, $cents, $methodId);

        // صف جديد لكل محاولة، و reference = رقم الطلب في Paymob.
        $payment = Payment::create([
            'booking_id' => $booking->id,
            'payment_status_id' => $this->statusId(PaymentStatusCode::Pending),
            'amount' => $booking->total_amount,
            'reference' => $intention['order_id'],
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

            Booking::whereKey($payment->booking_id)->lockForUpdate()->first();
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

            if ($this->isPaid($payment->booking_id)) {
                Log::critical('Paymob: booking paid twice, refund needed', ['payment_id' => $payment->id]);
            }

            $this->setStatus($payment, PaymentStatusCode::Paid);
        });
    }

    private function isPaid(int $bookingId): bool
    {
        return Payment::where('booking_id', $bookingId)
            ->where('payment_status_id', $this->statusId(PaymentStatusCode::Paid))
            ->exists();
    }

    private function statusId(PaymentStatusCode $code): int
    {
        return PaymentStatus::where('code', $code->value)->firstOrFail()->id;
    }

    private function setStatus(Payment $payment, PaymentStatusCode $code): void
    {
        $payment->update(['payment_status_id' => $this->statusId($code)]);
    }
}
