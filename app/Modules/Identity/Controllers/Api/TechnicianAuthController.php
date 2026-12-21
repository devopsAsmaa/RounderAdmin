<?php

namespace App\Modules\Identity\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Requests\ApiAuthLogoutRequest;
use App\Modules\Identity\Requests\ApiForgotPasswordRequest;
use App\Modules\Identity\Requests\ApiResetPasswordRequest;
use App\Modules\Identity\Requests\ApiTechnicianAvailabilityRequest;
use App\Modules\Identity\Requests\ApiTechnicianDeviceTokenRequest;
use App\Modules\Identity\Requests\ApiTechnicianLocationRequest;
use App\Modules\Identity\Requests\ApiTechnicianLoginRequest;
use App\Modules\Identity\Services\ApiAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** متحكم عمليات المصادقة والملف الشخصي للفنيين. */
class TechnicianAuthController extends Controller
{
    public function __construct(private readonly ApiAuthService $service)
    {
    }

    /**
     * تسجيل دخول الفني.
     * @param ApiTechnicianLoginRequest $request
     * @return JsonResponse
     */
    public function login(ApiTechnicianLoginRequest $request): JsonResponse
    {
        return response()->json($this->service->technicianLogin($request->validated(), null), 200);
    }

    /**
     * إرجاع بيانات الملف الشخصي للفني.
     * @param Request $request
     * @return JsonResponse
     */
    public function profile(Request $request): JsonResponse
    {
        return response()->json($this->service->technicianProfile($request->user()), 200);
    }

    /**
     * استعلام حالة توفر الفني الحالية (جاهز للخدمة / غير متاح / مشغول).
     * @param Request $request
     * @return JsonResponse
     */
    public function getAvailability(Request $request): JsonResponse
    {
        $data = $this->service->technicianAvailability($request->user());

        return response()->json([
            'status' => true,
            'data' => $data,
        ], 200);
    }

    /**
     * تحديث حالة توفر الفني (تبديل الحالة أو إرسال available: true/false).
     * @param ApiTechnicianAvailabilityRequest $request
     * @return JsonResponse
     */
    public function updateAvailability(ApiTechnicianAvailabilityRequest $request): JsonResponse
    {
        return response()->json($this->service->updateTechnicianAvailability($request->validated(), $request->user()), 200);
    }

    /**
     * تحديث الموقع الجغرافي الحالي للفني وبثه لحظياً.
     */
    public function location(ApiTechnicianLocationRequest $request): JsonResponse
    {
        return response()->json($this->service->updateTechnicianLocation($request->validated(), $request->user()), 200);
    }

    /**
     * تسجيل أو تحديث رمز إشعارات Firebase (FCM Token) لجهاز الفني.
     */
    public function updateDeviceToken(ApiTechnicianDeviceTokenRequest $request): JsonResponse
    {
        return response()->json($this->service->updateTechnicianDeviceToken($request->validated(), $request->user()), 200);
    }

    /**
     * تسجيل خروج الفني.
     * @param ApiAuthLogoutRequest $request
     * @return JsonResponse
     */
    public function logout(ApiAuthLogoutRequest $request): JsonResponse
    {
        return response()->json($this->service->logout($request->validated(), $request->user()), 200);
    }

    /**
     * طلب رمز استعادة كلمة المرور للفني.
     */
    public function forgotPassword(ApiForgotPasswordRequest $request): JsonResponse
    {
        return response()->json($this->service->technicianForgotPassword($request->validated(), null), 200);
    }

    /**
     * إعادة تعيين كلمة المرور للفني.
     */
    public function resetPassword(ApiResetPasswordRequest $request): JsonResponse
    {
        return response()->json($this->service->technicianResetPassword($request->validated(), null), 200);
    }
}
