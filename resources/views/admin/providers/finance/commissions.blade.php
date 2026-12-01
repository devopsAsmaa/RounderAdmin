@extends('layouts.admin')
@section('title', __('Detailed commissions ledger').' · Rounder')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/vendor/select2/select2.min.css') }}?v=4.1.0">
<link rel="stylesheet" href="{{ asset('assets/vendor/select2/select2-bootstrap-5-theme.rtl.min.css') }}?v=1.3.0">
<style>
.select2-container--bootstrap-5 .select2-selection {
    border-radius: 8px !important;
    min-height: 38px;
    padding: 4px 10px;
    border-color: #dee2e6;
    font-size: 0.875rem;
}
.select2-container--bootstrap-5.select2-container--focus .select2-selection,
.select2-container--bootstrap-5.select2-container--open .select2-selection {
    border-color: var(--orange, #fb822f) !important;
    box-shadow: 0 0 0 0.2rem rgba(251, 130, 47, 0.2) !important;
}
.select2-container--bootstrap-5 .select2-dropdown {
    border-radius: 8px !important;
    border-color: #dee2e6;
    box-shadow: 0 10px 25px rgba(0,0,0,0.08);
    font-size: 0.875rem;
}
.select2-container--bootstrap-5 .select2-dropdown .select2-search .select2-search__field {
    border-radius: 6px;
    padding: 6px 10px;
}
.select2-container--bootstrap-5 .select2-results__option--highlighted[aria-selected] {
    background-color: var(--orange, #fb822f) !important;
    color: #fff !important;
}
</style>
@endpush

@section('body')
<style>
    .btn-orange {
        background: var(--orange) !important;
        border-color: var(--orange) !important;
        color: #fff !important;
        box-shadow: 0 3px 10px rgba(251, 130, 47, 0.28) !important;
    }
    .btn-orange:hover {
        background: var(--orange-hover) !important;
        border-color: var(--orange-hover) !important;
        color: #fff !important;
    }
    .badge-orange {
        background: #fff3eb !important;
        color: #d95d08 !important;
        border: 1px solid #ffd4b8 !important;
    }
</style>

<main class="container-xxl px-3 px-lg-4 py-4">
    {{-- Header & Title --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-list-check text-orange" style="color: #FB822F;"></i>
                {{ __('Detailed commissions ledger') }}
            </h1>
            <p class="text-secondary small mb-0">
                {{ __('Comprehensive record of all commission entries and calculations linked to service orders and emergencies.') }}
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="{{ route('admin.providers.commissions.export', request()->query()) }}"
               class="btn btn-outline-success px-3 py-2 fw-semibold d-inline-flex align-items-center gap-2 shadow-sm"
               style="border-radius: 10px;"
               title="{{ __('Export to Excel') }}">
                <i class="fa-solid fa-file-excel"></i>
                <span>{{ __('Export Excel') }}</span>
            </a>
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Top Wallet & Commissions KPI Cards ("اللي في المحفظة دلوقتي") --}}
    <div class="row g-3 mb-4">
        @if(($walletSummary['mode'] ?? 'platform') === 'provider')
            {{-- Provider Filtered Mode --}}
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #fed7aa !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Current wallet balance') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #fff7ed; color: #ea580c; font-size: 1.15rem;">
                            <i class="fa-solid fa-wallet"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1" style="color: #ea580c;">
                        {{ number_format($walletSummary['current_wallet_balance'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small text-truncate" title="{{ $walletSummary['provider_name'] }}">
                        {{ __('Remaining dues in wallet for') }} <strong class="text-dark">{{ $walletSummary['provider_name'] }}</strong>
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #dce8e4 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Platform commissions') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #f0fdfa; color: #0d9488; font-size: 1.15rem;">
                            <i class="fa-solid fa-percent"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1" style="color: #0d9488;">
                        {{ number_format($walletSummary['total_commissions'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small">
                        {{ __('Total commissions earned from this provider') }}
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #dce8e4 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Total orders volume') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: rgba(2, 51, 62, 0.08); color: var(--petrol); font-size: 1.15rem;">
                            <i class="fa-solid fa-clipboard-list"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1 text-dark">
                        {{ number_format($walletSummary['total_gross'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small">
                        {{ __('Gross orders value performed by provider') }}
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #dce8e4 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Transfers paid to provider') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #eef8f4; color: #0e6c51; font-size: 1.15rem;">
                            <i class="fa-solid fa-paper-plane"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1 text-success">
                        {{ number_format($walletSummary['total_transfers'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small">
                        {{ __('Total bank payouts transferred so far') }}
                    </div>
                </div>
            </div>
        @else
            {{-- Platform Overview Mode --}}
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #ccfbf1 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Current platform liquidity') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #f0fdfa; color: #0d9488; font-size: 1.15rem;">
                            <i class="fa-solid fa-wallet"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1" style="color: #0d9488;">
                        {{ number_format($walletSummary['platform_liquidity'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small">
                        {{ __('Cash available in platform wallet after transfers') }}
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #fed7aa !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Admin commissions profit') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #fff7ed; color: #ea580c; font-size: 1.15rem;">
                            <i class="fa-solid fa-percent"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1" style="color: #ea580c;">
                        {{ number_format($walletSummary['total_commission'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small" style="font-size: 0.74rem;">
                        {{ __('Settled:') }} <strong>{{ number_format($walletSummary['settled_commission'] ?? 0, 2) }}</strong> · {{ __('Pending:') }} <strong>{{ number_format($walletSummary['pending_commission'] ?? 0, 2) }}</strong> {{ __('SAR') }}
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #dce8e4 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Providers remaining dues') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: rgba(2, 51, 62, 0.08); color: var(--petrol); font-size: 1.15rem;">
                            <i class="fa-solid fa-users"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1" style="color: var(--petrol);">
                        {{ number_format($walletSummary['providers_remaining_due'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small">
                        {{ __('Net dues in provider wallets pending payout') }}
                    </div>
                </div>
            </div>

            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm p-3 h-100" style="border-radius: 16px; background: #fff; border: 1.5px solid #dce8e4 !important;">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Transfers paid to providers') }}</span>
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #eef8f4; color: #0e6c51; font-size: 1.15rem;">
                            <i class="fa-solid fa-paper-plane"></i>
                        </div>
                    </div>
                    <div class="h3 fw-bold mb-1 text-success">
                        {{ number_format($walletSummary['total_transfers'] ?? 0, 2) }}
                        <span class="small fw-normal text-secondary" style="font-size: 0.85rem;">{{ __('SAR') }}</span>
                    </div>
                    <div class="text-muted small">
                        {{ __('Documented bank transfers paid out') }}
                    </div>
                </div>
            </div>
        @endif
    </div>

    @include('admin.partials.feedback')

    {{-- Filters Card --}}
    <div class="panel p-3 p-lg-4 shadow-sm mb-4" style="border-radius: 16px; background: #fff;">
        <form method="get" action="{{ route('admin.providers.commissions.index') }}">
            <div class="row g-3">
                {{-- Quick Search --}}
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold text-secondary">{{ __('Quick search') }}</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0 text-muted">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </span>
                        <input type="text" name="q" class="form-control border-start-0"
                               value="{{ request('q') }}"
                               placeholder="{{ __('Order #, reference, provider name...') }}">
                    </div>
                </div>

                {{-- Select Provider --}}
                <div class="col-12 col-sm-6 col-md-3">
                    <label class="form-label small fw-semibold text-secondary">{{ __('Service provider') }}</label>
                    <select name="provider_id" class="form-select select2-provider">
                        <option value="">{{ __('All providers') }}</option>
                        @foreach($providersList as $p)
                            <option value="{{ $p->id }}" {{ request('provider_id') == $p->id ? 'selected' : '' }}>
                                {{ $p->company_name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Status --}}
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold text-secondary">{{ __('Commission status') }}</label>
                    <select name="status" class="form-select">
                        <option value="all">{{ __('All') }}</option>
                        <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>{{ __('Pending') }}</option>
                        <option value="settled" {{ request('status') === 'settled' ? 'selected' : '' }}>{{ __('Settled') }}</option>
                        <option value="reversed" {{ request('status') === 'reversed' ? 'selected' : '' }}>{{ __('Reversed') }}</option>
                    </select>
                </div>

                {{-- Order Type --}}
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-secondary">{{ __('Order type') }}</label>
                    <select name="type" class="form-select">
                        <option value="">{{ __('All types') }}</option>
                        <option value="booking" {{ request('type') === 'booking' ? 'selected' : '' }}>{{ __('Regular service order') }}</option>
                        <option value="emergency" {{ request('type') === 'emergency' ? 'selected' : '' }}>{{ __('Emergency request') }}</option>
                    </select>
                </div>

                {{-- Date From --}}
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-secondary">{{ __('Date from') }}</label>
                    <input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}">
                </div>

                {{-- Date To --}}
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold text-secondary">{{ __('Date to') }}</label>
                    <input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}">
                </div>

                {{-- Actions --}}
                <div class="col-12 col-md-6 d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-orange px-4 fw-semibold shadow-sm">
                        <i class="fa-solid fa-filter me-1"></i> {{ __('Apply filter') }}
                    </button>
                    @if(request()->anyFilled(['q', 'provider_id', 'status', 'type', 'date_from', 'date_to']))
                        <a href="{{ route('admin.providers.commissions.index') }}" class="btn btn-light border text-secondary">
                            <i class="fa-solid fa-rotate-left me-1"></i> {{ __('Reset') }}
                        </a>
                    @endif
                </div>
            </div>
        </form>

        {{-- Filtered Results Summary --}}
        <div class="d-flex flex-wrap align-items-center gap-3 pt-3 mt-3 border-top">
            <span class="text-secondary small fw-semibold">{{ __('Total results:') }}</span>
            <span class="badge bg-light text-dark border px-3 py-2 fw-semibold">
                {{ __('Entries count:') }} <strong class="ms-1">{{ $filteredTotals['count'] }}</strong>
            </span>
            <span class="badge bg-light text-dark border px-3 py-2 fw-semibold">
                {{ __('Orders value:') }} <strong class="ms-1">{{ number_format($filteredTotals['gross'], 2) }} {{ __('SAR') }}</strong>
            </span>
            <span class="badge badge-orange px-3 py-2 fw-semibold">
                {{ __('Total commissions:') }} <strong class="ms-1">{{ number_format($filteredTotals['commission'], 2) }} {{ __('SAR') }}</strong>
            </span>
        </div>
    </div>

    {{-- Commissions Table --}}
    <div class="panel p-3 p-lg-4 shadow-sm" style="border-radius: 16px; background: #fff;">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="border-collapse: separate; border-spacing: 0;">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" style="width: 5%;">#</th>
                        <th style="width: 18%;">{{ __('Provider / Company') }}</th>
                        <th style="width: 12%;">{{ __('Linked order') }}</th>
                        <th style="width: 14%;">{{ __('Service / Details') }}</th>
                        <th class="text-end" style="width: 11%;">{{ __('Order amount') }}</th>
                        <th class="text-center" style="width: 7%;">{{ __('Rate') }}</th>
                        <th class="text-end" style="width: 11%;">{{ __('Commission amount') }}</th>
                        <th class="text-center" style="width: 8%;">{{ __('Status') }}</th>
                        <th style="width: 9%;">{{ __('Calculated at') }}</th>
                        <th class="text-center pe-3" style="width: 10%; min-width: 140px;">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($entries as $entry)
                        @php
                            $isBooking = !empty($entry->booking_id);
                            $isEmergency = !empty($entry->emergency_request_id);

                            $serviceName = $entry->booking?->service?->translations?->firstWhere('locale', app()->getLocale())?->name
                                ?? $entry->booking?->service?->code;
                            $emergencyName = $entry->emergencyRequest?->emergencyType?->translations?->firstWhere('locale', app()->getLocale())?->name
                                ?? $entry->emergencyRequest?->reference;

                            $statusCode = $entry->status?->code ?? 'pending';
                        @endphp
                        <tr>
                            <td class="ps-3 text-muted small">
                                {{ ($entries->firstItem() ?? 1) + $loop->index }}
                            </td>
                            <td>
                                <div class="fw-bold text-dark">{{ $entry->providerProfile?->company_name ?? '—' }}</div>
                                @if($entry->providerProfile?->user?->phone)
                                    <div class="small text-muted mt-0.5 d-inline-flex align-items-center gap-1">
                                        <i class="fa-solid fa-phone text-secondary opacity-75" style="font-size: 0.72rem;"></i>
                                        <span dir="ltr">{{ $entry->providerProfile->user->phone }}</span>
                                    </div>
                                @endif
                            </td>
                            <td>
                                @if($isBooking)
                                    <a href="{{ route('admin.service-orders.show', $entry->booking_id) }}"
                                       class="badge bg-primary-subtle text-primary text-decoration-none fs-7 px-2 py-1 border"
                                       title="{{ __('View order details') }}" target="_blank">
                                        <i class="fa-solid fa-clipboard-list me-1"></i> {{ __('Order #') }}{{ $entry->booking_id }}
                                    </a>
                                @elseif($isEmergency)
                                    <span class="badge bg-warning-subtle text-warning-emphasis fs-7 px-2 py-1 border" title="{{ __('Emergency') }}">
                                        <i class="fa-solid fa-bolt me-1"></i> {{ $entry->emergencyRequest?->reference ?: '#'.$entry->emergency_request_id }}
                                    </span>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td>
                                <div class="small fw-semibold text-dark">{{ $serviceName ?? $emergencyName ?? '—' }}</div>
                            </td>
                            <td class="text-end">
                                <div class="d-flex align-items-baseline justify-content-end gap-1">
                                    <span class="fw-semibold text-dark">{{ number_format((float)$entry->gross_amount, 2) }}</span>
                                    <span class="text-secondary small" style="font-size: 0.72rem;">{{ __('SAR') }}</span>
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-light text-secondary border">
                                    {{ number_format((float)$entry->commission_percent_snapshot, 2) }}%
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-flex align-items-baseline justify-content-end gap-1">
                                    <span class="fw-bold text-primary">{{ number_format((float)$entry->commission_amount, 2) }}</span>
                                    <span class="text-secondary small" style="font-size: 0.72rem;">{{ __('SAR') }}</span>
                                </div>
                            </td>
                            <td class="text-center">
                                @if($statusCode === 'settled')
                                    <span class="badge bg-success-subtle text-success px-2 py-1 rounded-pill fw-semibold">
                                        <i class="fa-solid fa-check-double me-1"></i> {{ __('Settled') }}
                                    </span>
                                @elseif($statusCode === 'reversed')
                                    <span class="badge bg-secondary-subtle text-secondary px-2 py-1 rounded-pill fw-semibold">
                                        <i class="fa-solid fa-ban me-1"></i> {{ __('Reversed') }}
                                    </span>
                                @else
                                    <span class="badge badge-orange px-2 py-1 rounded-pill fw-semibold">
                                        <i class="fa-solid fa-clock me-1"></i> {{ __('Pending') }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                <div class="small text-dark">{{ $entry->calculated_at?->format('Y-m-d') ?? '—' }}</div>
                                <div class="text-muted" style="font-size:0.75rem;">{{ $entry->calculated_at?->format('H:i') }}</div>
                            </td>
                            <td class="text-center pe-3 text-nowrap">
                                @if($statusCode === 'settled')
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#revertCommissionModal{{ $entry->id }}" title="{{ __('Cancel settlement') }}">
                                        <i class="fa-solid fa-rotate-left"></i>
                                    </button>
                                @else
                                    <button type="button" class="btn btn-sm btn-orange text-nowrap" data-bs-toggle="modal" data-bs-target="#settleCommissionModal{{ $entry->id }}" title="{{ __('Settle commission') }}">
                                        <i class="fa-solid fa-check me-1"></i> {{ __('Commission collected') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="text-center text-muted py-5">
                                <i class="fa-solid fa-receipt fa-2x mb-2 text-secondary opacity-50"></i>
                                <div>{{ __('No commission entries found matching the filter criteria.') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($entries->isNotEmpty())
                    <tfoot style="border-top: 2px solid #dce8e4; background: #f8faf9;">
                        <tr>
                            <td colspan="4" class="ps-3 py-3 fw-bold text-dark">
                                {{ __('Total on this page') }}: {{ $entries->count() }} {{ __('records') }}
                            </td>
                            <td class="text-end py-3 fw-bold text-dark">
                                {{ number_format($entries->sum('gross_amount'), 2) }} <span class="small fw-normal text-secondary">{{ __('SAR') }}</span>
                            </td>
                            <td></td>
                            <td class="text-end py-3 fw-bold" style="color: var(--petrol);">
                                {{ number_format($entries->sum('commission_amount'), 2) }} <span class="small fw-normal text-secondary">{{ __('SAR') }}</span>
                            </td>
                            <td colspan="3"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        {{-- Pagination --}}
        <div class="mt-4">
            {{ $entries->links() }}
        </div>
    </div>

    {{-- Modals for Commission Settlement & Revert --}}
    @foreach($entries as $entry)
        @php
            $statusCode = $entry->status?->code ?? 'pending';
            $isBooking = !empty($entry->booking_id);
            $isEmergency = !empty($entry->emergency_request_id);
            $serviceName = $entry->booking?->service?->translations?->firstWhere('locale', app()->getLocale())?->name
                ?? $entry->booking?->service?->code;
            $emergencyName = $entry->emergencyRequest?->emergencyType?->translations?->firstWhere('locale', app()->getLocale())?->name
                ?? $entry->emergencyRequest?->reference;
        @endphp

        @if($statusCode === 'settled')
            <div class="modal fade" id="revertCommissionModal{{ $entry->id }}" tabindex="-1" aria-labelledby="revertModalLabel{{ $entry->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <div class="modal-header border-bottom pb-3">
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle bg-warning-subtle text-warning d-flex align-items-center justify-content-center" style="width: 40px; height: 40px; flex-shrink: 0;">
                                    <i class="fa-solid fa-rotate-left fs-5"></i>
                                </div>
                                <div>
                                    <h6 class="modal-title fw-bold mb-0 text-dark">{{ __('Revert commission status') }}</h6>
                                    <span class="text-muted small">{{ __('Mark this commission as pending again') }}</span>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <form method="post" action="{{ route('admin.providers.commissions.toggle-status', $entry->id) }}">
                            @csrf
                            <div class="modal-body py-3">
                                <p class="text-secondary small mb-3">
                                    {{ __('Are you sure you want to mark this commission as pending?') }}
                                </p>
                                <div class="p-3 rounded-3 bg-light border">
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="text-muted small">{{ __('Provider / Company') }}:</span>
                                        <strong class="text-dark">{{ $entry->providerProfile?->company_name ?? '—' }}</strong>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="text-muted small">{{ __('Linked order') }}:</span>
                                        <span class="badge bg-primary-subtle text-primary border">
                                            @if($isBooking) {{ __('Order #') }}{{ $entry->booking_id }} @elseif($isEmergency) {{ $emergencyName }} @else #{{ $entry->id }} @endif
                                        </span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="text-muted small">{{ __('Commission amount') }}:</span>
                                        <strong class="text-danger">{{ number_format($entry->commission_amount, 2) }} {{ __('SAR') }}</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="modal-footer border-top pt-2">
                                <button type="button" class="btn btn-sm btn-light border px-3" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-sm btn-outline-danger px-3">
                                    <i class="fa-solid fa-rotate-left me-1"></i> {{ __('Revert to pending') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @else
            <div class="modal fade" id="settleCommissionModal{{ $entry->id }}" tabindex="-1" aria-labelledby="settleModalLabel{{ $entry->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <div class="modal-header border-bottom pb-3">
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; flex-shrink: 0; background: #fff0e6; color: #FB822F;">
                                    <i class="fa-solid fa-receipt fs-5"></i>
                                </div>
                                <div>
                                    <h6 class="modal-title fw-bold mb-0 text-dark">{{ __('Confirm commission receipt') }}</h6>
                                    <span class="text-muted small">{{ __('Record commission as paid and settled') }}</span>
                                </div>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <form method="post" action="{{ route('admin.providers.commissions.toggle-status', $entry->id) }}">
                            @csrf
                            <div class="modal-body py-3">
                                <div class="p-3 rounded-3 bg-light border mb-3">
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="text-muted small">{{ __('Provider / Company') }}:</span>
                                        <strong class="text-dark">{{ $entry->providerProfile?->company_name ?? '—' }}</strong>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="text-muted small">{{ __('Linked order') }}:</span>
                                        <span class="badge bg-primary-subtle text-primary border">
                                            @if($isBooking)
                                                {{ __('Order #') }}{{ $entry->booking_id }}
                                            @elseif($isEmergency)
                                                {{ $emergencyName }}
                                            @else
                                                #{{ $entry->id }}
                                            @endif
                                        </span>
                                    </div>
                                    @if($serviceName)
                                        <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                            <span class="text-muted small">{{ __('Service / Details') }}:</span>
                                            <span class="text-dark">{{ $serviceName }}</span>
                                        </div>
                                    @endif
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="text-muted small">{{ __('Order amount') }}:</span>
                                        <span class="text-dark fw-semibold">{{ number_format($entry->gross_amount, 2) }} {{ __('SAR') }}</span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center mb-2 pb-1 border-bottom">
                                        <span class="text-muted small">{{ __('Rate') }}:</span>
                                        <span class="badge bg-light text-dark border">{{ number_format($entry->commission_percent_snapshot, 2) }}%</span>
                                    </div>
                                    <div class="d-flex justify-content-between align-items-center pt-1">
                                        <span class="fw-bold text-dark">{{ __('Commission amount') }}:</span>
                                        <span class="fw-bold fs-5" style="color: #FB822F;">
                                            {{ number_format($entry->commission_amount, 2) }} {{ __('SAR') }}
                                        </span>
                                    </div>
                                </div>
                                <div class="alert alert-light border py-2 px-3 small text-secondary mb-0 d-flex align-items-center gap-2">
                                    <i class="fa-solid fa-circle-info" style="color: #FB822F;"></i>
                                    <span>{{ __('Will be deducted from outstanding dues and marked as settled.') }}</span>
                                </div>
                            </div>
                            <div class="modal-footer border-top pt-2">
                                <button type="button" class="btn btn-sm btn-light border px-3" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                                <button type="submit" class="btn btn-sm btn-orange px-4">
                                    <i class="fa-solid fa-check me-1"></i> {{ __('Confirm receipt') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    @endforeach
</main>
@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('assets/vendor/select2/select2.min.js') }}"></script>
<script>
$(document).ready(function () {
    const isRtl = $('html').attr('dir') === 'rtl';

    $('.select2-provider').select2({
        theme: 'bootstrap-5',
        dir: isRtl ? 'rtl' : 'ltr',
        placeholder: "{{ __('All providers') }}",
        allowClear: true,
        width: '100%',
        language: {
            noResults: function () {
                return "{{ __('No results found') }}";
            },
            searching: function () {
                return "{{ __('Searching...') }}";
            }
        }
    });
});
</script>
@endpush
