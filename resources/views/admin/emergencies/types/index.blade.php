@extends('layouts.admin')
@section('title', __('Emergency types') . ' · Rounder')
@section('body')
@php $locale = $locale ?? app()->getLocale(); @endphp
<main class="container py-4">
    {{-- Top Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-bolt text-danger" style="font-size: 1.4rem;"></i>
                <span>{{ __('Emergency types') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Manage emergency categories and multilingual names.') }}</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="pill px-3 py-2 fw-semibold" style="font-size: 0.88rem;">
                <i class="fa-solid fa-bolt me-1 text-danger"></i>
                {{ __('Total emergency types') }}: <strong class="text-dark">{{ $emergencyTypes->total() }}</strong>
            </span>
            @adminCan('admin.emergencies.index')
            <a class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" href="{{ route('admin.emergencies.index') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-truck-medical"></i>
                <span>{{ __('Emergency requests') }}</span>
            </a>
            @endadminCan
            @adminCan('admin.emergency-types.create')
            <a class="btn btn-brand d-inline-flex align-items-center gap-2 shadow-sm" href="{{ route('admin.emergency-types.create') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-plus"></i>
                <span>{{ __('Create emergency type') }}</span>
            </a>
            @endadminCan
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Main Panel --}}
    <div class="panel p-3 p-lg-4 shadow-sm">
        {{-- Search & Filters --}}
        <form method="get" class="row g-2 mb-4 align-items-center">
            <div class="col-12 col-md-5">
                <div class="input-group">
                    <span class="input-group-text bg-white text-secondary border-end-0" style="border-radius: 0 10px 10px 0;">
                        <i class="fa-solid fa-magnifying-glass"></i>
                    </span>
                    <input name="search" value="{{ $filters['search'] ?? '' }}" class="form-control border-start-0" placeholder="{{ __('Search by name or code') }}..." style="border-radius: 10px 0 0 10px;">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <select name="status" class="form-select" style="border-radius: 10px;">
                    <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>{{ __('All statuses') }}</option>
                    <option value="active" @selected(($filters['status'] ?? null) === 'active')>{{ __('Active') }}</option>
                    <option value="inactive" @selected(($filters['status'] ?? null) === 'inactive')>{{ __('Inactive') }}</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <button class="btn btn-outline-primary w-100 d-inline-flex align-items-center justify-content-center gap-1" style="border-radius: 10px;">
                    <i class="fa-solid fa-filter"></i>
                    <span>{{ __('Filter') }}</span>
                </button>
            </div>
            @if(!empty($filters['search']) || (!empty($filters['status']) && $filters['status'] !== 'all'))
            <div class="col-12 col-md-2">
                <a href="{{ route('admin.emergency-types.index') }}" class="btn btn-outline-secondary w-100" style="border-radius: 10px;">
                    {{ __('Clear') }}
                </a>
            </div>
            @endif
        </form>

        {{-- Table --}}
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 660px;">
                <thead class="bg-light-subtle">
                    <tr class="text-secondary small fw-bold">
                        <th style="width: 65px;">#</th>
                        <th>{{ __('Emergency type name') }}</th>
                        <th style="width: 170px;">{{ __('Code') }}</th>
                        <th style="width: 190px;">{{ __('Linked requests count') }}</th>
                        <th style="width: 150px;">{{ __('Expected time') }}</th>
                        <th style="width: 130px;">{{ __('Status') }}</th>
                        <th class="text-end" style="width: 170px;">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($emergencyTypes as $type)
                        @php
                            $displayName = $type->translations->firstWhere('locale', $locale)?->name
                                ?? $type->translations->firstWhere('locale', 'ar')?->name
                                ?? $type->translations->first()?->name
                                ?? $type->code;
                            $allNames = $type->translations->pluck('name')->filter()->unique()->join(' · ');
                        @endphp
                        <tr>
                            <td class="text-secondary small font-monospace">{{ ($emergencyTypes->firstItem() ?? 1) + $loop->index }}</td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle flex-shrink-0" style="width: 36px; height: 36px; background: #fef2f2; color: #dc2626;">
                                        <i class="fa-solid fa-bolt" style="font-size: 0.95rem;"></i>
                                    </span>
                                    <div>
                                        <div class="fw-bold text-dark">{{ $displayName }}</div>
                                        @if($allNames && $allNames !== $displayName)
                                            <div class="small text-secondary mt-1">{{ $allNames }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <code class="bg-light px-2 py-1 rounded text-dark border font-monospace" style="font-size: 0.85rem;">{{ $type->code }}</code>
                            </td>
                            <td>
                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 rounded-pill">
                                    <i class="fa-solid fa-triangle-exclamation me-1 text-danger"></i>
                                    {{ number_format($type->emergency_requests_count) }} {{ __('Requests') }}
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle font-monospace px-2 py-1 rounded-pill">
                                    <i class="fa-regular fa-clock me-1 text-rounder-orange"></i>
                                    {{ $type->estimated_time_minutes ?? 30 }} {{ __('minutes') }}
                                </span>
                            </td>
                            <td>
                                @if($type->is_active)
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
                                    @adminCan('admin.emergency-types.edit')
                                    <a class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" href="{{ route('admin.emergency-types.edit', $type->id) }}" style="border-radius: 8px;">
                                        <i class="fa-regular fa-pen-to-square"></i>
                                        <span>{{ __('Edit') }}</span>
                                    </a>
                                    @endadminCan

                                    @adminCan('admin.emergency-types.destroy', 'DELETE')
                                    @if($type->emergency_requests_count > 0)
                                        <button type="button" class="btn btn-sm btn-outline-secondary disabled" title="{{ __('Cannot delete emergency type because it is linked to emergency requests.') }}" style="border-radius: 8px; opacity: 0.5;">
                                            <i class="fa-solid fa-trash-can"></i>
                                        </button>
                                    @else
                                        @include('admin.partials.delete-button', ['action' => route('admin.emergency-types.destroy', $type->id)])
                                    @endif
                                    @endadminCan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-secondary">
                                <div class="mb-2"><i class="fa-solid fa-bolt fa-2x text-muted opacity-50"></i></div>
                                <div class="fw-semibold">{{ __('No emergency types found') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($emergencyTypes->hasPages())
            <div class="mt-4 pt-3 border-top">
                {{ $emergencyTypes->links() }}
            </div>
        @endif
    </div>
</main>
@endsection
