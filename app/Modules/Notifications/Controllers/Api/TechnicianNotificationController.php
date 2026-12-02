<?php

namespace App\Modules\Notifications\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Notifications\Requests\ApiTechnicianNotificationIndexRequest;
use App\Modules\Notifications\Requests\ApiTechnicianNotificationReadRequest;
use App\Modules\Notifications\Services\TechnicianNotificationService;
use Illuminate\Http\JsonResponse;

/** متحكم إشعارات الفني في الـ API؛ يفوض جميع العمليات إلى الخدمة. */
class TechnicianNotificationController extends Controller
{
    public function __construct(private readonly TechnicianNotificationService $service)
    {
    }

    public function index(ApiTechnicianNotificationIndexRequest $request): JsonResponse
    {
        return response()->json($this->service->index($request->validated(), $request->user()), 200);
    }

    public function unreadCount(ApiTechnicianNotificationReadRequest $request): JsonResponse
    {
        return response()->json($this->service->unreadCount($request->user()), 200);
    }

    public function markRead(ApiTechnicianNotificationReadRequest $request, int $notificationId): JsonResponse
    {
        return response()->json($this->service->markRead($request->user(), $notificationId), 200);
    }

    public function markAllRead(ApiTechnicianNotificationReadRequest $request): JsonResponse
    {
        return response()->json($this->service->markAllRead($request->user()), 200);
    }
}
