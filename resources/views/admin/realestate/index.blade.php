@extends('layouts.admin')
@section('title', __('Homes') . ' · Rounder')
@section('body')
<main class="container py-4">
    {{-- Top Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-city text-rounder-orange" style="font-size: 1.4rem;"></i>
                <span>{{ __('Homes') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Manage properties, residential buildings, and apartments.') }}</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="pill px-3 py-2 fw-semibold" style="font-size: 0.88rem;">
                <i class="fa-solid fa-building me-1 text-primary"></i>
                {{ __('Total homes') }}: <strong class="text-dark">{{ $homes->total() }}</strong>
            </span>
            @adminCan('admin.realestate.create')
            <a class="btn btn-brand d-inline-flex align-items-center gap-2 shadow-sm" href="{{ route('admin.realestate.create') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-plus"></i>
                <span>{{ __('Add home') }}</span>
            </a>
            @endadminCan
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Filter Bar --}}
    @php
        $hasActiveFilters = !empty($input['q'])
            || !empty($input['city_id'])
            || !empty($input['resident_id'])
            || !empty($input['residents_filter']);
    @endphp
    <div class="panel p-3 p-lg-4 shadow-sm mb-4">
        <form method="get" action="{{ route('admin.realestate.index') }}" id="realestateFilterForm">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-xl-3">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-magnifying-glass me-1 text-rounder-orange"></i>{{ __('Quick search') }}
                    </label>
                    <input type="text" name="q" value="{{ $input['q'] ?? '' }}" class="form-control form-control-sm"
                           placeholder="{{ __('Home name, code, district, resident...') }}" style="border-radius: 8px; min-height: 36px;">
                </div>

                <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-location-dot me-1 text-danger"></i>{{ __('City') }}
                    </label>
                    <select name="city_id" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="">{{ __('All cities') }}</option>
                        @foreach($cities as $city)
                            <option value="{{ $city->id }}" @selected((string)($input['city_id'] ?? '') === (string)$city->id)>
                                {{ $city->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-4 col-xl-3">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-user me-1 text-rounder-orange"></i>{{ __('Resident') }}
                    </label>
                    <select name="resident_id" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="">{{ __('All residents') }}</option>
                        @foreach($residents as $res)
                            <option value="{{ $res->id }}" @selected((string)($input['resident_id'] ?? '') === (string)$res->id)>
                                {{ $res->name }} @if($res->phone) ({{ $res->phone }}) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-users me-1 text-primary"></i>{{ __('Occupancy') }}
                    </label>
                    <select name="residents_filter" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="">{{ __('All') }}</option>
                        <option value="with" @selected(($input['residents_filter'] ?? '') === 'with')>{{ __('With residents') }}</option>
                        <option value="without" @selected(($input['residents_filter'] ?? '') === 'without')>{{ __('Without residents') }}</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-8 col-xl-2 d-flex align-items-center justify-content-xl-end gap-2">
                    <button type="submit" class="btn btn-brand btn-sm px-3 fw-semibold d-inline-flex align-items-center gap-1" style="border-radius: 8px; min-height: 36px;">
                        <i class="fa-solid fa-filter"></i>
                        <span>{{ __('Filter') }}</span>
                    </button>
                    @if($hasActiveFilters)
                        <a href="{{ route('admin.realestate.index') }}" class="btn btn-outline-secondary btn-sm px-3 d-inline-flex align-items-center gap-1" style="border-radius: 8px; min-height: 36px;" title="{{ __('Reset filters') }}">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    {{-- Main Panel --}}
    <div class="panel p-3 p-lg-4 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 750px;">
                <thead class="bg-light-subtle">
                    <tr class="text-secondary small fw-bold">
                        <th style="width: 70px;">#</th>
                        <th>{{ __('Home') }}</th>
                        <th style="width: 180px;">{{ __('City') }}</th>
                        <th style="width: 140px;">{{ __('Floors count') }}</th>
                        <th style="width: 150px;">{{ __('Apartments') }}</th>
                        <th style="width: 150px;">{{ __('Residents') }}</th>
                        <th class="text-end" style="width: 160px;">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($homes as $home)
                        <tr>
                            <td class="fw-semibold text-secondary">{{ ($homes->firstItem() ?? 1) + $loop->index }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0" style="width: 36px; height: 36px; background: #fff3eb; color: var(--orange, #fb822f);">
                                        <i class="fa-solid fa-building" style="font-size: 0.95rem;"></i>
                                    </span>
                                    <div>
                                        <div class="fw-bold text-dark">{{ $home->name }}</div>
                                        <div class="small">
                                            <span class="badge bg-light text-secondary border font-monospace">{{ $home->property_code }}</span>
                                            @if($home->district)
                                                <span class="text-muted ms-1">· {{ $home->district }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border px-2 py-1 rounded-pill">
                                    <i class="fa-solid fa-location-dot me-1 text-danger"></i>
                                    {{ $home->city->translations->firstWhere('locale', app()->getLocale())?->name ?? $home->city->code }}
                                </span>
                            </td>
                            <td>
                                <span class="text-secondary small fw-semibold">
                                    <i class="fa-solid fa-layer-group me-1 text-muted"></i>
                                    {{ $home->floors_count ?? '—' }}
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 rounded-pill">
                                    <i class="fa-solid fa-door-open me-1 text-primary"></i>
                                    {{ $home->units_count }} {{ __('Apartments') }}
                                </span>
                            </td>
                            <td>
                                <button type="button"
                                        class="btn btn-sm badge bg-primary-subtle text-primary border border-primary-subtle px-2 py-1 rounded-pill js-open-residents"
                                        style="cursor: pointer; font-size: 0.8rem;"
                                        data-residents-url="{{ route('admin.realestate.residents', $home->id) }}"
                                        data-home-name="{{ $home->name }}"
                                        data-home-code="{{ $home->property_code }}"
                                        title="{{ __('View residents') }}">
                                    <i class="fa-solid fa-users me-1"></i>
                                    <span>{{ $home->residents_count }} {{ __('Residents') }}</span>
                                </button>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    @adminCan('admin.realestate.edit')
                                    <a class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" href="{{ route('admin.realestate.edit', $home->id) }}" style="border-radius: 8px;">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                        <span>{{ __('Edit') }}</span>
                                    </a>
                                    @endadminCan
                                    @adminCan('admin.realestate.destroy', 'DELETE')
                                    @include('admin.partials.delete-button', ['action' => route('admin.realestate.destroy', $home->id)])
                                    @endadminCan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-secondary">
                                <div class="mb-2"><i class="fa-solid fa-building fa-2x text-muted opacity-50"></i></div>
                                <div class="fw-semibold">{{ __('No homes found') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($homes->hasPages())
            <div class="mt-4 pt-3 border-top">
                {{ $homes->links() }}
            </div>
        @endif
    </div>
</main>

{{-- Residents Modal --}}
<div class="modal fade" id="homeResidentsModal" tabindex="-1" aria-labelledby="homeResidentsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow" style="border-radius: 16px;">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="homeResidentsModalLabel">
                        <i class="fa-solid fa-users text-primary"></i>
                        <span id="modalHomeName">{{ __('Residents') }}</span>
                    </h5>
                    <div class="small text-muted font-monospace mt-1" id="modalHomeCode"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3" id="modalResidentsSearchWrap" style="display: none;">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                        <input type="text" id="modalResidentsSearch" class="form-control" placeholder="{{ __('Search by name, phone, unit...') }}">
                    </div>
                </div>

                <div id="modalResidentsLoading" class="text-center py-4 text-secondary">
                    <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                    <span>{{ __('Loading...') }}</span>
                </div>

                <div id="modalResidentsError" class="alert alert-danger d-none mb-0"></div>

                <div id="modalResidentsEmpty" class="text-center py-4 text-secondary d-none">
                    <i class="fa-solid fa-users-slash fa-2x text-muted opacity-50 mb-2"></i>
                    <div class="fw-semibold">{{ __('No residents linked to this home yet.') }}</div>
                </div>

                <div class="table-responsive d-none" id="modalResidentsTableWrap">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>{{ __('Resident') }}</th>
                                <th>{{ __('Phone') }}</th>
                                <th>{{ __('Email') }}</th>
                                <th>{{ __('Unit') }}</th>
                            </tr>
                        </thead>
                        <tbody id="modalResidentsTbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top">
                <span class="small text-secondary me-auto" id="modalResidentsCount"></span>
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">{{ __('Close') }}</button>
            </div>
        </div>
    </div>
</div>

@php
    $residentsModalI18n = [
        'primary' => __('Primary'),
        'countLabel' => __('Total residents'),
        'loadError' => __('Failed to load residents. Please try again.'),
    ];
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('homeResidentsModal');
    if (!modalEl || typeof bootstrap === 'undefined') return;

    const modal = new bootstrap.Modal(modalEl);
    const i18n = @json($residentsModalI18n);
    const nameEl = document.getElementById('modalHomeName');
    const codeEl = document.getElementById('modalHomeCode');
    const loadingEl = document.getElementById('modalResidentsLoading');
    const errorEl = document.getElementById('modalResidentsError');
    const emptyEl = document.getElementById('modalResidentsEmpty');
    const tableWrap = document.getElementById('modalResidentsTableWrap');
    const tbody = document.getElementById('modalResidentsTbody');
    const searchWrap = document.getElementById('modalResidentsSearchWrap');
    const searchInput = document.getElementById('modalResidentsSearch');
    const countEl = document.getElementById('modalResidentsCount');

    let currentResidents = [];

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
    }

    function renderRows(list) {
        if (!list.length) {
            tableWrap.classList.add('d-none');
            emptyEl.classList.remove('d-none');
            countEl.textContent = i18n.countLabel + ': 0';
            return;
        }
        emptyEl.classList.add('d-none');
        tableWrap.classList.remove('d-none');
        countEl.textContent = i18n.countLabel + ': ' + list.length;

        tbody.innerHTML = list.map((r, idx) => `
            <tr>
                <td class="text-muted">${idx + 1}</td>
                <td class="fw-semibold text-dark">${esc(r.name)}</td>
                <td class="font-monospace" dir="ltr">${esc(r.phone)}</td>
                <td class="text-secondary">${esc(r.email)}</td>
                <td>
                    <span class="badge bg-light text-dark border">${esc(r.unit_label)}</span>
                    ${r.is_primary ? `<span class="badge bg-success-subtle text-success border border-success-subtle ms-1">${esc(i18n.primary)}</span>` : ''}
                </td>
            </tr>
        `).join('');
    }

    searchInput.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        if (!q) {
            renderRows(currentResidents);
            return;
        }
        renderRows(currentResidents.filter(r =>
            String(r.name).toLowerCase().includes(q)
            || String(r.phone).toLowerCase().includes(q)
            || String(r.email).toLowerCase().includes(q)
            || String(r.unit_label).toLowerCase().includes(q)
        ));
    });

    document.querySelectorAll('.js-open-residents').forEach(btn => {
        btn.addEventListener('click', async function () {
            const url = this.dataset.residentsUrl;
            nameEl.textContent = this.dataset.homeName || '';
            codeEl.textContent = this.dataset.homeCode || '';
            searchInput.value = '';
            searchWrap.style.display = 'none';
            tableWrap.classList.add('d-none');
            emptyEl.classList.add('d-none');
            errorEl.classList.add('d-none');
            loadingEl.classList.remove('d-none');
            countEl.textContent = '';
            currentResidents = [];

            modal.show();

            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                currentResidents = Array.isArray(data.residents) ? data.residents : [];
                loadingEl.classList.add('d-none');
                if (currentResidents.length > 0) {
                    searchWrap.style.display = 'block';
                }
                renderRows(currentResidents);
            } catch (e) {
                loadingEl.classList.add('d-none');
                errorEl.textContent = i18n.loadError;
                errorEl.classList.remove('d-none');
            }
        });
    });
});
</script>
@endsection
