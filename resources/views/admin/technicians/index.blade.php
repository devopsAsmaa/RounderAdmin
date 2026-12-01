@extends('layouts.admin')
@section('title', __('Technicians').' · Rounder')
@section('body')
<main class="container py-4">
    {{-- Top Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-user-gear text-rounder-orange" style="font-size: 1.4rem;"></i>
                <span>{{ __('Technicians') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Manage technicians, their service providers, and assigned services.') }}</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="pill px-3 py-2 fw-semibold" style="font-size: 0.88rem;">
                <i class="fa-solid fa-users-gear me-1 text-primary"></i>
                {{ __('Total technicians') }}: <strong class="text-dark">{{ $technicians->total() }}</strong>
            </span>
            @adminCan('admin.technicians.create')
            <a class="btn btn-primary shadow-sm" href="{{ route('admin.technicians.create') }}">
                <i class="fa-solid fa-user-plus me-1"></i> {{ __('Add technician') }}
            </a>
            @endadminCan
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Main Panel --}}
    <div class="panel p-3 p-lg-4">
        {{-- Search & Provider Filter --}}
        <form method="get" action="{{ route('admin.technicians.index') }}" class="mb-4">
            <div class="row g-2 align-items-center">
                <div class="col-12 col-md-5 col-lg-4">
                    <div class="input-group search-input-group shadow-sm" style="border-radius: 12px; overflow: hidden; border: 1px solid #dce6e3;">
                        <span class="input-group-text bg-white border-0 text-muted ps-3">
                            <i class="fa-solid fa-magnifying-glass text-secondary"></i>
                        </span>
                        <input type="text" name="q" class="form-control border-0 py-2"
                               value="{{ request('q') }}"
                               placeholder="{{ __('Search technician name, phone, or provider') }}..."
                               aria-label="{{ __('Search') }}">
                    </div>
                </div>
                <div class="col-12 col-md-4 col-lg-3">
                    <select name="provider_profile_id" class="form-select shadow-sm" style="border-radius: 12px;">
                        <option value="">{{ __('All providers') }}</option>
                        @foreach($providers as $provider)
                            <option value="{{ $provider->id }}" @selected((string) request('provider_profile_id') === (string) $provider->id)>
                                {{ $provider->company_name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto d-flex align-items-center gap-2">
                    <button type="submit" class="btn btn-primary px-3 fw-semibold">
                        <i class="fa-solid fa-filter me-1"></i> {{ __('Filter') }}
                    </button>
                    @if(request('q') || request('provider_profile_id'))
                        <a href="{{ route('admin.technicians.index') }}" class="btn btn-outline-secondary px-3">
                            <i class="fa-solid fa-xmark me-1"></i> {{ __('Clear') }}
                        </a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Table --}}
        <div class="table-responsive">
            <table class="table align-middle" style="min-width: 780px;">
                <thead>
                    <tr>
                        <th style="width: 50px;">#</th>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Phone') }}</th>
                        <th>{{ __('Provider') }}</th>
                        <th>{{ __('Services') }}</th>
                        <th class="text-center">{{ __('Assigned orders') }}</th>
                        <th class="text-end">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($technicians as $technician)
                        <tr>
                            <td class="text-muted text-nowrap">{{ ($technicians->firstItem() ?? 1) + $loop->index }}</td>
                            <td class="fw-bold text-dark text-nowrap">{{ $technician->name }}</td>
                            <td class="text-nowrap">
                                <span dir="ltr" class="font-monospace text-secondary">{{ $technician->phone }}</span>
                            </td>
                            <td class="text-nowrap">
                                @if($technician->providerProfile)
                                    <span class="pill">
                                        <i class="fa-solid fa-building text-rounder-orange"></i>
                                        <span>{{ $technician->providerProfile->company_name }}</span>
                                    </span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                @php($serviceCount = $technician->technicianServices->count())
                                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal"
                                    data-bs-target="#technicianServices{{ $technician->id }}"
                                    aria-label="{{ __('View technician services') }}: {{ $technician->name }}"
                                    title="{{ __('View technician services') }}">
                                    <i class="fa-solid fa-list-check"></i>
                                    <span>{{ $serviceCount }}</span>
                                </button>
                                <div class="modal fade" id="technicianServices{{ $technician->id }}" tabindex="-1"
                                    aria-labelledby="technicianServicesTitle{{ $technician->id }}" aria-hidden="true">
                                    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <div>
                                                    <h2 class="modal-title fs-5 fw-bold" id="technicianServicesTitle{{ $technician->id }}">{{ __('Technician services') }}</h2>
                                                    <div class="small text-secondary">{{ $technician->name }} · {{ $technician->providerProfile?->company_name }}</div>
                                                </div>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                                            </div>
                                            <div class="modal-body text-wrap">
                                                @forelse($technician->technicianServices as $service)
                                                    @php($serviceName = $service->translations->firstWhere('locale', app()->getLocale())?->name ?? $service->translations->firstWhere('locale', 'ar')?->name ?? $service->code)
                                                    <section class="border rounded-3 p-3 mb-2">
                                                        <h3 class="h6 fw-bold mb-2">
                                                            <i class="fa-solid fa-wrench text-primary me-1"></i>{{ $serviceName }}
                                                        </h3>
                                                        @php($subServices = $technician->technicianSubServices->where('service_id', $service->id))
                                                        @if($subServices->isNotEmpty())
                                                            <div class="small text-secondary mb-2">{{ __('Sub services') }}</div>
                                                            <div class="d-flex flex-wrap gap-2">
                                                                @foreach($subServices as $subService)
                                                                    <span class="badge bg-light text-dark border">
                                                                        {{ $subService->translations->firstWhere('locale', app()->getLocale())?->name ?? $subService->translations->firstWhere('locale', 'ar')?->name ?? $subService->code }}
                                                                    </span>
                                                                @endforeach
                                                            </div>
                                                        @endif
                                                    </section>
                                                @empty
                                                    <p class="text-secondary mb-0">{{ __('No services assigned') }}</p>
                                                @endforelse
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Close') }}</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark border px-2 py-1">{{ $technician->assigned_bookings_count }}</span>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex align-items-center gap-1">
                                    @adminCan('admin.technicians.edit')
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.technicians.edit', $technician->id) }}" title="{{ __('Edit') }}">
                                            <i class="fa-solid fa-pen-to-square me-1"></i>{{ __('Edit') }}
                                        </a>
                                    @endadminCan
                                    @adminCan('admin.technicians.destroy', 'DELETE')
                                        @if($technician->assigned_bookings_count > 0 || $technician->handled_emergencies_count > 0)
                                            <button type="button" class="btn btn-sm btn-outline-danger" disabled
                                                title="{{ __('A technician assigned to service orders cannot be deleted.') }}">
                                                <i class="fa-solid fa-trash-can me-1"></i>{{ __('Delete') }}
                                            </button>
                                        @else
                                            @include('admin.partials.delete-button', ['action' => route('admin.technicians.destroy', $technician->id)])
                                        @endif
                                    @endadminCan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <div class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-user-slash fa-2x mb-2 text-secondary opacity-50"></i>
                                    <div class="fw-bold fs-6 text-dark">{{ __('No technicians have been added.') }}</div>
                                    <div class="small text-secondary mt-1">{{ __('Add a technician and assign them to a service provider.') }}</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($technicians->hasPages())
            <div class="mt-3 pt-3 border-top">
                {{ $technicians->links() }}
            </div>
        @endif
    </div>
</main>
@endsection
