<?php

namespace App\Modules\Finance\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\BookingPaymentService;
use App\Modules\Finance\Services\PaymobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymobController extends Controller
{
    public function methods(PaymobService $paymob): JsonResponse
    {
        $name = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return response()->json([
            'data' => array_map(fn ($m) => [
                'id' => $m['id'],
                'code' => $m['code'],
                'name' => $m[$name],
                'image_url' => $m['image_url'] ?? null,
            ], $paymob->methods()),
        ]);
    }

    public function pay(Request $request, int $booking, BookingPaymentService $payments, PaymobService $paymob): JsonResponse
    {
        $data = $request->validate([
            'payment_method_id' => ['nullable', 'integer', Rule::in(array_column($paymob->methods(), 'id'))],
        ]);

        $methodId = isset($data['payment_method_id']) ? (int) $data['payment_method_id'] : null;

        return response()->json($payments->start($request->user(), $booking, $methodId), 201);
    }

    /** بدء عملية دفع مستقلة لطلب عمل إضافي معتمد. */
    public function payAdditionalWork(Request $request, int $booking, int $work, BookingPaymentService $payments, PaymobService $paymob): JsonResponse
    {
        $data = $request->validate([
            'payment_method_id' => ['nullable', 'integer', Rule::in(array_column($paymob->methods(), 'id'))],
        ]);

        $methodId = isset($data['payment_method_id']) ? (int) $data['payment_method_id'] : null;

        return response()->json($payments->startAdditionalWork($request->user(), $booking, $work, $methodId), 201);
    }

    /** بدء عملية دفع لبلاغ طوارئ. */
    public function payEmergency(Request $request, int $emergency, BookingPaymentService $payments, PaymobService $paymob): JsonResponse
    {
        $data = $request->validate([
            'payment_method_id' => ['nullable', 'integer', Rule::in(array_column($paymob->methods(), 'id'))],
        ]);

        $methodId = isset($data['payment_method_id']) ? (int) $data['payment_method_id'] : null;

        return response()->json($payments->startEmergency($request->user(), $emergency, $methodId), 201);
    }

    public function show(Request $request, int $payment): JsonResponse
    {
        $userId = $request->user()->id;
        $record = Payment::where(function ($q) use ($userId) {
            $q->whereHas('booking', fn ($bq) => $bq->where('resident_id', $userId))
              ->orWhereHas('emergencyRequest', fn ($eq) => $eq->where('resident_id', $userId));
        })->findOrFail($payment);

        return response()->json([
            'payment_id' => $record->id,
            'status' => $record->status->code,
            'amount' => $record->amount,
            'payment_method' => $record->payment_method,
            'is_installment' => (bool) $record->is_installment,
        ]);
    }

    public function webhook(Request $request, PaymobService $paymob, BookingPaymentService $payments): JsonResponse
    {
        $obj = (array) $request->input('obj', []);

        abort_unless($paymob->hasValidSignature($obj, (string) $request->query('hmac')), 403);

        if ($request->input('type') === 'TRANSACTION') {
            $payments->handleTransaction($obj);
        }

        return response()->json(['received' => true]);
    }

    /** صفحة الرجوع للعرض فقط، ولا تغير حالة الدفع. */
    public function return()
    {
        return response('<meta charset="utf-8"><p dir="rtl">ارجع للتطبيق لمعرفة حالة الدفع.</p>');
    }
}
