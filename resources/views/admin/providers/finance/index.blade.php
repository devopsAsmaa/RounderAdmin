@extends('layouts.admin')
@section('title', __('Provider wallets').' · Rounder')

@section('body')
<style>
    .nav-pills-orange .nav-link.active {
        background: var(--orange) !important;
        color: #fff !important;
        box-shadow: 0 4px 14px rgba(251, 130, 47, 0.35) !important;
        border-color: var(--orange) !important;
    }
    .nav-pills-orange .nav-link {
        color: var(--petrol);
        background: #fff;
        border: 1px solid #dce6e3;
        transition: all .15s ease;
    }
    .nav-pills-orange .nav-link:hover:not(.active) {
        background: #fff8f3;
        color: var(--orange);
        border-color: #ffd4b8;
    }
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
    .card-kpi-orange {
        border-top: 3.5px solid var(--orange) !important;
    }
    .filter-dues-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.65rem;
        padding: 0.45rem 1rem;
        border-radius: 50rem;
        background: #f8fafb;
        border: 1.5px solid #dce6e3;
        transition: all 0.2s ease;
        user-select: none;
    }
    .filter-dues-pill:hover {
        border-color: #ffd4b8;
        background: #fff8f3;
    }
    .filter-dues-pill.active {
        background: #fff3eb !important;
        border-color: var(--orange) !important;
        box-shadow: 0 2px 8px rgba(251, 130, 47, 0.18) !important;
    }
    .filter-dues-pill .form-check-input {
        cursor: pointer;
        width: 2.1rem;
        height: 1.15rem;
    }
    .filter-dues-pill .form-check-input:checked {
        background-color: var(--orange) !important;
        border-color: var(--orange) !important;
    }
</style>

