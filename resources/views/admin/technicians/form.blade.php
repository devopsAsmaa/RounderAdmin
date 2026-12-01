@extends('layouts.admin')
@section('title', ($technician ? __('Edit technician') : __('Add technician')) . ' · Rounder')
@section('body')
@php
    $locale = app()->getLocale();
    $selectedProviderId = (string) old('provider_profile_id', $activeProviderId ?? '');
    $selectedServices = array_map('intval', (array) old('service_ids', $technician?->technicianServices->modelKeys() ?? []));
    $selectedSubServices = array_map('intval', (array) old('sub_service_ids', $technician?->technicianSubServices->modelKeys() ?? []));
@endphp
<main class="container py-4">
    {{-- Top Header & Breadcrumb --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                @adminCan('admin.technicians.index')
                <a class="btn btn-sm btn-outline-secondary rounded-pill px-3" href="{{ route('admin.technicians.index') }}">
                    <i class="fa-solid fa-arrow-right me-1"></i> {{ __('Technicians') }}
                </a>
                <span class="text-muted">/</span>
                @endadminCan
                <span class="text-secondary small fw-semibold">{{ $technician ? __('Edit technician') : __('Add technician') }}</span>
            </div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-user-gear text-rounder-orange"></i>
                <span>{{ $technician ? __('Edit technician') . ': ' . $technician->name : __('Add technician') }}</span>
                @if($technician)
                    <span class="badge bg-light text-dark border px-2 py-1 fs-6 font-monospace">#{{ $technician->id }}</span>
                @endif
            </h1>
            <p class="text-secondary mb-0 small">
                {{ __('Choose the service provider and select all or some of the services this technician handles.') }}
            </p>
        </div>
    </div>

    @include('admin.partials.feedback')

    <form method="post"
          action="{{ $technician ? route('admin.technicians.update', $technician->id) : route('admin.technicians.store') }}"
          class="panel p-3 p-lg-4 shadow-sm"
          style="border-top: 3px solid var(--orange, #fb822f); border-radius: 14px;">
        @csrf
        @if($technician)
            @method('PUT')
        @endif

        {{-- 1. Provider & Technician Details --}}
        <div class="mb-4">
            <h5 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
                <i class="fa-solid fa-id-card text-rounder-orange"></i>
                <span>{{ __('Technician details') }}</span>
            </h5>
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="provider_profile_id">
                        <i class="fa-solid fa-building text-rounder-orange me-1"></i> {{ __('Provider') }} <span class="text-danger">*</span>
                    </label>
                    @if($providerLocked)
                        <input type="hidden" name="provider_profile_id" value="{{ $selectedProviderId }}">
                    @endif
                    <select id="provider_profile_id"
                            name="{{ $providerLocked ? '_provider_profile_id_display' : 'provider_profile_id' }}"
                            class="form-select @error('provider_profile_id') is-invalid @enderror"
                            @disabled($providerLocked)
                            required>
                        <option value="">-- {{ __('Select provider') }} --</option>
                        @foreach($providers as $provider)
                            <option value="{{ $provider->id }}" @selected($selectedProviderId === (string) $provider->id)>
                                {{ $provider->company_name }}{{ !$provider->is_approved ? ' (' . __('Pending approval') . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @if($providerLocked)
                        <small class="text-muted d-block mt-1">
                            <i class="fa-solid fa-lock me-1"></i>{{ __('The provider cannot be changed while the technician is linked to orders, emergencies, or assignment rules.') }}
                        </small>
                    @endif
                    @error('provider_profile_id')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="name">
                        <i class="fa-solid fa-user text-rounder-orange me-1"></i> {{ __('Name') }} <span class="text-danger">*</span>
                    </label>
                    <input class="form-control @error('name') is-invalid @enderror" id="name" name="name"
                           value="{{ old('name', $technician?->name) }}" maxlength="120" required>
                    @error('name')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="phone">
                        <i class="fa-solid fa-phone text-rounder-orange me-1"></i> {{ __('Phone') }} <span class="text-danger">*</span>
                    </label>
                    <input class="form-control font-monospace @error('phone') is-invalid @enderror" id="phone" name="phone"
                           type="tel" value="{{ old('phone', $technician?->phone) }}" placeholder="05XXXXXXXX" dir="ltr" required>
                    @error('phone')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="locale">
                        <i class="fa-solid fa-globe text-rounder-orange me-1"></i> {{ __('Language') }}
                    </label>
                    <select id="locale" name="locale" class="form-select @error('locale') is-invalid @enderror">
                        <option value="ar" @selected(old('locale', $technician?->locale ?? 'ar') === 'ar')>🇸🇦 العربية (Arabic)</option>
                        <option value="en" @selected(old('locale', $technician?->locale ?? 'ar') === 'en')>🇬🇧 English</option>
                    </select>
                    @error('locale')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="password">
                        <i class="fa-solid fa-lock text-rounder-orange me-1"></i>
                        {{ $technician ? __('New password (leave blank to keep current)') : __('Password') }}
                        @if(!$technician)<span class="text-danger">*</span>@endif
                    </label>
                    <input class="form-control @error('password') is-invalid @enderror" id="password" name="password"
                           type="password" minlength="8" maxlength="72" autocomplete="new-password" {{ $technician ? '' : 'required' }}>
                    @error('password')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>

                <div class="col-12 col-md-6">
                    <label class="form-label" for="password_confirmation">
                        <i class="fa-solid fa-lock text-rounder-orange me-1"></i>
                        {{ __('Confirm password') }}
                        @if(!$technician)<span class="text-danger">*</span>@endif
                    </label>
                    <input class="form-control" id="password_confirmation" name="password_confirmation"
                           type="password" minlength="8" maxlength="72" autocomplete="new-password" {{ $technician ? '' : 'required' }}>
                </div>
            </div>
        </div>

        <hr class="my-4 text-muted opacity-25">

        {{-- 2. Provider Services & Sub-services --}}
        <div class="mb-4" id="services-field-wrapper">
            <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <span class="d-inline-flex align-items-center justify-content-center" style="width:36px;height:36px;border-radius:10px;background:#fff3eb;color:var(--orange);font-size:1.05rem;">
                        <i class="fa-solid fa-screwdriver-wrench"></i>
                    </span>
                    <div>
                        <h5 class="fw-bold mb-0 text-dark">{{ __('Provider services') }} <span class="text-danger">*</span></h5>
                        <div class="text-muted small">{{ __('Choose the primary services and, optionally, the sub-services this technician handles.') }}</div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2.5" id="btn-select-all-services" @disabled($services->isEmpty())>
                        <i class="fa-solid fa-check-double me-1 text-rounder-orange"></i>{{ __('Select all') }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2.5" id="btn-deselect-all-services" @disabled($services->isEmpty())>
                        <i class="fa-solid fa-xmark me-1 text-danger"></i>{{ __('Deselect all') }}
                    </button>
                    <span class="pill px-3 py-1 fw-bold" style="background: rgba(251, 130, 47, 0.12); color: var(--orange); border-color: rgba(251, 130, 47, 0.25); font-size: 0.82rem;">
                        <i class="fa-solid fa-circle-check me-1"></i>
                        <span id="services-counter">0</span> {{ __('Selected') }}
                    </span>
                </div>
            </div>

            <div id="services-loading" class="text-center py-4 d-none">
                <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                <span class="ms-2 small text-muted">{{ __('Loading...') }}</span>
            </div>

            <div id="provider-services-container">
                @if(!$selectedProviderId)
                    <div class="alert alert-info mb-0 d-flex align-items-center gap-2">
                        <i class="fa-solid fa-circle-info"></i>
                        <span>{{ __('Please select a service provider first to load their services.') }}</span>
                    </div>
                @elseif($services->isEmpty())
                    <div class="alert alert-warning mb-0 d-flex align-items-center gap-2">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        <span>{{ __('This provider has no active services assigned yet.') }}</span>
                    </div>
                @else
                    <div class="row g-3">
                        @foreach($services as $service)
                            @php
                                $serviceName = $service->translations->firstWhere('locale', $locale)?->name
                                    ?? $service->translations->firstWhere('locale', 'ar')?->name
                                    ?? $service->code;
                                $isChecked = in_array((int) $service->id, $selectedServices, true);
                            @endphp
                            <div class="col-md-6">
                                <section class="border rounded-3 p-3 h-100 technician-service-card {{ $isChecked ? 'border-warning bg-light-subtle' : '' }}">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                        <label class="form-check fw-bold mb-0 d-flex align-items-center gap-2" style="cursor: pointer;">
                                            <input class="form-check-input technician-service mt-0" type="checkbox" name="service_ids[]" value="{{ $service->id }}"
                                                @checked($isChecked)>
                                            <span class="form-check-label text-dark">{{ $serviceName }}</span>
                                        </label>
                                        @if($service->subServices->isNotEmpty())
                                            <div class="d-flex align-items-center gap-1 technician-sub-actions" @if(!$isChecked) hidden @endif>
                                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 small sub-select-all" data-service-id="{{ $service->id }}">
                                                    {{ __('Select all') }}
                                                </button>
                                                <span class="text-muted small">/</span>
                                                <button type="button" class="btn btn-sm btn-link text-decoration-none text-secondary p-0 small sub-deselect-all" data-service-id="{{ $service->id }}">
                                                    {{ __('Deselect all') }}
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                    @if($service->subServices->isNotEmpty())
                                        <div class="technician-sub-services border-top pt-2 mt-2" data-service-id="{{ $service->id }}" @if(!$isChecked) hidden @endif>
                                            @foreach($service->subServices as $subService)
                                                @php
                                                    $subName = $subService->translations->firstWhere('locale', $locale)?->name
                                                        ?? $subService->translations->firstWhere('locale', 'ar')?->name
                                                        ?? $subService->code;
                                                @endphp
                                                <label class="form-check ms-3 small mb-1" style="cursor: pointer;">
                                                    <input class="form-check-input technician-sub-service" type="checkbox" name="sub_service_ids[]" value="{{ $subService->id }}"
                                                        @checked(in_array((int) $subService->id, $selectedSubServices, true))
                                                        @disabled(!$isChecked)>
                                                    <span class="form-check-label">{{ $subName }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @endif
                                </section>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            @error('service_ids')
                <div class="text-danger small mt-2">{{ $message }}</div>
            @enderror
            @error('sub_service_ids')
                <div class="text-danger small mt-2">{{ $message }}</div>
            @enderror
        </div>

        <div class="d-flex justify-content-end gap-2 pt-3 border-top">
            <a class="btn btn-outline-secondary px-4" href="{{ route('admin.technicians.index') }}">{{ __('Cancel') }}</a>
            <button class="btn btn-brand px-4 py-2" type="submit">
                <i class="fa-solid fa-check me-1"></i>{{ __('Save') }}
            </button>
        </div>
    </form>
</main>

@push('scripts')
<script>
(() => {
    const providerSelect = document.getElementById('provider_profile_id');
    const container = document.getElementById('provider-services-container');
    const loadingEl = document.getElementById('services-loading');
    const counterEl = document.getElementById('services-counter');
    const selectAllBtn = document.getElementById('btn-select-all-services');
    const deselectAllBtn = document.getElementById('btn-deselect-all-services');

    const selectedServices = new Set(@json($selectedServices).map(Number));
    const selectedSubServices = new Set(@json($selectedSubServices).map(Number));

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

    const updateSummary = () => {
        const checkboxes = container.querySelectorAll('.technician-service');
        let checkedCount = 0;
        checkboxes.forEach((cb) => {
            const card = cb.closest('.technician-service-card');
            if (cb.checked) {
                checkedCount++;
                if (card) card.classList.add('border-warning', 'bg-light-subtle');
            } else {
                if (card) card.classList.remove('border-warning', 'bg-light-subtle');
            }
        });
        if (counterEl) counterEl.textContent = checkedCount;
        const hasServices = checkboxes.length > 0;
        if (selectAllBtn) selectAllBtn.disabled = !hasServices;
        if (deselectAllBtn) deselectAllBtn.disabled = !hasServices;
    };

    const bindServiceCards = () => {
        container.querySelectorAll('.technician-service').forEach((serviceInput) => {
            const card = serviceInput.closest('.technician-service-card');
            const group = card ? card.querySelector('.technician-sub-services') : null;
            const actions = card ? card.querySelector('.technician-sub-actions') : null;

            const syncSubServices = () => {
                if (group) {
                    group.hidden = !serviceInput.checked;
                    group.querySelectorAll('input').forEach((input) => {
                        input.disabled = !serviceInput.checked;
                    });
                }
                if (actions) {
                    actions.hidden = !serviceInput.checked;
                }
                updateSummary();
            };

            serviceInput.addEventListener('change', syncSubServices);
            syncSubServices();
        });

        container.querySelectorAll('.sub-select-all').forEach((btn) => {
            btn.addEventListener('click', () => {
                const group = container.querySelector(`.technician-sub-services[data-service-id="${btn.dataset.serviceId}"]`);
                if (!group) return;
                group.querySelectorAll('.technician-sub-service').forEach((cb) => { cb.checked = true; });
            });
        });

        container.querySelectorAll('.sub-deselect-all').forEach((btn) => {
            btn.addEventListener('click', () => {
                const group = container.querySelector(`.technician-sub-services[data-service-id="${btn.dataset.serviceId}"]`);
                if (!group) return;
                group.querySelectorAll('.technician-sub-service').forEach((cb) => { cb.checked = false; });
            });
        });

        updateSummary();
    };

    const renderServices = (services) => {
        if (!services.length) {
            container.innerHTML = `
                <div class="alert alert-warning mb-0 d-flex align-items-center gap-2">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span>{{ __('This provider has no active services assigned yet.') }}</span>
                </div>`;
            updateSummary();
            return;
        }

        const cardsHtml = services.map((service) => {
            const isChecked = selectedServices.has(Number(service.id));
            const subServices = Array.isArray(service.sub_services) ? service.sub_services : [];
            const hasSubs = subServices.length > 0;

            const subActionsHtml = hasSubs ? `
                <div class="d-flex align-items-center gap-1 technician-sub-actions" ${isChecked ? '' : 'hidden'}>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 small sub-select-all" data-service-id="${service.id}">
                        {{ __('Select all') }}
                    </button>
                    <span class="text-muted small">/</span>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none text-secondary p-0 small sub-deselect-all" data-service-id="${service.id}">
                        {{ __('Deselect all') }}
                    </button>
                </div>` : '';

            const subListHtml = hasSubs ? `
                <div class="technician-sub-services border-top pt-2 mt-2" data-service-id="${service.id}" ${isChecked ? '' : 'hidden'}>
                    ${subServices.map((sub) => {
                        const subChecked = selectedSubServices.has(Number(sub.id));
                        return `
                            <label class="form-check ms-3 small mb-1" style="cursor: pointer;">
                                <input class="form-check-input technician-sub-service" type="checkbox" name="sub_service_ids[]" value="${sub.id}"
                                    ${subChecked ? 'checked' : ''} ${isChecked ? '' : 'disabled'}>
                                <span class="form-check-label">${escapeHtml(sub.name)}</span>
                            </label>`;
                    }).join('')}
                </div>` : '';

            return `
                <div class="col-md-6">
                    <section class="border rounded-3 p-3 h-100 technician-service-card ${isChecked ? 'border-warning bg-light-subtle' : ''}">
                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                            <label class="form-check fw-bold mb-0 d-flex align-items-center gap-2" style="cursor: pointer;">
                                <input class="form-check-input technician-service mt-0" type="checkbox" name="service_ids[]" value="${service.id}" ${isChecked ? 'checked' : ''}>
                                <span class="form-check-label text-dark">${escapeHtml(service.name)}</span>
                            </label>
                            ${subActionsHtml}
                        </div>
                        ${subListHtml}
                    </section>
                </div>`;
        }).join('');

        container.innerHTML = `<div class="row g-3">${cardsHtml}</div>`;
        bindServiceCards();
    };

    if (selectAllBtn) {
        selectAllBtn.addEventListener('click', () => {
            container.querySelectorAll('.technician-service').forEach((serviceInput) => {
                serviceInput.checked = true;
                const card = serviceInput.closest('.technician-service-card');
                const group = card ? card.querySelector('.technician-sub-services') : null;
                const actions = card ? card.querySelector('.technician-sub-actions') : null;
                if (actions) actions.hidden = false;
                if (group) {
                    group.hidden = false;
                    group.querySelectorAll('.technician-sub-service').forEach((subInput) => {
                        subInput.disabled = false;
                        subInput.checked = true;
                    });
                }
            });
            updateSummary();
        });
    }

    if (deselectAllBtn) {
        deselectAllBtn.addEventListener('click', () => {
            container.querySelectorAll('.technician-service').forEach((serviceInput) => {
                serviceInput.checked = false;
                const card = serviceInput.closest('.technician-service-card');
                const group = card ? card.querySelector('.technician-sub-services') : null;
                const actions = card ? card.querySelector('.technician-sub-actions') : null;
                if (actions) actions.hidden = true;
                if (group) {
                    group.hidden = true;
                    group.querySelectorAll('.technician-sub-service').forEach((subInput) => {
                        subInput.checked = false;
                        subInput.disabled = true;
                    });
                }
            });
            updateSummary();
        });
    }

    if (providerSelect && !providerSelect.disabled) {
        providerSelect.addEventListener('change', () => {
            const providerId = providerSelect.value;
            selectedServices.clear();
            selectedSubServices.clear();

            if (!providerId) {
                container.innerHTML = `
                    <div class="alert alert-info mb-0 d-flex align-items-center gap-2">
                        <i class="fa-solid fa-circle-info"></i>
                        <span>{{ __('Please select a service provider first to load their services.') }}</span>
                    </div>`;
                updateSummary();
                return;
            }

            loadingEl.classList.remove('d-none');
            container.classList.add('d-none');

            fetch(`{{ url('admin/technicians/ajax/provider-services') }}/${providerId}`)
                .then((res) => {
                    if (!res.ok) throw new Error('Failed to load provider services');
                    return res.json();
                })
                .then((services) => {
                    loadingEl.classList.add('d-none');
                    container.classList.remove('d-none');
                    renderServices(services);
                })
                .catch(() => {
                    loadingEl.classList.add('d-none');
                    container.classList.remove('d-none');
                    container.innerHTML = `
                        <div class="alert alert-danger mb-0 d-flex align-items-center gap-2">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>{{ __('Unable to load provider services. Please try again.') }}</span>
                        </div>`;
                    updateSummary();
                });
        });
    }

    bindServiceCards();
})();
</script>
@endpush
@endsection
