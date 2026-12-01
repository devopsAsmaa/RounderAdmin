<?php

namespace App\Modules\Emergencies\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Emergencies\Requests\AdminEmergencyAssignmentRuleRequest;
use App\Modules\Emergencies\Requests\DeleteRecordRequest;
use App\Modules\Emergencies\Services\AdminEmergencyAssignmentRuleService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** متحكم HTTP لإدارة قواعد التعيين التلقائي لفنيي الطوارئ. */
class EmergencyAssignmentRuleAdminController extends Controller
{
    public function __construct(private readonly AdminEmergencyAssignmentRuleService $service)
    {
    }

    public function index(AdminEmergencyAssignmentRuleRequest $request): View
    {
        return view('admin.emergencies.assignment-rules.index', $this->service->index($request->validated(), $request->user()));
    }

    public function create(AdminEmergencyAssignmentRuleRequest $request): View
    {
        return view('admin.emergencies.assignment-rules.create', $this->service->form());
    }

    public function store(AdminEmergencyAssignmentRuleRequest $request): RedirectResponse
    {
        $this->service->store($request->validated(), $request->user());

        return redirect()->route('admin.emergency-assignment-rules.index')
            ->with('status', __('Emergency assignment rule created successfully.'));
    }

    public function edit(AdminEmergencyAssignmentRuleRequest $request, int $ruleId): View
    {
        return view('admin.emergencies.assignment-rules.edit', $this->service->form($ruleId));
    }

    public function update(AdminEmergencyAssignmentRuleRequest $request, int $ruleId): RedirectResponse
    {
        $this->service->update($request->validated(), $request->user(), $ruleId);

        return redirect()->route('admin.emergency-assignment-rules.index')
            ->with('status', __('Emergency assignment rule updated successfully.'));
    }

    public function toggle(Request $request, int $ruleId): RedirectResponse
    {
        $rule = $this->service->toggle($ruleId, $request->user());
        $message = $rule->is_active
            ? __('Emergency assignment rule activated.')
            : __('Emergency assignment rule deactivated.');

        return back()->with('status', $message);
    }

    public function destroy(DeleteRecordRequest $request, int $ruleId): RedirectResponse
    {
        $this->service->destroy($ruleId, $request->user());

        return back()->with('status', __('Emergency assignment rule deleted successfully.'));
    }

    public function getProviderTechnicians(int $providerId): JsonResponse
    {
        return response()->json($this->service->getProviderTechnicians($providerId));
    }

    public function getRegionCities(int $regionId): JsonResponse
    {
        return response()->json($this->service->getRegionCities($regionId));
    }
}
