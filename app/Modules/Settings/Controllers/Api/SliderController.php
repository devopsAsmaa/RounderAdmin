<?php

namespace App\Modules\Settings\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Services\ApiSliderService;
use Illuminate\Http\JsonResponse;

/** متحكم استرجاع السلايدرز الإعلانية العامة للتطبيق. */
class SliderController extends Controller
{
    public function __construct(private readonly ApiSliderService $service)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json($this->service->list(), 200);
    }
}
