<?php

namespace App\Modules\Properties\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Properties\Services\AdminHomeService;
use App\Modules\Identity\Models\User;
use App\Modules\Properties\Requests\AdminHomeIndexRequest;
use App\Modules\Properties\Requests\AdminHomeStoreRequest;

/** متحكم HTTP لمجال Properties؛ يفوض جميع العمليات إلى الخدمة. */
class HomeController extends Controller
{
    /**
     * حقن خدمة المجال؛ لا توجد استعلامات أو قواعد عمل داخل المتحكم.
     * @param AdminHomeService $service
     * @return void
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function __construct(private readonly AdminHomeService $service)
    {
    }

    /**
     * تمرير الطلب المتحقق منه وإرجاع استجابة HTTP فقط.
     * @param AdminHomeIndexRequest $request
     * @return \Illuminate\Contracts\View\View
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function index(AdminHomeIndexRequest $request): \Illuminate\Contracts\View\View
    {
        return view('admin.realestate.index', $this->service->index($request->validated(), $request->user()));
    }

    /**
     *جلب قائمة السكان المرتبطين بمبنى معيّن
     */
    public function residents(AdminHomeIndexRequest $request, int $homeId): \Illuminate\Http\JsonResponse
    {
        return response()->json($this->service->residents($homeId));
    }

    /**
     * تمرير الطلب المتحقق منه وإرجاع استجابة HTTP فقط.
     * @param AdminHomeStoreRequest $request
     * @return \Illuminate\Http\RedirectResponse
     * @throws \Throwable عند فشل التحقق من قواعد العمل أو حفظ البيانات.
     */
    public function store(AdminHomeStoreRequest $request): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route('admin.realestate.index')->with('status', $this->service->store($request->validated(), $request->user()));
    }
    /** @param AdminHomeIndexRequest $request @return \Illuminate\Contracts\View\View */
    public function create(AdminHomeIndexRequest $request): \Illuminate\Contracts\View\View { return view('admin.realestate.form',$this->service->form()); }
    /** @param AdminHomeIndexRequest $request @param int $homeId @return \Illuminate\Contracts\View\View */
    public function edit(AdminHomeIndexRequest $request, int $homeId): \Illuminate\Contracts\View\View { return view('admin.realestate.form',$this->service->form($homeId)); }
    /** @param \App\Modules\Properties\Requests\AdminHomeUpdateRequest $request @param int $homeId @return \Illuminate\Http\RedirectResponse @throws \Throwable */
    public function update(\App\Modules\Properties\Requests\AdminHomeUpdateRequest $request, int $homeId): \Illuminate\Http\RedirectResponse
    {
        $this->service->update($homeId,$request->validated(),$request->user());
        return redirect()->route('admin.realestate.index')->with('status',__('Saved successfully.'));
    }
    /** @param AdminHomeIndexRequest $request @param int $homeId @return \Illuminate\Http\RedirectResponse @throws \Throwable */
    public function destroy(AdminHomeIndexRequest $request, int $homeId): \Illuminate\Http\RedirectResponse
    {
        $this->service->delete($homeId,$request->user()->id);
        return redirect()->route('admin.realestate.index')->with('status',__('Deleted successfully.'));
    }
}
