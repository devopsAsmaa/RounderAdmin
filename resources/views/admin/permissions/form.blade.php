@extends('layouts.admin')
@section('title', ($set->exists ? __('Edit permission set') : __('Add permission set')) . ' · Rounder')
@section('body')
<main class="container py-4">
    {{-- Header & Breadcrumb --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="small text-secondary mb-1">
                <a href="{{ route('admin.permissions.index') }}" class="text-decoration-none text-secondary">
                    <i class="fa-solid fa-arrow-right me-1"></i>
                    {{ __('Permissions') }}
                </a>
                <span class="mx-1 text-muted">/</span>
                <span class="text-dark">{{ $set->exists ? ($set->name_ar ?? $set->name_en) : __('Add permission set') }}</span>
            </div>
            <h1 class="h3 fw-bold mb-0 d-flex align-items-center gap-2">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 36px; height: 36px; background: #fff3eb; color: var(--orange, #fb822f);">
                    <i class="fa-solid fa-shield-halved" style="font-size: 1rem;"></i>
                </span>
                <span>{{ $set->exists ? __('Edit permission set') : __('Add permission set') }}</span>
                @if($set->exists)
                    <span class="badge bg-light text-secondary border font-monospace fs-6">#{{ $set->id }}</span>
                @endif
            </h1>
        </div>
        <div>
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" style="border-radius: 10px;">
                <i class="fa-solid fa-arrow-right"></i>
                <span>{{ __('Back') }}</span>
            </a>
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Form Panel --}}
    <form class="panel p-3 p-md-4 shadow-sm" method="post" action="{{ $set->exists ? route('admin.permissions.update', $set->id) : route('admin.permissions.store') }}" style="border-top: 3px solid var(--orange, #fb822f) !important; border-radius: 14px;">
        @csrf
        @if($set->exists) @method('PUT') @endif

        {{-- Names Row --}}
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <label class="form-label fw-semibold small text-secondary" for="name-ar">
                    <i class="fa-solid fa-language me-1 text-rounder-orange"></i>
                    {{ __('Name') }} · العربية <span class="text-danger">*</span>
                </label>
                <input id="name-ar" name="name_ar" class="form-control" maxlength="120" minlength="2" required value="{{ old('name_ar', $set->name_ar) }}" placeholder="مثال: مدير العمليات" style="border-radius: 10px;">
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold small text-secondary" for="name-en">
                    <i class="fa-solid fa-language me-1 text-rounder-orange"></i>
                    {{ __('Name') }} · English <span class="text-danger">*</span>
                </label>
                <input id="name-en" name="name_en" class="form-control" maxlength="120" minlength="2" required value="{{ old('name_en', $set->name_en) }}" placeholder="e.g. Operations Manager" style="border-radius: 10px; text-align: left;" dir="ltr">
            </div>
        </div>

        {{-- Permissions Matrix (6 Main Modules as Clean Single-Row Tabs) --}}
        <style>
            .perm-tabs { display: flex; flex-wrap: nowrap; overflow-x: auto; gap: .35rem; border-bottom: 1.5px solid #e2ece9; padding-bottom: 0; scrollbar-width: none; }
            .perm-tabs::-webkit-scrollbar { display: none; }
            .perm-tabs .nav-link {
                border: none !important; background: transparent !important; color: #567076;
                border-bottom: 2.5px solid transparent !important; border-radius: 10px 10px 0 0 !important;
                padding: .62rem .9rem; font-size: .86rem; font-weight: 600; white-space: nowrap;
                display: inline-flex; align-items: center; gap: .45rem; box-shadow: none !important;
            }
            .perm-tabs .nav-link:hover { color: var(--petrol); background: #f4f9f7 !important; }
            .perm-tabs .nav-link.active {
                color: var(--petrol) !important; background: #f4f9f7 !important;
                border-bottom-color: var(--orange, #fb822f) !important; font-weight: 700;
            }
            .perm-tabs .nav-link.active i { color: var(--orange, #fb822f); }
            .perm-tab-count { font-size: .7rem; padding: .15rem .45rem; border-radius: 50rem; background: #fff0e6; color: #c2550a; font-weight: 700; }
            .perm-table > tbody td { padding: .65rem .9rem; }
            .perm-table > thead th { padding: .7rem .9rem; }
        </style>
        @php
            $selectedPermissions = old('permissions', session()->hasOldInput() ? [] : ($set->permissions ?? []));
            $shortTabLabels = [
                'admin_panel' => __('Control panel'),
                'resident' => __('Resident'),
                'provider' => __('Service provider'),
                'technician' => __('Technician'),
                'catalog' => __('Services and pricing'),
                'finance' => __('Wallets and finance'),
            ];
        @endphp

        <div class="mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h5 class="fw-bold mb-0 d-flex align-items-center gap-2">
                    <i class="fa-solid fa-key text-rounder-orange"></i>
                    <span>{{ __('Permissions') }}</span>
                </h5>
                <div class="form-check m-0">
                    <input type="checkbox" class="form-check-input" id="select-all-global" style="cursor: pointer;">
                    <label class="form-check-label small fw-semibold text-secondary" for="select-all-global" style="cursor: pointer;">{{ __('Select all') }}</label>
                </div>
            </div>

            {{-- Clean Single-Row Underline Tabs --}}
            <ul class="nav perm-tabs mb-3" id="permissionsModulesTabs" role="tablist">
                @foreach($groupedSections as $module)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link {{ $loop->first ? 'active' : '' }}"
                                id="tab-btn-{{ $module['key'] }}"
                                data-bs-toggle="tab"
                                data-bs-target="#tab-pane-{{ $module['key'] }}"
                                type="button"
                                role="tab"
                                aria-controls="tab-pane-{{ $module['key'] }}"
                                aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                title="{{ $module['label'] }}">
                            <i class="{{ $module['icon'] }}"></i>
                            <span>{{ $shortTabLabels[$module['key']] ?? $module['label'] }}</span>
                            <span class="perm-tab-count d-none" data-module-badge="{{ $module['key'] }}">0</span>
                        </button>
                    </li>
                @endforeach
            </ul>

            {{-- Tab Panes --}}
            <div class="tab-content" id="permissionsModulesContent">
                @foreach($groupedSections as $module)
                    <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }} module-group"
                         id="tab-pane-{{ $module['key'] }}"
                         data-module-key="{{ $module['key'] }}"
                         role="tabpanel"
                         aria-labelledby="tab-btn-{{ $module['key'] }}">
                        <div class="border rounded-3 overflow-hidden" style="border-color: #dce7e3 !important;">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 bg-light-subtle border-bottom">
                                <span class="fw-bold small text-dark">{{ $module['label'] }}</span>
                                <div class="form-check m-0">
                                    <input type="checkbox" class="form-check-input module-toggle" id="module-toggle-{{ $module['key'] }}" style="cursor: pointer;">
                                    <label class="form-check-label small fw-semibold text-secondary" for="module-toggle-{{ $module['key'] }}" style="cursor: pointer;">
                                        {{ __('Select all module') }}
                                    </label>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0 perm-table" style="min-width: 620px;">
                                    <thead class="bg-light">
                                        <tr class="text-secondary small fw-bold">
                                            <th>{{ __('Section') }}</th>
                                            <th class="text-center" style="width: 100px;">{{ __('Select all') }}</th>
                                            @foreach($actions as $action)
                                                <th class="text-center" style="width: 100px;">{{ __(ucfirst($action->value)) }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($module['sections'] as $section)
                                            <tr>
                                                <td class="fw-semibold text-dark">{{ $section->label() }}</td>
                                                <td class="text-center">
                                                    <input type="checkbox" class="form-check-input row-toggle" style="cursor: pointer; width: 1.1em; height: 1.1em;" aria-label="{{ __('Select all').' '.$section->label() }}">
                                                </td>
                                                @foreach($actions as $action)
                                                    @php($key = $section->value.'.'.$action->value)
                                                    <td class="text-center">
                                                        <input type="checkbox" class="form-check-input permission-checkbox" name="permissions[]" value="{{ $key }}"
                                                            style="cursor: pointer; width: 1.1em; height: 1.1em;"
                                                            aria-label="{{ $section->label().' · '.__(ucfirst($action->value)) }}"
                                                            @checked(in_array($key, $selectedPermissions, true))>
                                                    </td>
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Submit Footer --}}
        <div class="d-flex justify-content-end gap-2 pt-3 mt-3 border-top">
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-light px-4" style="border-radius: 10px;">
                {{ __('Cancel') }}
            </a>
            <button class="btn btn-brand px-4" style="border-radius: 10px;">
                <i class="fa-solid fa-check me-1"></i>
                {{ __('Save') }}
            </button>
        </div>
    </form>
</main>
@push('scripts')
<script>
(() => {
    const allBoxes = [...document.querySelectorAll('.permission-checkbox')];
    const globalToggle = document.getElementById('select-all-global');
    const syncCallbacks = [];

    function syncGlobal() {
        if (!globalToggle) return;
        const checked = allBoxes.filter(b => b.checked).length;
        globalToggle.checked = allBoxes.length > 0 && checked === allBoxes.length;
        globalToggle.indeterminate = checked > 0 && checked < allBoxes.length;
    }

    document.querySelectorAll('.row-toggle').forEach(toggle => {
        const boxes = [...toggle.closest('tr').querySelectorAll('.permission-checkbox')];
        const sync = () => {
            toggle.checked = boxes.length > 0 && boxes.every(b => b.checked);
            toggle.indeterminate = boxes.some(b => b.checked) && !toggle.checked;
        };
        toggle.addEventListener('change', () => {
            boxes.forEach(b => b.checked = toggle.checked);
            syncAll();
        });
        syncCallbacks.push(sync);
    });

    document.querySelectorAll('.module-group').forEach(group => {
        const moduleKey = group.dataset.moduleKey;
        const toggle = group.querySelector('.module-toggle');
        const badge = document.querySelector(`[data-module-badge="${moduleKey}"]`);
        const boxes = [...group.querySelectorAll('.permission-checkbox')];
        const sync = () => {
            const checked = boxes.filter(b => b.checked).length;
            if (badge) {
                badge.textContent = String(checked);
                badge.classList.toggle('d-none', checked === 0);
            }
            if (toggle) {
                toggle.checked = boxes.length > 0 && checked === boxes.length;
                toggle.indeterminate = checked > 0 && checked < boxes.length;
            }
        };
        if (toggle) {
            toggle.addEventListener('change', () => {
                boxes.forEach(b => b.checked = toggle.checked);
                syncAll();
            });
        }
        syncCallbacks.push(sync);
    });

    function syncAll() {
        syncCallbacks.forEach(fn => fn());
        syncGlobal();
    }

    if (globalToggle) {
        globalToggle.addEventListener('change', () => {
            allBoxes.forEach(b => b.checked = globalToggle.checked);
            syncAll();
        });
    }

    allBoxes.forEach(b => b.addEventListener('change', syncAll));
    syncAll();
})();
</script>
@endpush
@endsection
