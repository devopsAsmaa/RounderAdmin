<?php

namespace App\Modules\Emergencies\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Emergencies\Requests\AdminEmergencyTypeRequest;
use App\Modules\Emergencies\Requests\DeleteRecordRequest;
use App\Modules\Emergencies\Services\AdminEmergencyTypeService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** متحكم HTTP لإدارة أنواع الطوارئ في لوحة الإدارة. */
class EmergencyTypeAdminController extends Controller
{
    public function __construct(private readonly AdminEmergencyTypeService $service)
    {
    }

    /**
     * عرض قائمة أنواع الطوارئ.
     */
    public function index(AdminEmergencyTypeRequest $request): View
    {
        return view('admin.emergencies.types.index', $this->service->index($request->validated(), $request->user()));
    }

    /**
     * عرض صفحة إضافة نوع طوارئ جديد.
     */
    public function create(AdminEmergencyTypeRequest $request): View
    {
        return view('admin.emergencies.types.create', $this->service->form());
    }

    /**
     * حفظ نوع طوارئ جديد.
     */
    public function store(AdminEmergencyTypeRequest $request): RedirectResponse
    {
        return redirect()->route('admin.emergency-types.index')
            ->with('status', $this->service->store($request->validated(), $request->user()));
    }

    /**
     * عرض صفحة تعديل نوع طوارئ محدد.
     */
    public function edit(AdminEmergencyTypeRequest $request, int $typeId): View
    {
        return view('admin.emergencies.types.edit', $this->service->edit($typeId));
    }

    /**
     * تحديث بيانات نوع طوارئ محدد.
     */
    public function update(AdminEmergencyTypeRequest $request, int $typeId): RedirectResponse
    {
        return redirect()->route('admin.emergency-types.index')
            ->with('status', $this->service->update($request->validated(), $request->user(), $typeId));
    }

    /**
     * حذف نوع طوارئ إذا لم يكن مرتبطاً بأي طلبات.
     */
    public function destroy(DeleteRecordRequest $request, int $typeId): RedirectResponse
    {
        return back()->with('status', $this->service->destroy($typeId, $request->user()));
    }
}