<main class="container-xxl px-3 px-lg-4 py-4">
    {{-- Header & Title --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-wallet text-orange" style="color: #FB822F;"></i>
                {{ __('Provider wallets & balances') }}
            </h1>
            <p class="text-secondary small mb-0">
                {{ __('Monitor provider balances: total orders, commissions, net provider amounts, bank payouts, and remaining wallet balance.') }}
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('admin.providers.finance.export', request()->query()) }}"
               class="btn btn-outline-success px-3 py-2 fw-semibold d-inline-flex align-items-center gap-2 shadow-sm"
               title="{{ __('Export to Excel') }}">
                <i class="fa-solid fa-file-excel"></i>
                <span>{{ __('Export Excel') }}</span>
            </a>
        </div>
    </div>

    {{-- Alert Status --}}
    @if(session('status'))
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 mb-4" role="alert">
            <i class="fa-solid fa-circle-check fs-5"></i>
            <div>{{ session('status') }}</div>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
        </div>
    @endif

    {{-- Top 5 Financial KPI Cards --}}
    <div class="row g-3 mb-4">
        {{-- 1. Total Orders --}}
        <div class="col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-secondary small fw-semibold">{{ __('Total orders value') }}</span>
                            <span class="rounded-circle p-1.5 bg-primary-subtle text-primary">
                                <i class="fa-solid fa-cash-register"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-dark">{{ number_format($kpis['total_gross'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 0.73rem;">
                        {{ __('Across :count completed orders', ['count' => $kpis['total_orders']]) }}
                    </div>
                </div>
            </div>
        </div>

        {{-- 2. Total Commissions --}}
        <div class="col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-secondary small fw-semibold">{{ __('Total commissions') }}</span>
                            <span class="rounded-circle p-1.5 bg-info-subtle text-info">
                                <i class="fa-solid fa-percent"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-dark">{{ number_format($kpis['total_commission'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 0.73rem;">
                        {{ __('Platform contractual shares') }}
                    </div>
                </div>
            </div>
        </div>

        {{-- 3. Net Providers Due (Orders - Commissions) --}}
        <div class="col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-secondary small fw-semibold text-truncate" title="{{ __('Net provider dues') }}">{{ __('Net provider dues') }}</span>
                            <span class="rounded-circle p-1.5 bg-secondary-subtle text-secondary">
                                <i class="fa-solid fa-scale-balanced"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-dark">{{ number_format($kpis['total_net'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 0.73rem;">
                        {{ __('Gross orders minus commissions') }}
                    </div>
                </div>
            </div>
        </div>

        {{-- 4. Total Payout Transfers --}}
        <div class="col-sm-6 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-secondary small fw-semibold">{{ __('Total bank transfers') }}</span>
                            <span class="rounded-circle p-1.5 bg-success-subtle text-success">
                                <i class="fa-solid fa-money-bill-transfer"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-success">{{ number_format($kpis['total_transfers'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 0.73rem;">
                        {{ __('Verified bank payout receipts') }}
                    </div>
                </div>
            </div>
        </div>

        {{-- 5. Remaining Wallet Balance --}}
        <div class="col-sm-12 col-xl">
            <div class="card border-0 shadow-sm rounded-4 h-100 card-kpi-orange" style="background: linear-gradient(135deg, #fffaf5 0%, #fff 100%);">
                <div class="card-body p-3 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-1">
                            <span class="text-orange small fw-bold" style="color: #FB822F;">{{ __('Remaining in provider wallets') }}</span>
                            <span class="rounded-circle p-1.5 badge-orange">
                                <i class="fa-solid fa-wallet"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold" style="color: #FB822F;">{{ number_format($kpis['total_wallets_balance'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted mt-2" style="font-size: 0.73rem;">
                        {{ __('Outstanding balance pending payout') }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Filter & Search Form --}}
    <div class="panel p-3 p-lg-4 shadow-sm mb-4" style="border-radius: 16px; background: #fff;">
        <form method="get" action="{{ route('admin.providers.finance.index') }}" id="financeFilterForm" class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center flex-grow-1 gap-2" style="max-width: 540px;">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    <input type="text" name="q" value="{{ $input['q'] ?? '' }}" class="form-control border-start-0"
                           placeholder="{{ __('Search by company name, contact, phone...') }}">
                    <button type="submit" class="btn btn-orange px-3 fw-semibold">
                        <i class="fa-solid fa-magnifying-glass me-1"></i> {{ __('Search') }}
                    </button>
                </div>
                @if(!empty($input['q']) || !empty($input['has_balance']))
                    <a href="{{ route('admin.providers.finance.index') }}" class="btn btn-outline-secondary px-3" title="{{ __('Reset filters') }}">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>

            <div class="d-flex align-items-center">
                <label class="filter-dues-pill {{ !empty($input['has_balance']) ? 'active' : '' }}" for="hasBalanceCheck">
                    <input class="form-check-input m-0" type="checkbox" name="has_balance" value="1" id="hasBalanceCheck"
                           {{ !empty($input['has_balance']) ? 'checked' : '' }} onchange="document.getElementById('financeFilterForm').submit();">
                    <span class="small fw-semibold text-dark">
                        <i class="fa-solid fa-coins text-warning me-1"></i> {{ __('Providers with remaining balance only') }}
                    </span>
                </label>
            </div>
        </form>
    </div>

    {{-- Providers Wallets Table --}}
    <div class="panel p-3 p-lg-4 shadow-sm" style="border-radius: 16px; background: #fff;">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="border-collapse: separate; border-spacing: 0;">
                <thead class="table-light">
                    <tr>
                        <th style="width: 17%;">{{ __('Provider / Company') }}</th>
                        <th style="width: 13%;">{{ __('Contact & details') }}</th>
                        <th class="text-center" style="width: 9%;">{{ __('Contract rates') }}</th>
                        <th class="text-end" style="width: 11%;">{{ __('Total orders') }}</th>
                        <th class="text-end" style="width: 10%;">{{ __('Total commissions') }}</th>
                        <th class="text-end" style="width: 12%;">{{ __('Net after commissions') }}</th>
                        <th class="text-end" style="width: 11%;">{{ __('Transfers to provider') }}</th>
                        <th class="text-end" style="width: 11%;">{{ __('Remaining in wallet') }}</th>
                        <th class="text-center pe-3" style="width: 6%; min-width: 130px;">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($providers as $row)
                        @php
                            $walletBalance = (float) $row->wallet_balance;
                            $hasBalance = $walletBalance > 0.001;
                        @endphp
                        <tr>
                            {{-- 1. Provider / Company --}}
                            <td>
                                <div class="fw-bold text-dark">{{ $row->company_name ?: ($row->trade_name ?: '—') }}</div>
                                <div class="small text-muted mt-0.5 d-flex align-items-center gap-1.5">
                                    @if($row->contract_reference)
                                        <span class="badge bg-light text-secondary border font-monospace" style="font-size:0.72rem;">
                                            {{ $row->contract_reference }}
                                        </span>
                                    @endif
                                    <span class="font-monospace text-muted opacity-75" style="font-size: 0.72rem;">#{{ $row->provider_id }}</span>
                                </div>
                            </td>

                            {{-- 2. Contact details --}}
                            <td>
                                <div class="text-dark small fw-semibold">{{ $row->contact_name }}</div>
                                @if($row->contact_phone)
                                    <div class="small text-muted mt-0.5 d-inline-flex align-items-center gap-1" dir="ltr">
                                        <i class="fa-solid fa-phone text-secondary opacity-75" style="font-size: 0.72rem;"></i>
                                        <span class="font-monospace">{{ $row->contact_phone }}</span>
                                    </div>
                                @endif
                            </td>

                            {{-- 3. Contract Rates --}}
                            <td class="text-center">
                                <div class="d-inline-flex flex-column gap-1 align-items-center">
                                    <span class="badge bg-light text-dark border px-2 py-0.5 font-monospace" style="font-size: 0.73rem;">
                                        <i class="fa-solid fa-wrench text-secondary opacity-75 me-0.5"></i> {{ number_format((float)($row->service_commission_percent ?? 0), 2) }}%
                                    </span>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2 py-0.5 font-monospace" style="font-size: 0.73rem;">
                                        <i class="fa-solid fa-bolt me-0.5"></i> {{ number_format((float)($row->emergency_commission_percent ?? 0), 2) }}%
                                    </span>
                                </div>
                            </td>

                            {{-- 4. Total Orders (Gross) --}}
                            <td class="text-end">
                                <div class="fw-bold text-dark fs-6">{{ number_format($row->gross_total, 2) }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">
                                    {{ $row->orders_count }} {{ __('order(s)') }}
                                </div>
                            </td>

                            {{-- 5. Total Commissions --}}
                            <td class="text-end">
                                <span class="fw-bold text-secondary fs-6">{{ number_format($row->commission_total, 2) }}</span>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ __('SAR') }}</div>
                            </td>

                            {{-- 6. Net After Commissions (Orders - Commissions) --}}
                            <td class="text-end">
                                <span class="fw-bold text-primary fs-6">{{ number_format($row->net_total, 2) }}</span>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ __('SAR') }}</div>
                            </td>

                            {{-- 7. Transfers to Provider --}}
                            <td class="text-end">
                                <span class="fw-bold text-success fs-6">{{ number_format($row->transfers_total, 2) }}</span>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ __('SAR') }}</div>
                            </td>

                            {{-- 8. Remaining in Provider Wallet --}}
                            <td class="text-end">
                                @if($hasBalance)
                                    <span class="badge badge-orange fs-7 px-2.5 py-1.5 fw-bold">
                                        {{ number_format($walletBalance, 2) }} {{ __('SAR') }}
                                    </span>
                                @else
                                    <span class="badge bg-success-subtle text-success border border-success-subtle fs-7 px-2 py-1">
                                        <i class="fa-solid fa-check me-0.5"></i> 0.00
                                    </span>
                                @endif
                            </td>

                            {{-- 9. Actions --}}
                            <td class="text-center pe-3 text-nowrap">
                                <button type="button" class="btn btn-sm btn-orange px-3"
                                        data-bs-toggle="modal" data-bs-target="#payoutModal-{{ $row->provider_id }}"
                                        title="{{ __('Record payout transfer') }}">
                                    <i class="fa-solid fa-money-bill-transfer me-1"></i>
                                    <span class="small fw-semibold">{{ __('Transfer') }}</span>
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-5">
                                <i class="fa-solid fa-wallet fa-2x mb-2 text-secondary opacity-50"></i>
                                <div>{{ __('No provider records found matching the search criteria.') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="mt-4">
            {{ $providers->links() }}
        </div>
    </div>

    {{-- Individual Modals: Quick Payout with Preselected Provider & Remaining Balance --}}
    @foreach($providers as $row)
        <div class="modal fade" id="payoutModal-{{ $row->provider_id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" style="max-width: 500px;">
                <div class="modal-content rounded-4 border-0 shadow">
                    <div class="modal-header border-bottom pb-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #fff0e6; color: #FB822F;">
                                <i class="fa-solid fa-money-bill-transfer fs-5"></i>
                            </div>
                            <div>
                                <h6 class="modal-title fw-bold mb-0 text-dark">{{ __('Payout transfer to provider') }}</h6>
                                <span class="text-muted small">{{ $row->company_name ?: ($row->trade_name ?: 'Provider #'.$row->provider_id) }}</span>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <form method="post" action="{{ route('admin.providers.transfers.store') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="provider_profile_id" value="{{ $row->provider_id }}">
                        <div class="modal-body py-3">
                            <div class="p-3 rounded-3 bg-light border mb-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="text-secondary small">{{ __('Net earnings after commissions:') }}</span>
                                    <span class="font-monospace fw-semibold text-dark">{{ number_format($row->net_total, 2) }} {{ __('SAR') }}</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="text-secondary small">{{ __('Previously transferred:') }}</span>
                                    <span class="font-monospace fw-semibold text-success">{{ number_format($row->transfers_total, 2) }} {{ __('SAR') }}</span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                                    <span class="text-dark small fw-bold">{{ __('Current wallet remaining:') }}</span>
                                    <span class="font-monospace fs-6 fw-bold" style="color: #FB822F;">{{ number_format((float)$row->wallet_balance, 2) }} {{ __('SAR') }}</span>
                                </div>
                            </div>

                            <div class="row g-2 mb-3">
                                <div class="col-sm-6">
                                    <label class="form-label small fw-semibold text-dark">{{ __('Transfer amount') }} ({{ __('SAR') }}) <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0.01" name="amount" value="{{ (float)$row->wallet_balance > 0 ? (float)$row->wallet_balance : '' }}" class="form-control font-monospace" placeholder="0.00" required>
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label small fw-semibold text-dark">{{ __('Transfer date') }} <span class="text-danger">*</span></label>
                                    <input type="date" name="transfer_date" value="{{ date('Y-m-d') }}" class="form-control" required>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-dark">{{ __('Reference / Transaction number') }}</label>
                                <input type="text" name="reference_number" class="form-control" placeholder="e.g. TR-2026-98124">
                            </div>

                            <div class="mb-3">
                                <label class="form-label small fw-semibold text-dark">{{ __('Attach receipt / proof photo') }}</label>
                                <input type="file" name="receipt_photo" class="form-control" accept="image/png,image/jpeg,image/webp,application/pdf">
                                <span class="text-muted" style="font-size: 0.72rem;">{{ __('Allowed: JPG, PNG, WEBP, PDF (Max 5MB)') }}</span>
                            </div>

                            <div class="mb-0">
                                <label class="form-label small fw-semibold text-dark">{{ __('Notes') }}</label>
                                <textarea name="notes" rows="2" class="form-control" placeholder="{{ __('Optional transfer details...') }}"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer border-top pt-2">
                            <button type="button" class="btn btn-sm btn-light border px-3" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn btn-sm btn-orange px-4 fw-semibold">
                                <i class="fa-solid fa-check me-1"></i> {{ __('Save transfer') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
</main>
@endsection
