@extends('layouts.admin')
@section('title', __('Emergency assignment rules') . ' · Rounder')
@section('body')
@php $locale = $locale ?? app()->getLocale(); @endphp
<main class="container py-4">
    {{-- Top Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-diagram-project text-rounder-orange" style="font-size: 1.4rem;"></i>
                <span>{{ __('Emergency assignment rules') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Configure automatic emergency technician assignment rules by provider, emergency type, region, and cities.') }}</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="pill px-3 py-2 fw-semibold" style="font-size: 0.88rem;">
                <i class="fa-solid fa-diagram-project me-1 text-primary"></i>
                {{ __('Total rules') }}: <strong class="text-dark">{{ $rules->total() }}</strong>
            </span>
            @adminCan('admin.emergencies.index')
            <a class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" href="{{ route('admin.emergencies.index') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-truck-medical"></i>
                <span>{{ __('Emergency requests') }}</span>
            </a>
            @endadminCan
            @adminCan('admin.emergency-assignment-rules.create')
            <a class="btn btn-brand d-inline-flex align-items-center gap-2 shadow-sm" href="{{ route('admin.emergency-assignment-rules.create') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-plus"></i>
                <span>{{ __('Create assignment rule') }}</span>
            </a>
            @endadminCan
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Main Panel --}}
    <div class="panel p-3 p-lg-4 shadow-sm">
        {{-- Search & Filters --}}
        <form method="get" class="row g-2 mb-4 align-items-center">
            <div class="col-12 col-md-3">
                <div class="input-group">
                    <span class="input-group-text bg-white text-secondary border-end-0" style="border-radius: 0 10px 10px 0;">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </span>
                    <input name="search" value="{{ $filters['search'] ?? '' }}" class="form-control border-start-0" placeholder="{{ __('Search provider, technician, city...') }}" style="border-radius: 10px 0 0 10px;">
                </div>
            </div>
            <div class="col-6 col-md-2">
                <select name="provider_profile_id" class="form-select" style="border-radius: 10px;">
                    <option value="">{{ __('All providers') }}</option>
                    @foreach($providers as $provider)
                        <option value="{{ $provider->id }}" @selected(($filters['provider_profile_id'] ?? '') == $provider->id)>
                            {{ $provider->company_name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="emergency_type_id" class="form-select" style="border-radius: 10px;">
                    <option value="">{{ __('All emergency types') }}</option>
                    <option value="any" @selected(($filters['emergency_type_id'] ?? '') === 'any')>{{ __('Any emergency type (General)') }}</option>
                    @foreach($emergencyTypes as $type)
                        @php
                            $tName = $type->translations->firstWhere('locale', $locale)?->name
                                ?? $type->translations->firstWhere('locale', 'ar')?->name
                                ?? $type->code;
                        @endphp
                        <option value="{{ $type->id }}" @selected(($filters['emergency_type_id'] ?? '') == $type->id)>
                            {{ $tName }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="region_id" class="form-select" style="border-radius: 10px;">
                    <option value="">{{ __('All regions') }}</option>
                    @foreach($regions as $region)
                        @php
                            $rName = $region->translations->firstWhere('locale', $locale)?->name
                                ?? $region->translations->firstWhere('locale', 'ar')?->name
                                ?? $region->code;
                        @endphp
                        <option value="{{ $region->id }}" @selected(($filters['region_id'] ?? '') == $region->id)>
                            {{ $rName }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-1">
                <select name="status" class="form-select" style="border-radius: 10px;">
                    <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>{{ __('All') }}</option>
                    <option value="active" @selected(($filters['status'] ?? null) === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(($filters['status'] ?? null) === 'inactive')>{{ __('Inactive') }}</option>
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-1">
                <button class="btn btn-outline-primary flex-grow-1 d-inline-flex align-items-center justify-content-center gap-1" style="border-radius: 10px;">
                    <i class="fa-solid fa-filter"></i>
                    <span>{{ __('Filter') }}</span>
                </button>
                @if(!empty(array_filter($filters ?? [], fn($v, $k) => $k !== 'status' ? !empty($v) : ($v !== 'all' && !empty($v)), ARRAY_FILTER_USE_BOTH)))
                    <a href="{{ route('admin.emergency-assignment-rules.index') }}" class="btn btn-outline-secondary" title="{{ __('Clear') }}" style="border-radius: 10px;">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>
        </form>

        {{-- Table --}}
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 900px;">
                <thead class="bg-light-subtle">
                    <tr class="text-secondary small fw-bold">
                        <th style="width: 55px;">#</th>
                        <th>{{ __('Provider') }}</th>
                        <th>{{ __('Emergency type') }}</th>
                        <th>{{ __('Technician') }}</th>
                        <th>{{ __('Region') }}</th>
                        <th>{{ __('Covered cities') }}</th>
                        <th class="text-center" style="width: 95px;">{{ __('Priority') }}</th>
                        <th style="width: 115px;">{{ __('Status') }}</th>
                        <th class="text-end" style="width: 185px;">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rules as $rule)
                        @php
                            $typeName = $rule->emergencyType
                                ? ($rule->emergencyType->translations->firstWhere('locale', $locale)?->name
                                    ?? $rule->emergencyType->translations->firstWhere('locale', 'ar')?->name
                                    ?? $rule->emergencyType->code)
                                : null;
                            $regionName = $rule->region?->translations->firstWhere('locale', $locale)?->name
                                ?? $rule->region?->translations->firstWhere('locale', 'ar')?->name
                                ?? $rule->region?->code ?? '—';
                            $cityNames = $rule->cities->map(fn($c) => $c->translations->firstWhere('locale', $locale)?->name ?? $c->translations->firstWhere('locale', 'ar')?->name ?? $c->code)->filter()->values();
                            $previewCities = $cityNames->take(3);
                            $remainingCount = max(0, $cityNames->count() - 3);
                        @endphp
                        <tr>
                            <td class="text-secondary small font-monospace">{{ ($rules->firstItem() ?? 1) + $loop->index }}</td>
                            <td>
                                <div class="fw-bold text-dark">{{ $rule->providerProfile?->company_name ?? '—' }}</div>
                            </td>
                            <td>
                                @if($typeName)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill fw-semibold">
                                        <i class="fa-solid fa-bolt me-1"></i>{{ $typeName }}
                                    </span>
                                @else
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle px-2 py-1 rounded-pill fw-semibold">
                                        <i class="fa-solid fa-asterisk me-1"></i>{{ __('All emergency types') }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                <div class="fw-semibold text-dark">{{ $rule->technician?->name ?? '—' }}</div>
                                @if($rule->technician?->phone)
                                    <div class="small text-muted font-monospace" dir="ltr">{{ $rule->technician->phone }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border px-2 py-1">
                                    <i class="fa-solid fa-map-location-dot text-primary me-1"></i>{{ $regionName }}
                                </span>
                            </td>
                            <td style="white-space: normal; min-width: 210px;">
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    @foreach($previewCities as $cName)
                                        <span class="badge bg-light text-secondary border fw-normal">{{ $cName }}</span>
                                    @endforeach
                                    @if($remainingCount > 0)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle" title="{{ $cityNames->join('، ') }}">
                                            +{{ $remainingCount }} {{ __('more') }}
                                        </span>
                                    @endif
                                    @if($cityNames->isEmpty())
                                        <span class="text-muted small">—</span>
                                    @endif
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark border font-monospace">{{ $rule->priority }}</span>
                            </td>
                            <td>
                                @if($rule->is_active)
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill">
                                        <i class="fa-solid fa-circle-check me-1"></i> {{ __('Active') }}
                                    </span>
                                @else
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 rounded-pill">
                                        <i class="fa-solid fa-circle-xmark me-1"></i> {{ __('Inactive') }}
                                    </span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1 align-items-center">
                                    @adminCan('admin.emergency-assignment-rules.update', 'PUT')
                                    <form method="post" action="{{ route('admin.emergency-assignment-rules.toggle', $rule->id) }}" class="m-0 d-inline-flex">
                                        @csrf
                                        @method('PUT')
                                        <button type="submit" class="btn btn-sm {{ $rule->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}" title="{{ $rule->is_active ? __('Deactivate') : __('Activate') }}" style="border-radius: 8px;">
                                            <i class="fa-solid {{ $rule->is_active ? 'fa-pause' : 'fa-play' }}"></i>
                                        </button>
                                    </form>
                                    @endadminCan

                                    @adminCan('admin.emergency-assignment-rules.edit')
                                    <a class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" href="{{ route('admin.emergency-assignment-rules.edit', $rule->id) }}" style="border-radius: 8px;">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                        <span>{{ __('Edit') }}</span>
                                    </a>
                                    @endadminCan

                                    @adminCan('admin.emergency-assignment-rules.destroy', 'DELETE')
                                    @include('admin.partials.delete-button', ['action' => route('admin.emergency-assignment-rules.destroy', $rule->id)])
                                    @endadminCan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-secondary">
                                <div class="mb-2"><i class="fa-solid fa-diagram-project fa-2x text-muted opacity-50"></i></div>
                                <div class="fw-semibold">{{ __('No emergency assignment rules found') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($rules->hasPages())
            <div class="mt-4 pt-3 border-top">
                {{ $rules->links() }}
            </div>
        @endif
    </div>
</main>
@endsection
