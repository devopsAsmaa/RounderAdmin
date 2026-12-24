<?php

namespace App\Modules\Bookings\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Requests\ApiTechnicianAcceptOrderRequest;
use App\Modules\Bookings\Requests\ApiTechnicianAdditionalWorkRequest;
use App\Modules\Bookings\Requests\ApiTechnicianConfirmOrderRequest;
use App\Modules\Bookings\Requests\ApiTechnicianDeclineOrderRequest;
use App\Modules\Bookings\Requests\ApiTechnicianOrderIndexRequest;
use App\Modules\Bookings\Requests\ApiTechnicianSendOtpRequest;
use App\Modules\Bookings\Requests\ApiTechnicianStartOrderRequest;
use App\Modules\Bookings\Requests\ApiTechnicianUpdateStatusRequest;
use App\Modules\Bookings\Services\ApiTechnicianBookingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** متحكم HTTP لطلبات الفني المعتمد؛ يفوض كافة قواعد العمل إلى الخدمة. */
class TechnicianBookingController extends Controller
{
    public function __construct(private readonly ApiTechnicianBookingService $service)
    {
    }

    /**
     * إرجاع قائمة حالات الطلبات المتاحة للفني.
     * @return JsonResponse
     */
    public function statuses(): JsonResponse
    {
        return response()->json($this->service->statuses(), 200);
    }

    /**
     * إرجاع قائمة الطلبات المسندة للفني.
     * @param ApiTechnicianOrderIndexRequest $request
     * @return JsonResponse
     */
    public function index(ApiTechnicianOrderIndexRequest $request): JsonResponse
    {
        return response()->json($this->service->index($request->validated(), $request->user()), 200);
    }

    /**
     * إرجاع تفاصيل طلب محدد للفني.
     * @param int $bookingId
     * @param Request $request
     * @return JsonResponse
     */
    public function show(int $bookingId, Request $request): JsonResponse
    {
        return response()->json($this->service->show($bookingId, $request->user()), 200);
    }

    /**
     * توليد وإرسال رمز تحقق OTP للعميل لتأكيد إتمام الخدمة.
     * @param int $bookingId
     * @param ApiTechnicianSendOtpRequest $request
     * @return JsonResponse
     */
    public function sendOtp(int $bookingId, ApiTechnicianSendOtpRequest $request): JsonResponse
    {
        return response()->json($this->service->sendOtp($bookingId, $request->user()), 200);
    }

    /**
     * قبول الفني للطلب المسند إليه.
     * @param int $bookingId
     * @param ApiTechnicianAcceptOrderRequest $request
     * @return JsonResponse
     */
    public function acceptOrder(int $bookingId, ApiTechnicianAcceptOrderRequest $request): JsonResponse
    {
        return response()->json($this->service->acceptOrder($bookingId, $request->validated(), $request->user()), 200);
    }

    /**
     * اعتذار / رفض الفني للطلب المسند إليه.
     * @param int $bookingId
     * @param ApiTechnicianDeclineOrderRequest $request
     * @return JsonResponse
     */
    public function declineOrder(int $bookingId, ApiTechnicianDeclineOrderRequest $request): JsonResponse
    {
        return response()->json($this->service->declineOrder($bookingId, $request->validated(), $request->user()), 200);
    }

    /**
     * بدء تنفيذ الطلب ورفع صورة قبل العمل (image_before).
     * @param int $bookingId
     * @param ApiTechnicianStartOrderRequest $request
     * @return JsonResponse
     */
    public function startOrder(int $bookingId, ApiTechnicianStartOrderRequest $request): JsonResponse
    {
        $input = $request->validated();
        if ($request->hasFile('image_before')) {
            $input['image_before'] = $request->file('image_before');
        }

        return response()->json($this->service->startOrder($bookingId, $input, $request->user()), 200);
    }

    /**
     * تأكيد إتمام الطلب بالصورة بعد التنفيذ والرمز المستلم من العميل.
     * @param int $bookingId
     * @param ApiTechnicianConfirmOrderRequest $request
     * @return JsonResponse
     */
    public function confirmOrder(int $bookingId, ApiTechnicianConfirmOrderRequest $request): JsonResponse
    {
        $input = $request->validated();
        if ($request->hasFile('image_after')) {
            $input['image_after'] = $request->file('image_after');
        }

        return response()->json($this->service->confirmOrder($bookingId, $input, $request->user()), 200);
    }

    /**
     * عرض جميع طلبات العمل الإضافي الخاصة بالفني.
     */
    public function allAdditionalWorks(\Illuminate\Http\Request $request): JsonResponse
    {
        return response()->json(
            $this->service->additionalWorks(null, $request->only(['status_code', 'booking_id']), $request->user()),
            200
        );
    }

    /**
     * عرض طلبات العمل الإضافي لطلب محدد مسند للفني.
     */
    public function additionalWorks(int $bookingId, \Illuminate\Http\Request $request): JsonResponse
    {
        return response()->json(
            $this->service->additionalWorks($bookingId, $request->only(['status_code']), $request->user()),
            200
        );
    }

    /**
     * إرسال طلب عمل إضافي من الفني على الطلب المسند إليه (يُرسل إشعاراً للعميل للموافقة).
     */
    public function requestAdditionalWork(int $bookingId, ApiTechnicianAdditionalWorkRequest $request): JsonResponse
    {
        return response()->json(
            $this->service->requestAdditionalWork($bookingId, $request->validated(), $request->user()),
            201
        );
    }

    /**
     * تحديث حالة الطلب من قبل الفني (مثلاً: الفني في الطريق أو مكتمل).
     * @param int $bookingId
     * @param ApiTechnicianUpdateStatusRequest $request
     * @return JsonResponse
     */
    public function updateStatus(int $bookingId, ApiTechnicianUpdateStatusRequest $request): JsonResponse
    {
        $input = $request->validated();
        if ($request->hasFile('image_after')) {
            $input['image_after'] = $request->file('image_after');
        }

        return response()->json($this->service->updateStatus($bookingId, $input, $request->user()), 200);
    }
}
