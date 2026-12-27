@extends('layouts.admin')
@section('title', __('Emergency requests') . ' · Rounder')
@section('body')
<main class="container py-4">
    {{-- Top Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation text-danger" style="font-size: 1.4rem;"></i>
                <span>{{ __('Emergency requests') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Urgent maintenance and safety incidents requiring immediate dispatch.') }}</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="pill px-3 py-2 fw-semibold" style="font-size: 0.88rem;">
                <i class="fa-solid fa-triangle-exclamation me-1 text-danger"></i>
                {{ __('Total requests') }}: <strong class="text-dark">{{ $requests->total() }}</strong>
            </span>
            @adminCan('admin.emergency-assignment-rules.index')
            <a class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" href="{{ route('admin.emergency-assignment-rules.index') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-diagram-project text-primary"></i>
                <span>{{ __('Emergency assignment rules') }}</span>
            </a>
            @endadminCan
            @adminCan('admin.emergency-types.index')
            <a class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" href="{{ route('admin.emergency-types.index') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-bolt text-danger"></i>
                <span>{{ __('Emergency types') }}</span>
            </a>
            @endadminCan
            <a href="{{ route('admin.emergencies.export', request()->query()) }}"
               class="btn btn-outline-success d-inline-flex align-items-center gap-2 shadow-sm"
               style="border-radius: 10px;"
               title="{{ __('Export to Excel') }}">
                <i class="fa-solid fa-file-excel"></i>
                <span>{{ __('Export Excel') }}</span>
            </a>
            @adminCan('admin.emergencies.create')
            <a class="btn btn-brand d-inline-flex align-items-center gap-2 shadow-sm" href="{{ route('admin.emergencies.create') }}" style="border-radius: 10px;">
                <i class="fa-solid fa-plus"></i>
                <span>{{ __('Create emergency request') }}</span>
            </a>
            @endadminCan
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Filter Bar --}}
    @php
        $hasActiveFilters = !empty($input['q'])
            || !empty($input['emergency_type_id'])
            || !empty($input['status_id'])
            || ($input['payment_status'] ?? 'paid') !== 'paid'
            || !empty($input['provider_id'])
            || !empty($input['technician_id'])
            || !empty($input['date_from'])
            || !empty($input['date_to']);
    @endphp
    <div class="panel p-3 p-lg-4 shadow-sm mb-4">
        <form method="get" action="{{ route('admin.emergencies.index') }}" id="emergenciesFilterForm">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-6 col-xl-4">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-magnifying-glass me-1 text-rounder-orange"></i>{{ __('Quick search') }}
                    </label>
                    <input type="text" name="q" value="{{ $input['q'] ?? '' }}" class="form-control form-control-sm"
                           placeholder="{{ __('Reference, customer, phone, home, location...') }}" style="border-radius: 8px; min-height: 36px;">
                </div>

                <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-bolt me-1 text-danger"></i>{{ __('Emergency type') }}
                    </label>
                    <select name="emergency_type_id" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="">{{ __('All types') }}</option>
                        @foreach($types as $type)
                            <option value="{{ $type->id }}" @selected((string)($input['emergency_type_id'] ?? '') === (string)$type->id)>
                                {{ $type->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-traffic-light me-1 text-rounder-orange"></i>{{ __('Status') }}
                    </label>
                    <select name="status_id" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="">{{ __('All statuses') }}</option>
                        @foreach($statuses as $st)
                            <option value="{{ $st->id }}" @selected((string)($input['status_id'] ?? '') === (string)$st->id)>
                                {{ $st->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-credit-card me-1 text-rounder-orange"></i>{{ __('Payment status') }}
                    </label>
                    <select name="payment_status" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="paid" @selected(($input['payment_status'] ?? 'paid') === 'paid')>{{ __('Paid') }}</option>
                        <option value="unpaid" @selected(($input['payment_status'] ?? 'paid') === 'unpaid')>{{ __('Unpaid') }}</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-building-shield me-1 text-rounder-orange"></i>{{ __('Provider') }}
                    </label>
                    <select name="provider_id" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="">{{ __('All providers') }}</option>
                        <option value="unassigned" @selected(($input['provider_id'] ?? '') === 'unassigned')>
                            -- {{ __('Not assigned yet') }} --
                        </option>
                        @foreach($providers as $pr)
                            <option value="{{ $pr->id }}" @selected((string)($input['provider_id'] ?? '') === (string)$pr->id)>
                                {{ $pr->company_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-4 col-xl-4">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-solid fa-user-gear me-1 text-rounder-orange"></i>{{ __('Technician / Delegate') }}
                    </label>
                    <select name="technician_id" class="form-select form-select-sm" style="border-radius: 8px; min-height: 36px;">
                        <option value="">{{ __('All technicians') }}</option>
                        <option value="unassigned" @selected(($input['technician_id'] ?? '') === 'unassigned')>
                            -- {{ __('Not assigned') }} --
                        </option>
                        @foreach($technicians as $tech)
                            <option value="{{ $tech->id }}" @selected((string)($input['technician_id'] ?? '') === (string)$tech->id)>
                                {{ $tech->name }} @if($tech->provider_name) ({{ $tech->provider_name }}) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-regular fa-calendar me-1 text-rounder-orange"></i>{{ __('From date') }}
                    </label>
                    <input type="date" name="date_from" value="{{ $input['date_from'] ?? '' }}"
                           class="form-control form-control-sm" style="border-radius: 8px; min-height: 36px;">
                </div>

                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold mb-1">
                        <i class="fa-regular fa-calendar me-1 text-rounder-orange"></i>{{ __('To date') }}
                    </label>
                    <input type="date" name="date_to" value="{{ $input['date_to'] ?? '' }}"
                           class="form-control form-control-sm" style="border-radius: 8px; min-height: 36px;">
                </div>

                <div class="col-12 col-md-6 col-xl-4 d-flex flex-wrap align-items-center justify-content-md-end gap-2 mt-2 mt-md-0">
                    <button type="submit" class="btn btn-brand btn-sm px-3 fw-semibold d-inline-flex align-items-center gap-1" style="border-radius: 8px; min-height: 36px;">
                        <i class="fa-solid fa-filter"></i>
                        <span>{{ __('Filter') }}</span>
                    </button>
                    @if($hasActiveFilters)
                        <a href="{{ route('admin.emergencies.index') }}" class="btn btn-outline-secondary btn-sm px-3 d-inline-flex align-items-center gap-1" style="border-radius: 8px; min-height: 36px;">
                            <i class="fa-solid fa-rotate-left"></i>
                            <span>{{ __('Reset filters') }}</span>
                        </a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    {{-- Main Panel --}}
    <div class="panel p-3 p-lg-4 shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 900px;">
                <thead class="bg-light-subtle">
                    <tr class="text-secondary small fw-bold">
                        <th style="width: 140px;">{{ __('Request') }}</th>
                        <th>{{ __('Resident and home') }}</th>
                        <th style="width: 150px;">{{ __('Emergency type') }}</th>
                        <th style="width: 220px;">{{ __('Location and details') }}</th>
                        <th style="width: 140px;">{{ __('Status') }}</th>
                        <th style="min-width: 320px;">{{ __('Dispatch and commission') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($requests as $item)
                        @php
                            $isPaid = $item->paymentState() === 'paid';
                            $statusStyle = match($item->status_code) {
                                'resolved' => ['bg' => 'bg-success-subtle text-success border border-success-subtle', 'icon' => 'fa-circle-check'],
                                'in_progress', 'dispatched', 'on_the_way' => ['bg' => 'bg-info-subtle text-info-emphasis border border-info-subtle', 'icon' => 'fa-truck-fast'],
                                'delegate_accepted', 'assigned' => ['bg' => 'bg-primary-subtle text-primary border border-primary-subtle', 'icon' => 'fa-user-check'],
                                'delegate_rejected' => ['bg' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'icon' => 'fa-user-xmark'],
                                'cancelled' => ['bg' => 'bg-secondary-subtle text-secondary border border-secondary-subtle', 'icon' => 'fa-ban'],
                                default => ['bg' => 'bg-danger-subtle text-danger border border-danger-subtle', 'icon' => 'fa-clock'],
                            };
                        @endphp
                        <tr>
                            <td>
                                <div class="fw-bold text-dark font-monospace">#{{ $item->reference }}</div>
                                <div class="small text-muted font-monospace" style="font-size: 0.78rem;">
                                    <i class="fa-regular fa-clock me-1"></i>{{ $item->requested_at }}
                                </div>
                                @if($item->resident_phone)
                                    <div class="small text-secondary font-monospace mt-1" dir="ltr">
                                        <i class="fa-solid fa-phone text-muted me-1"></i>{{ $item->resident_phone }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-bold text-dark d-flex align-items-center gap-1">
                                    <i class="fa-solid fa-user-circle text-muted"></i>
                                    <span>{{ $item->resident_name }}</span>
                                </div>
                                <div class="small text-secondary mt-1">
                                    <i class="fa-solid fa-building text-muted me-1"></i>
                                    {{ $item->home_name }}
                                </div>
                            </td>
                            <td>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill fw-semibold">
                                    <i class="fa-solid fa-bolt me-1"></i>{{ $item->type_name }}
                                </span>
                            </td>
                            <td>
                                <div class="fw-semibold text-dark small">
                                    <i class="fa-solid fa-location-dot text-danger me-1"></i>
                                    {{ $item->location_details }}
                                </div>
                                @if($item->description)
                                    <div class="small text-muted text-truncate mt-1" style="max-width: 220px;" title="{{ $item->description }}">
                                        {{ $item->description }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <span class="badge {{ $statusStyle['bg'] }} px-2 py-1 rounded-pill mb-1">
                                    <i class="fa-solid {{ $statusStyle['icon'] }} me-1"></i>{{ $item->status_name }}
                                </span>
                                @if($isPaid)
                                    <div class="mt-1">
                                        <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #eef8f4; color: #0e6c51; border: 1px solid #bde4d5; font-size: 0.72rem; font-weight: 600; padding: 0.28rem 0.65rem;">
                                            <i class="fa-solid fa-circle-check"></i>
                                            {{ __('Paid') }}
                                        </span>
                                    </div>
                                @else
                                    <div class="mt-1">
                                        <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #f4f7f6; color: #64748b; border: 1px solid #d5e0dc; font-size: 0.72rem; font-weight: 600; padding: 0.28rem 0.65rem;">
                                            <i class="fa-regular fa-clock"></i>
                                            {{ __('Unpaid') }}
                                        </span>
                                    </div>
                                @endif
                                @if($item->provider_name)
                                    <div class="small text-secondary fw-semibold mt-1">
                                        <i class="fa-solid fa-user-tie text-muted me-1"></i>
                                        {{ $item->provider_name }}
                                    </div>
                                @endif
                                @if($item->technician_name)
                                    <div class="small fw-semibold mt-1" style="color: #035368;">
                                        <i class="fa-solid fa-user-gear text-rounder-orange me-1"></i>
                                        <span>{{ $item->technician_name }}</span>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="p-2 rounded-3 border bg-light-subtle">
                                    @adminCan('admin.emergencies.update', 'PUT')
                                    <form method="post" action="{{ route('admin.emergencies.update', $item->id) }}" id="dispatch-form-{{ $item->id }}" class="d-grid gap-2">
                                        @csrf
                                        @method('PUT')
                                        @if(!$isPaid)
                                            <div class="alert alert-warning d-flex align-items-center gap-1 py-1 px-2 mb-0" style="font-size: 0.75rem;" role="alert">
                                                <i class="fa-solid fa-triangle-exclamation"></i>
                                                <span>{{ __('Cannot assign a provider or technician to an unpaid order.') }}</span>
                                            </div>
                                        @endif
                                        <div class="row g-1">
                                            <div class="col-12 col-sm-6">
                                                <select class="form-select form-select-sm provider-select" name="provider_profile_id" @disabled(!$isPaid) style="border-radius: 8px;">
                                                    <option value="">{{ __('Choose provider') }}</option>
                                                    @foreach($providers as $provider)
                                                        <option value="{{ $provider->id }}" @selected((int)($item->provider_profile_id ?? 0) === (int)$provider->id || $item->provider_name === $provider->company_name)>
                                                            {{ $provider->company_name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <select class="form-select form-select-sm technician-select" name="technician_id" @disabled(!$isPaid) style="border-radius: 8px;">
                                                    <option value="">{{ __('Technician / Delegate') }} ({{ __('Not assigned') }})</option>
                                                    @foreach($technicians as $tech)
                                                        <option value="{{ $tech->id }}" data-provider-id="{{ $tech->provider_profile_id }}" @selected((int)($item->technician_id ?? 0) === (int)$tech->id)>
                                                            {{ $tech->name }} @if($tech->provider_name) ({{ $tech->provider_name }}) @endif
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <select class="form-select form-select-sm emergency-status" name="status_id" required style="border-radius: 8px;">
                                                    @foreach($statuses as $status)
                                                        <option value="{{ $status->id }}" data-code="{{ $status->code }}" @selected($item->status_code === $status->code)>
                                                            {{ $status->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <input type="number" step=".01" min="0" max="9999999999.99" name="gross_amount" class="form-control form-control-sm gross-amount font-monospace" placeholder="{{ __('Final amount for commission') }}" style="border-radius: 8px;">
                                            </div>
                                            <div class="col-12">
                                                <input name="note" maxlength="2000" class="form-control form-control-sm" placeholder="{{ __('Internal note') }}" style="border-radius: 8px;">
                                            </div>
                                        </div>
                                    </form>
                                    @endadminCan

                                    <div class="d-flex justify-content-between align-items-center gap-1 mt-2 pt-1 border-top">
                                        @adminCan('admin.emergencies.update', 'PUT')
                                        <button type="submit" form="dispatch-form-{{ $item->id }}" class="btn btn-sm btn-brand px-3 py-1 shadow-sm d-inline-flex align-items-center gap-1" style="border-radius: 8px;">
                                            <i class="fa-solid fa-check"></i>
                                            <span>{{ __('Save dispatch update') }}</span>
                                        </button>
                                        @endadminCan

                                        @adminCan('admin.emergencies.destroy', 'DELETE')
                                        @include('admin.partials.delete-button', ['action' => route('admin.emergencies.destroy', $item->id)])
                                        @endadminCan
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <div class="mb-2"><i class="fa-solid fa-triangle-exclamation fa-2x text-muted opacity-50"></i></div>
                                <div class="fw-semibold">{{ __('No emergency requests found') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())
            <div class="mt-4 pt-3 border-top">
                {{ $requests->links() }}
            </div>
        @endif
    </div>
</main>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.emergency-status').forEach((select) => {
    const form = select.closest('form');
    const amount = form.querySelector('.gross-amount');
    const sync = () => {
        const code = select.options[select.selectedIndex]?.dataset.code;
        amount.required = code === 'resolved';
        amount.placeholder = amount.required ? @json(__('Final amount for commission')) : @json(__('Optional final amount'));
    };
    select.addEventListener('change', sync);
    sync();
});

document.querySelectorAll('form').forEach((form) => {
    const provSelect = form.querySelector('.provider-select');
    const techSelect = form.querySelector('.technician-select');
    if (!provSelect || !techSelect) return;

    provSelect.addEventListener('change', () => {
        const provId = provSelect.value;
        Array.from(techSelect.options).forEach((opt) => {
            if (!opt.value) return;
            const techProvId = opt.getAttribute('data-provider-id');
            opt.hidden = provId && techProvId && techProvId !== provId;
        });
        const curOpt = techSelect.selectedOptions[0];
        if (curOpt && curOpt.hidden) {
            techSelect.value = '';
        }
    });

    techSelect.addEventListener('change', () => {
        const selected = techSelect.selectedOptions[0];
        const techProvId = selected?.getAttribute('data-provider-id');
        if (techProvId && !provSelect.value) {
            provSelect.value = techProvId;
        }
    });
});
</script>
@endpush
