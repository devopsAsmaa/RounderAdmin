<?php

namespace App\Modules\Bookings\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Services\AdminServiceOrderAdminService;
use App\Modules\Identity\Models\User;
use App\Modules\Bookings\Requests\AdminServiceOrderAdminIndexRequest;
use App\Modules\Bookings\Requests\AdminServiceOrderAdminShowRequest;
use App\Modules\Bookings\Requests\AdminServiceOrderAdminUpdateRequest;
use App\Modules\Bookings\Requests\AdminServiceOrderAdminBulkUpdateRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** متحكم HTTP لمجال Bookings؛ يفوض جميع العمليات إلى الخدمة. */
class ServiceOrderAdminController extends Controller
{
    /**
     * حقن خدمة المجال؛ لا توجد استعلامات أو قواعد عمل داخل المتحكم.
     * @param AdminServiceOrderAdminService $service
     * @return void
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function __construct(private readonly AdminServiceOrderAdminService $service)
    {
    }

    /**
     * تمرير الطلب المتحقق منه وإرجاع استجابة HTTP فقط.
     * @param AdminServiceOrderAdminIndexRequest $request
     * @return \Illuminate\Contracts\View\View
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function index(AdminServiceOrderAdminIndexRequest $request): \Illuminate\Contracts\View\View
    {
        return view('admin.service-orders.index', $this->service->index($request->validated(), $request->user()));
    }

    /**
     * تصدير طلبات الخدمات إلى ملف Excel (.xlsx) بناءً على الفلاتر المحددة.
     * @param Request $request
     * @return BinaryFileResponse
     */
    public function export(Request $request): BinaryFileResponse
    {
        return $this->service->export($request->query(), $request->user());
    }

    /**
     * عرض تفاصيل حجز الخدمة المحدد.
     * @param AdminServiceOrderAdminShowRequest $request
     * @param int $bookingId
     * @return \Illuminate\Contracts\View\View
     * @throws \Throwable عند عدم العثور على الحجز أو فشل قراءة البيانات.
     */
    public function show(AdminServiceOrderAdminShowRequest $request, int $bookingId): \Illuminate\Contracts\View\View
    {
        return view('admin.service-orders.show', $this->service->show($bookingId, $request->user()));
    }

    /**
     * تمرير الطلب المتحقق منه وإرجاع استجابة HTTP فقط.
     * @param AdminServiceOrderAdminUpdateRequest $request
     * @param int $bookingId
     * @return \Illuminate\Http\RedirectResponse
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function update(AdminServiceOrderAdminUpdateRequest $request, int $bookingId): \Illuminate\Http\RedirectResponse
    {
        return back()->with('status', $this->service->update($request->validated(), $request->user(), $bookingId));
    }

    /**
     * تحديث مجموعة من طلبات الخدمة دفعة واحدة.
     * @param AdminServiceOrderAdminBulkUpdateRequest $request
     * @return \Illuminate\Http\RedirectResponse
     * @throws \Throwable
     */
    public function bulkUpdate(AdminServiceOrderAdminBulkUpdateRequest $request): \Illuminate\Http\RedirectResponse
    {
        return back()->with('status', $this->service->bulkUpdate($request->validated(), $request->user()));
    }
}
