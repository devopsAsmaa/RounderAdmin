@extends('layouts.admin')
@section('title', __('Admin platform wallet').' · Rounder')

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
    .card-kpi-orange {
        border-top: 3.5px solid var(--orange) !important;
    }
</style>

<main class="container-xxl px-3 px-lg-4 py-4">
    {{-- Header & Title --}}
    <div class="mb-4">
        <h1 class="h3 fw-bold text-dark mb-1 d-flex align-items-center gap-2">
            <i class="fa-solid fa-vault text-orange" style="color: #FB822F;"></i>
            {{ __('Admin platform wallet') }}
        </h1>
        <p class="text-secondary small mb-0">
            {{ __('Financial overview of platform commissions, collected order volumes, provider payouts, and retained liquidity.') }}
        </p>
    </div>

    {{-- 4 Core Platform Financial Dimension Cards --}}
    <div class="row g-3 mb-4">
        {{-- Dimension 1: Admin Total Commissions --}}
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100 card-kpi-orange" style="background: linear-gradient(135deg, #fffaf5 0%, #fff 100%);">
                <div class="card-body p-3 p-lg-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="small fw-bold" style="color: #FB822F;">{{ __('Total admin commissions') }}</span>
                            <span class="rounded-circle p-2 badge-orange">
                                <i class="fa-solid fa-percent fs-5"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold" style="color: #FB822F;">{{ number_format($kpis['total_admin_commissions'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted small mt-2">
                        {{ __('Platform net earnings from all service and emergency orders') }}
                    </div>
                </div>
            </div>
        </div>

        {{-- Dimension 2: Total Orders Volume --}}
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-lg-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-secondary small fw-semibold">{{ __('Total orders volume') }}</span>
                            <span class="rounded-circle p-2 bg-primary-subtle text-primary">
                                <i class="fa-solid fa-cash-register fs-5"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-dark">{{ number_format($kpis['total_orders_volume'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted small mt-2">
                        {{ __('Total gross order amounts completed across platform (:count orders)', ['count' => $kpis['orders_count']]) }}
                    </div>
                </div>
            </div>
        </div>

        {{-- Dimension 3: Total Transferred to Providers --}}
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-lg-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-secondary small fw-semibold">{{ __('Total payouts to providers') }}</span>
                            <span class="rounded-circle p-2 bg-success-subtle text-success">
                                <i class="fa-solid fa-money-bill-transfer fs-5"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-success">{{ number_format($kpis['total_transfers_to_providers'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted small mt-2">
                        {{ __('Total sent via bank transfers with receipts (:count transfers)', ['count' => $kpis['transfers_count']]) }}
                    </div>
                </div>
            </div>
        </div>

        {{-- Dimension 4: Remaining from Orders after Commissions and Transfers --}}
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100" style="background: linear-gradient(135deg, #f8fbf9 0%, #fff 100%); border-top: 3.5px solid #198754 !important;">
                <div class="card-body p-3 p-lg-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-success small fw-bold">{{ __('Remaining from orders after payouts') }}</span>
                            <span class="rounded-circle p-2 bg-success-subtle text-success">
                                <i class="fa-solid fa-coins fs-5"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-dark">{{ number_format($kpis['providers_remaining_due'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted small mt-2">
                        {{ __('Order funds remaining due to providers before next payout cycle') }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Dual Tables: Recent Transfers & Recent Orders --}}
    <div class="row g-4">
        {{-- Recent Payout Transfers --}}
        <div class="col-lg-6">
            <div class="panel p-3 p-lg-4 shadow-sm h-100" style="border-radius: 16px; background: #fff;">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        <i class="fa-solid fa-money-bill-transfer text-orange" style="color: #FB822F;"></i>
                        {{ __('Recent bank payouts') }}
                    </h5>
                    <a href="{{ route('admin.providers.transfers.index') }}" class="btn btn-sm btn-outline-secondary">
                        {{ __('View all') }} <i class="fa-solid fa-arrow-left ms-1"></i>
                    </a>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('Provider') }}</th>
                                <th class="text-end">{{ __('Amount') }}</th>
                                <th>{{ __('Date') }}</th>
                                <th class="text-center">{{ __('Receipt') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentTransfers as $transfer)
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark small">{{ $transfer->providerProfile?->company_name ?? '—' }}</div>
                                        @if($transfer->reference_number)
                                            <span class="text-muted" style="font-size: 0.72rem;">#{{ $transfer->reference_number }}</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex align-items-baseline justify-content-end gap-1">
                                            <span class="fw-bold text-success">{{ number_format($transfer->amount, 2) }}</span>
                                            <span class="text-secondary small">{{ __('SAR') }}</span>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="small text-muted">{{ $transfer->transfer_date?->format('Y-m-d') }}</span>
                                    </td>
                                    <td class="text-center">
                                        @if($transfer->receipt_photo_path)
                                            <a href="{{ $transfer->receipt_url }}" target="_blank" class="badge bg-primary-subtle text-primary border text-decoration-none">
                                                <i class="fa-solid fa-image me-0.5"></i> {{ __('Receipt') }}
                                            </a>
                                        @else
                                            <span class="text-muted small">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4 small">
                                        {{ __('No bank transfer entries recorded yet.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        {{-- Recent Completed Orders with Platform Commissions --}}
        <div class="col-lg-6">
            <div class="panel p-3 p-lg-4 shadow-sm h-100" style="border-radius: 16px; background: #fff;">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                        <i class="fa-solid fa-cash-register text-primary"></i>
                        {{ __('Recent completed orders') }}
                    </h5>
                    <a href="{{ route('admin.providers.commissions.index') }}" class="btn btn-sm btn-outline-secondary">
                        {{ __('View all') }} <i class="fa-solid fa-arrow-left ms-1"></i>
                    </a>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('Order') }}</th>
                                <th>{{ __('Provider') }}</th>
                                <th class="text-end">{{ __('Order amount') }}</th>
                                <th class="text-end">{{ __('Commission') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($recentOrders as $order)
                                <tr>
                                    <td>
                                        @if($order->booking_id)
                                            <span class="badge bg-primary-subtle text-primary border">#{{ $order->booking_id }}</span>
                                        @elseif($order->emergency_request_id)
                                            <span class="badge bg-warning-subtle text-warning-emphasis border">
                                                <i class="fa-solid fa-bolt me-0.5"></i> {{ $order->emergencyRequest?->reference ?: '#'.$order->emergency_request_id }}
                                            </span>
                                        @else
                                            <span class="text-muted small">#{{ $order->id }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="small fw-semibold text-dark text-truncate" style="max-width: 130px;">
                                            {{ $order->providerProfile?->company_name ?? '—' }}
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex align-items-baseline justify-content-end gap-1">
                                            <span class="text-dark small fw-semibold">{{ number_format($order->gross_amount, 2) }}</span>
                                            <span class="text-secondary small" style="font-size: 0.72rem;">{{ __('SAR') }}</span>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex align-items-baseline justify-content-end gap-1">
                                            <span class="fw-bold small" style="color: #FB822F;">
                                                {{ number_format($order->commission_amount, 2) }}
                                            </span>
                                            <span class="text-secondary small" style="font-size: 0.72rem;">{{ __('SAR') }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4 small">
                                        {{ __('No financial entries are recorded yet.') }}
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>
@endsection
