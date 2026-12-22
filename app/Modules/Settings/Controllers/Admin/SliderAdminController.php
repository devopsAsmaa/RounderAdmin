<?php

namespace App\Modules\Settings\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Settings\Requests\AdminSliderStoreRequest;
use App\Modules\Settings\Requests\AdminSliderUpdateRequest;
use App\Modules\Settings\Services\AdminSliderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** متحكم إدارة السلايدرز الإعلانية من لوحة الأدمن. */
class SliderAdminController extends Controller
{
    public function __construct(private readonly AdminSliderService $service)
    {
    }

    public function index(Request $request): View
    {
        $q = $request->input('q');
        $sliders = $this->service->list($q);

        return view('admin.sliders.index', compact('sliders', 'q'));
    }

    public function create(): View
    {
        return view('admin.sliders.create');
    }

    public function store(AdminSliderStoreRequest $request): RedirectResponse
    {
        $this->service->create($request->validated());

        return redirect()->route('admin.sliders.index')->with('status', __('Slider added successfully.'));
    }

    public function edit(int $id): View
    {
        $slider = $this->service->find($id);
        $transAr = $slider->translations->firstWhere('locale', 'ar');
        $transEn = $slider->translations->firstWhere('locale', 'en');

        return view('admin.sliders.edit', compact('slider', 'transAr', 'transEn'));
    }

    public function update(AdminSliderUpdateRequest $request, int $id): RedirectResponse
    {
        $this->service->update($id, $request->validated());

        return redirect()->route('admin.sliders.index')->with('status', __('Slider updated successfully.'));
    }

    public function destroy(int $id): RedirectResponse
    {
        $this->service->delete($id);

        return redirect()->route('admin.sliders.index')->with('status', __('Slider deleted successfully.'));
    }

    public function toggle(int $id): RedirectResponse
    {
        $state = $this->service->toggle($id);
        $msg = $state ? __('Slider enabled successfully.') : __('Slider disabled successfully.');

        return redirect()->route('admin.sliders.index')->with('status', $msg);
    }
}
