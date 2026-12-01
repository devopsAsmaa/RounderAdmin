<?php

namespace App\Modules\Providers\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Providers\Requests\AdminTechnicianIndexRequest;
use App\Modules\Providers\Requests\AdminTechnicianRequest;
use App\Modules\Providers\Requests\DeleteRecordRequest;
use App\Modules\Providers\Services\AdminTechnicianService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/** متحكم HTTP لإدارة الفنيين في لوحة الإدارة. */
class TechnicianController extends Controller
{
    public function __construct(private readonly AdminTechnicianService $service)
    {
    }

    public function index(AdminTechnicianIndexRequest $request): View
    {
        return view('admin.technicians.index', $this->service->index($request->validated(), $request->user()));
    }

    public function create(AdminTechnicianIndexRequest $request): View
    {
        $oldProviderId = old('provider_profile_id');
        $selectedProviderId = $oldProviderId !== null && $oldProviderId !== ''
            ? (int) $oldProviderId
            : ($request->validated('provider_profile_id') ? (int) $request->validated('provider_profile_id') : null);

        return view('admin.technicians.form', $this->service->form(null, $selectedProviderId));
    }

    public function store(AdminTechnicianRequest $request): RedirectResponse
    {
        $this->service->store($request->validated(), $request->user());

        return redirect()->route('admin.technicians.index')
            ->with('status', __('Technician added successfully.'));
    }

    public function edit(AdminTechnicianIndexRequest $request, int $technicianId): View
    {
        $oldProviderId = old('provider_profile_id');
        $selectedProviderId = $oldProviderId !== null && $oldProviderId !== ''
            ? (int) $oldProviderId
            : null;

        return view('admin.technicians.form', $this->service->form($technicianId, $selectedProviderId));
    }

    public function update(AdminTechnicianRequest $request, int $technicianId): RedirectResponse
    {
        $this->service->update($technicianId, $request->validated(), $request->user());

        return redirect()->route('admin.technicians.index')
            ->with('status', __('Technician updated successfully.'));
    }

    public function destroy(DeleteRecordRequest $request, int $technicianId): RedirectResponse
    {
        $this->service->destroy($technicianId, $request->user());

        return redirect()->route('admin.technicians.index')
            ->with('status', __('Technician deleted successfully.'));
    }

    public function providerServices(int $providerId): JsonResponse
    {
        return response()->json($this->service->providerServicesPayload($providerId));
    }
}
