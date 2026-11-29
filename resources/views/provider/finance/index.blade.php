@extends('layouts.provider')
@section('title', __('Financial accounts and transfers'))

@push('styles')
<style>
    /* ==========================================================================
       Rounder Provider Finance - Premium Dashboard Styling
       ========================================================================== */

    .finance-header-title {
        font-size: 1.65rem;
        font-weight: 800;
        color: #02333E;
        letter-spacing: -0.02em;
    }

    /* KPI Cards Container - Unified cohesive styling */
    .kpi-card {
        border-radius: 16px;
        background: #ffffff;
        transition: transform 0.22s cubic-bezier(0.16, 1, 0.3, 1), box-shadow 0.22s cubic-bezier(0.16, 1, 0.3, 1);
        position: relative;
        overflow: hidden;
        border: 1px solid #e8eff2;
        box-shadow: 0 3px 14px rgba(2, 51, 62, 0.04);
    }
    .kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 22px rgba(2, 51, 62, 0.08);
    }

    /* Top Accent Line for Each Card */
    .kpi-accent-due      { border-top: 3.5px solid #FB822F !important; }
    .kpi-accent-net      { border-top: 3.5px solid #10b981 !important; }
    .kpi-accent-transfers{ border-top: 3.5px solid #0284c7 !important; }
    .kpi-accent-gross    { border-top: 3.5px solid #02333E !important; }
    .kpi-accent-comm     { border-top: 3.5px solid #ea580c !important; }

    /* Metric Badges & Icons */
    .kpi-icon-bubble {
        width: 40px;
        height: 40px;
        border-radius: 12px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        flex-shrink: 0;
    }
    .bubble-due       { background: #fff4ec; color: #FB822F; }
    .bubble-net       { background: #ecfdf5; color: #10b981; }
    .bubble-transfers { background: #f0f9ff; color: #0284c7; }
    .bubble-gross     { background: #edf6f4; color: #02333E; }
    .bubble-comm      { background: #fff7ed; color: #ea580c; }

    .text-orange {
        color: #FB822F !important;
    }

    .kpi-num-main {
        font-size: 1.6rem;
        font-weight: 800;
        line-height: 1.15;
        font-feature-settings: "tnum";
    }
    .kpi-num-curr {
        font-size: 0.8rem;
        font-weight: 700;
        color: #64748b;
        margin-inline-start: 3px;
    }

    .kpi-footer-pill {
        font-size: 0.76rem;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 20px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        width: fit-content;
    }
    .pill-due-footer       { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }
    .pill-settled-footer   { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .pill-net-footer       { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
    .pill-transfers-footer { background: #f0f9ff; color: #0369a1; border: 1px solid #bae6fd; }
    .pill-gross-footer     { background: #f1f7f6; color: #02333E; border: 1px solid #d0e4e0; }
    .pill-comm-footer      { background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; }

    /* Segmented Navigation Tabs */
    .finance-nav-shell {
        background: #edf4f2;
        padding: 5px;
        border-radius: 16px;
        display: inline-flex;
        gap: 6px;
        border: 1px solid #dce7e4;
    }
    .finance-nav-shell .nav-tab-btn {
        border-radius: 12px;
        font-weight: 700;
        font-size: 0.92rem;
        color: #02333E;
        padding: 10px 22px;
        transition: all 0.18s cubic-bezier(0.16, 1, 0.3, 1);
        border: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        text-decoration: none;
    }
    .finance-nav-shell .nav-tab-btn:hover {
        background: rgba(255, 255, 255, 0.7);
        color: #FB822F;
    }
    .finance-nav-shell .nav-tab-btn.active {
        background: #ffffff;
        color: #02333E;
        box-shadow: 0 4px 14px rgba(2, 51, 62, 0.12);
    }
    .finance-nav-shell .nav-tab-btn.active .counter-pill {
        background: #FB822F !important;
        color: #ffffff !important;
    }
    .counter-pill {
        font-size: 0.74rem;
        font-weight: 800;
        padding: 2px 8px;
        border-radius: 10px;
        background: #dce7e4;
        color: #02333E;
        transition: all 0.18s ease;
    }

    /* Filter Box */
    .finance-filter-card {
        background: #ffffff;
        border: 1px solid #e4ece9;
        border-radius: 16px;
        box-shadow: 0 4px 16px rgba(2, 51, 62, 0.03);
        padding: 1.15rem 1.35rem;
    }

    /* Tables */
    .finance-table-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e4ece9;
        box-shadow: 0 4px 20px rgba(2, 51, 62, 0.04);
        overflow: hidden;
    }
    .finance-table-card .card-header {
        background: #ffffff;
        border-bottom: 1px solid #edf3f1;
        padding: 1.15rem 1.4rem;
    }
    .table-modern thead th {
        background: #f7faf9;
        color: #02333E;
        font-weight: 700;
        font-size: 0.84rem;
        border-bottom: 2px solid #e1ebe8;
        padding: 14px 16px;
        white-space: nowrap;
    }
    .table-modern tbody td {
        padding: 14px 16px;
        font-size: 0.88rem;
        border-bottom: 1px solid #f1f5f4;
        vertical-align: middle;
    }
    .table-modern tbody tr:hover {
        background-color: #f8fcfa;
    }
    .table-modern tfoot td {
        background: #f7faf9;
        font-weight: 800;
        border-top: 2px solid #dce8e4;
        padding: 14px 16px;
        font-size: 0.9rem;
    }

    .pill-ref-badge {
        background: #f3f7f6;
        color: #02333E;
        border: 1px solid #d6e4e0;
        font-size: 0.82rem;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 8px;
    }

    .val-positive {
        color: #059669;
        font-weight: 800;
        font-size: 1.05rem;
    }

    .receipt-preview-img {
        max-height: 520px;
        width: auto;
        max-width: 100%;
        object-fit: contain;
        background: #ffffff;
    }
</style>
@endpush

@section('body')
<div class="container-fluid px-0 py-2">
    {{-- Header with Excel Export Button --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="finance-header-title mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-coins text-rounder-orange" style="color: #FB822F;"></i>
                {{ __('Financial accounts and transfers') }}
            </h1>
            <p class="text-secondary small mb-0">
                {{ __('Track your earnings, platform commissions, wallet dues, and received bank transfer receipts.') }}
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('provider.finance.export', array_merge(request()->query(), ['tab' => $activeTab])) }}"
               class="btn btn-outline-success px-3 py-2 rounded-3 fw-bold d-inline-flex align-items-center gap-2 shadow-sm"
               title="{{ __('Export to Excel') }}">
                <i class="fa-solid fa-file-excel"></i>
                <span>{{ __('Export Excel') }}</span>
            </a>
        </div>
    </div>

    {{-- Top 5 Metric Cards (Unified, Balanced Financial Metrics) --}}
    <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-5 g-3 mb-4 align-items-stretch">
        {{-- 1. المتبقي المستحق لك --}}
        <div class="col">
            <div class="card kpi-card kpi-accent-due h-100 p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Remaining payout dues') }}</span>
                        <div class="kpi-icon-bubble bubble-due">
                            <i class="fa-solid fa-wallet"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-1 mt-1">
                        <span class="kpi-num-main text-orange">{{ number_format($totals['wallet_balance'], 2) }}</span>
                        <span class="kpi-num-curr">{{ __('SAR') }}</span>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-top border-warning-subtle">
                    @if($totals['wallet_balance'] > 0)
                        <div class="kpi-footer-pill pill-due-footer">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            <span>{{ __('Due for payout') }}</span>
                        </div>
                    @else
                        <div class="kpi-footer-pill pill-settled-footer">
                            <i class="fa-solid fa-circle-check"></i>
                            <span>{{ __('Settled payout') }}</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- 2. صافي أرباح المزود --}}
        <div class="col">
            <div class="card kpi-card kpi-accent-net h-100 p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Net provider earnings') }}</span>
                        <div class="kpi-icon-bubble bubble-net">
                            <i class="fa-solid fa-hand-holding-dollar"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-1 mt-1">
                        <span class="kpi-num-main text-success">{{ number_format($totals['net'], 2) }}</span>
                        <span class="kpi-num-curr">{{ __('SAR') }}</span>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-top border-success-subtle">
                    <div class="kpi-footer-pill pill-net-footer">
                        <i class="fa-solid fa-shield-check"></i>
                        <span>{{ __('After commission deduction') }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- 3. إجمالي ما تم تحويله لك --}}
        <div class="col">
            <div class="card kpi-card kpi-accent-transfers h-100 p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Total transferred to your bank') }}</span>
                        <div class="kpi-icon-bubble bubble-transfers">
                            <i class="fa-solid fa-money-bill-transfer"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-1 mt-1">
                        <span class="kpi-num-main text-primary">{{ number_format($totals['transfers'], 2) }}</span>
                        <span class="kpi-num-curr">{{ __('SAR') }}</span>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-top border-primary-subtle">
                    <div class="kpi-footer-pill pill-transfers-footer">
                        <i class="fa-solid fa-building-columns"></i>
                        <span>{{ $totals['transfers_count'] }} {{ __('bank transfers received') }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- 4. إجمالي مبالغ الطلبات --}}
        <div class="col">
            <div class="card kpi-card kpi-accent-gross h-100 p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Total order amounts') }}</span>
                        <div class="kpi-icon-bubble bubble-gross">
                            <i class="fa-solid fa-file-invoice-dollar"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-1 mt-1">
                        <span class="kpi-num-main text-dark">{{ number_format($totals['gross'], 2) }}</span>
                        <span class="kpi-num-curr">{{ __('SAR') }}</span>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-top border-secondary-subtle">
                    <div class="kpi-footer-pill pill-gross-footer">
                        <i class="fa-solid fa-calendar-check"></i>
                        <span>{{ $totals['orders_count'] }} {{ __('completed orders') }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- 5. عمولة المنصة --}}
        <div class="col">
            <div class="card kpi-card kpi-accent-comm h-100 p-3 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="text-secondary small fw-bold">{{ __('Platform commission') }}</span>
                        <div class="kpi-icon-bubble bubble-comm">
                            <i class="fa-solid fa-percent"></i>
                        </div>
                    </div>
                    <div class="d-flex align-items-baseline gap-1 mt-1">
                        <span class="kpi-num-main text-danger">{{ number_format($totals['commission'], 2) }}</span>
                        <span class="kpi-num-curr">{{ __('SAR') }}</span>
                    </div>
                </div>
                <div class="mt-3 pt-2 border-top border-warning-subtle">
                    <div class="kpi-footer-pill pill-comm-footer">
                        <i class="fa-solid fa-circle-check"></i>
                        <span>{{ __('Settled:') }} {{ number_format($totals['settled'], 2) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Segmented Tabs --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
        <div class="finance-nav-shell" role="tablist">
            <a class="nav-tab-btn {{ $activeTab === 'transfers' ? 'active' : '' }}"
               id="transfers-tab"
               href="{{ route('provider.finance.index', array_merge(request()->except('transfers_page', 'entries_page'), ['tab' => 'transfers'])) }}">
                <i class="fa-solid fa-money-bill-transfer text-rounder-orange"></i>
                <span>{{ __('Bank transfers ledger') }}</span>
                <span class="counter-pill">{{ $totals['transfers_count'] }}</span>
            </a>
            <a class="nav-tab-btn {{ $activeTab === 'commissions' ? 'active' : '' }}"
               id="commissions-tab"
               href="{{ route('provider.finance.index', array_merge(request()->except('transfers_page', 'entries_page'), ['tab' => 'commissions'])) }}">
                <i class="fa-solid fa-file-invoice-dollar text-rounder-orange"></i>
                <span>{{ __('Commissions and orders statement') }}</span>
                <span class="counter-pill">{{ $totals['orders_count'] }}</span>
            </a>
        </div>
    </div>

    {{-- Tab Content Container --}}
    <div class="tab-content">
        {{-- ==================== TAB 1: BANK TRANSFERS ==================== --}}
        @if($activeTab === 'transfers')
            <div class="tab-pane fade show active" role="tabpanel">
                {{-- Filter Bar --}}
                <div class="finance-filter-card mb-4">
                    <form method="get" action="{{ route('provider.finance.index') }}" class="row g-2 align-items-end">
                        <input type="hidden" name="tab" value="transfers">
                        <div class="col-md-5 col-lg-4">
                            <label class="form-label small fw-bold text-secondary mb-1">{{ __('Search') }}</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                                <input type="text" name="transfer_q" value="{{ $filters['transfer_q'] ?? ($filters['q'] ?? '') }}"
                                       class="form-control border-start-0" placeholder="{{ __('Search by transfer reference, notes, or amount...') }}">
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3 col-lg-2">
                            <label class="form-label small fw-bold text-secondary mb-1">{{ __('Date from') }}</label>
                            <input type="date" name="transfer_date_from" value="{{ $filters['transfer_date_from'] ?? ($filters['date_from'] ?? '') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-sm-6 col-md-3 col-lg-2">
                            <label class="form-label small fw-bold text-secondary mb-1">{{ __('Date to') }}</label>
                            <input type="date" name="transfer_date_to" value="{{ $filters['transfer_date_to'] ?? ($filters['date_to'] ?? '') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-auto d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1.5 shadow-sm">
                                <i class="fa-solid fa-filter"></i>
                                <span>{{ __('Filter') }}</span>
                            </button>
                            <a href="{{ route('provider.finance.index', ['tab' => 'transfers']) }}" class="btn btn-sm btn-outline-secondary px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1">
                                <i class="fa-solid fa-rotate-left"></i>
                                <span>{{ __('Reset') }}</span>
                            </a>
                            <a href="{{ route('provider.finance.export', array_merge(request()->query(), ['tab' => 'transfers'])) }}"
                               class="btn btn-sm btn-outline-success px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1.5 shadow-sm"
                               title="{{ __('Export to Excel') }}">
                                <i class="fa-solid fa-file-excel text-success"></i>
                                <span>{{ __('Export Excel') }}</span>
                            </a>
                        </div>
                    </form>
                </div>

                {{-- Transfers Table Card --}}
                <div class="finance-table-card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="h6 fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                <i class="fa-solid fa-money-bill-transfer text-rounder-orange"></i>
                                {{ __('Bank transfers ledger') }}
                            </h2>
                            <span class="text-secondary small">{{ __('Official bank transfers paid out from platform to your account with attached receipts.') }}</span>
                        </div>
                        <div class="text-muted small">
                            {{ __('Transfers count:') }} <strong class="text-dark">{{ $filteredTransfers['count'] }}</strong>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-modern align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 5%;">#</th>
                                    <th style="width: 18%;">{{ __('Transferred amount') }}</th>
                                    <th style="width: 18%;">{{ __('Reference number') }}</th>
                                    <th style="width: 14%;">{{ __('Transfer date') }}</th>
                                    <th style="width: 16%;" class="text-center">{{ __('Receipt / Proof') }}</th>
                                    <th style="width: 17%;">{{ __('Notes / Description') }}</th>
                                    <th style="width: 12%;">{{ __('Recorded by') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($transfers as $transfer)
                                    <tr>
                                        <td class="text-muted small fw-bold">#{{ $transfer->id }}</td>
                                        <td>
                                            <div class="d-flex align-items-baseline gap-1">
                                                <span class="val-positive">{{ number_format((float) $transfer->amount, 2) }}</span>
                                                <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                            </div>
                                        </td>
                                        <td>
                                            @if($transfer->reference_number)
                                                <span class="pill-ref-badge font-monospace">
                                                    <i class="fa-solid fa-hashtag text-secondary opacity-75 me-1"></i>{{ $transfer->reference_number }}
                                                </span>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="text-dark fw-bold small d-inline-flex align-items-center gap-1.5">
                                                <i class="fa-regular fa-calendar text-muted"></i>
                                                {{ $transfer->transfer_date?->format('Y-m-d') ?? '—' }}
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            @if($transfer->receipt_photo_path)
                                                @php
                                                    $ext = strtolower(pathinfo($transfer->receipt_photo_path, PATHINFO_EXTENSION));
                                                @endphp
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary px-3 py-1 rounded-pill d-inline-flex align-items-center gap-1.5 shadow-sm"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#receiptModal-{{ $transfer->id }}">
                                                    @if($ext === 'pdf')
                                                        <i class="fa-solid fa-file-pdf text-danger"></i>
                                                        <span class="small fw-bold">{{ __('Open PDF receipt') }}</span>
                                                    @else
                                                        <i class="fa-solid fa-image text-primary"></i>
                                                        <span class="small fw-bold">{{ __('View bank receipt') }}</span>
                                                    @endif
                                                </button>
                                            @else
                                                <span class="badge bg-light text-muted border px-2.5 py-1.5 small">{{ __('No receipt') }}</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if($transfer->notes)
                                                <div class="small text-dark" style="max-width: 250px; word-break: break-word;">
                                                    {{ $transfer->notes }}
                                                </div>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="small text-dark fw-bold">{{ __($transfer->admin?->name ?? 'Platform Administration') }}</div>
                                            <div class="text-muted" style="font-size: 0.74rem;">{{ $transfer->created_at?->format('Y-m-d H:i') }}</div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-5">
                                            <div class="py-4">
                                                <div class="rounded-circle d-inline-flex align-items-center justify-content-center bg-light text-secondary mb-3 shadow-sm" style="width: 68px; height: 68px;">
                                                    <i class="fa-solid fa-money-bill-transfer fa-2x opacity-50 text-rounder-orange"></i>
                                                </div>
                                                <h6 class="fw-bold text-dark mb-1">{{ __('No bank transfer entries recorded yet.') }}</h6>
                                                <p class="text-muted small mb-0">{{ __('When the platform administrators execute payouts to your bank account, transfer receipts will appear here.') }}</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($transfers->count() > 0)
                                <tfoot>
                                    <tr>
                                        <td class="text-dark small">{{ __('Total') }}</td>
                                        <td>
                                            <div class="d-flex align-items-baseline gap-1">
                                                <span class="val-positive">{{ number_format($filteredTransfers['total'], 2) }}</span>
                                                <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                            </div>
                                        </td>
                                        <td colspan="5" class="text-muted small">
                                            {{ __('Transfers count:') }} <strong class="text-dark">{{ $filteredTransfers['count'] }}</strong>
                                        </td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @if($transfers->hasPages())
                        <div class="p-3 border-top bg-light">
                            {{ $transfers->appends(request()->query())->links() }}
                        </div>
                    @endif
                </div>

                {{-- Receipt Lightbox Modals --}}
                @foreach($transfers as $transfer)
                    @if($transfer->receipt_photo_path)
                        @php
                            $ext = strtolower(pathinfo($transfer->receipt_photo_path, PATHINFO_EXTENSION));
                        @endphp
                        <div class="modal fade" id="receiptModal-{{ $transfer->id }}" tabindex="-1" aria-labelledby="receiptModalLabel-{{ $transfer->id }}" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered modal-lg">
                                <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
                                    <div class="modal-header border-bottom py-3 px-4 bg-light">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <div class="rounded-circle d-flex align-items-center justify-content-center bg-white border text-primary shadow-sm" style="width: 42px; height: 42px;">
                                                <i class="fa-solid fa-receipt text-rounder-orange"></i>
                                            </div>
                                            <div>
                                                <h6 class="modal-title fw-bold text-dark mb-0" id="receiptModalLabel-{{ $transfer->id }}">
                                                    {{ __('Bank transfer receipt') }} #{{ $transfer->id }}
                                                </h6>
                                                <span class="text-muted small">
                                                    {{ $transfer->transfer_date?->format('Y-m-d') }}
                                                    @if($transfer->reference_number)
                                                        — {{ __('Reference:') }} <strong>{{ $transfer->reference_number }}</strong>
                                                    @endif
                                                </span>
                                            </div>
                                        </div>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                                    </div>
                                    <div class="modal-body text-center p-3 p-lg-4 bg-white">
                                        @if($ext === 'pdf')
                                            <div class="py-5">
                                                <i class="fa-solid fa-file-pdf fa-4x text-danger mb-3"></i>
                                                <h6 class="fw-bold text-dark mb-3">{{ __('Bank transfer receipt document (PDF)') }}</h6>
                                                <div class="d-flex justify-content-center gap-2">
                                                    <a href="{{ $transfer->receipt_url }}" target="_blank" class="btn btn-primary px-4 py-2 rounded-3 d-inline-flex align-items-center gap-2">
                                                        <i class="fa-solid fa-arrow-up-right-from-square"></i>
                                                        <span>{{ __('Open PDF receipt') }}</span>
                                                    </a>
                                                    <a href="{{ $transfer->receipt_url }}" download class="btn btn-outline-secondary px-3 py-2 rounded-3 d-inline-flex align-items-center gap-2">
                                                        <i class="fa-solid fa-download"></i>
                                                        <span>{{ __('Download') }}</span>
                                                    </a>
                                                </div>
                                            </div>
                                        @else
                                            <div class="p-2 bg-light rounded-3 border d-inline-block shadow-sm mb-3">
                                                <img src="{{ $transfer->receipt_url }}" alt="Bank transfer receipt" class="receipt-preview-img rounded-2" loading="lazy" decoding="async">
                                            </div>
                                        @endif

                                        <div class="d-flex flex-wrap justify-content-between align-items-center bg-light p-3 rounded-3 border text-start">
                                            <div class="d-flex align-items-center gap-3">
                                                <div>
                                                    <span class="text-muted small d-block">{{ __('Transferred amount') }}</span>
                                                    <strong class="text-success fs-5">{{ number_format((float) $transfer->amount, 2) }} {{ __('SAR') }}</strong>
                                                </div>
                                                @if($transfer->reference_number)
                                                    <div class="border-start ps-3">
                                                        <span class="text-muted small d-block">{{ __('Reference number') }}</span>
                                                        <span class="pill-ref-badge font-monospace">{{ $transfer->reference_number }}</span>
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="mt-2 mt-sm-0">
                                                <a href="{{ $transfer->receipt_url }}" target="_blank" download class="btn btn-sm btn-outline-secondary rounded-3 d-inline-flex align-items-center gap-1.5 shadow-sm">
                                                    <i class="fa-solid fa-arrow-down-to-line"></i>
                                                    <span>{{ __('Download') }}</span>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif

        {{-- ==================== TAB 2: COMMISSIONS & ORDERS ==================== --}}
        @if($activeTab === 'commissions')
            <div class="tab-pane fade show active" role="tabpanel">
                {{-- Filter Bar --}}
                <div class="finance-filter-card mb-4">
                    <form method="get" action="{{ route('provider.finance.index') }}" class="row g-2 align-items-end">
                        <input type="hidden" name="tab" value="commissions">
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label small fw-bold text-secondary mb-1">{{ __('Search') }}</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fa-solid fa-magnifying-glass"></i></span>
                                <input type="text" name="entry_q" value="{{ $filters['entry_q'] ?? ($filters['q'] ?? '') }}"
                                       class="form-control border-start-0" placeholder="{{ __('Search by booking ID or emergency reference...') }}">
                            </div>
                        </div>
                        <div class="col-sm-6 col-md-3 col-lg-2">
                            <label class="form-label small fw-bold text-secondary mb-1">{{ __('Status') }}</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="">{{ __('All statuses') }}</option>
                                <option value="settled" {{ ($filters['status'] ?? '') === 'settled' ? 'selected' : '' }}>{{ __('Settled') }}</option>
                                <option value="pending" {{ ($filters['status'] ?? '') === 'pending' ? 'selected' : '' }}>{{ __('Pending') }}</option>
                                <option value="reversed" {{ ($filters['status'] ?? '') === 'reversed' ? 'selected' : '' }}>{{ __('Reversed') }}</option>
                            </select>
                        </div>
                        <div class="col-sm-6 col-md-2 col-lg-2">
                            <label class="form-label small fw-bold text-secondary mb-1">{{ __('Date from') }}</label>
                            <input type="date" name="entry_date_from" value="{{ $filters['entry_date_from'] ?? ($filters['date_from'] ?? '') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-sm-6 col-md-2 col-lg-2">
                            <label class="form-label small fw-bold text-secondary mb-1">{{ __('Date to') }}</label>
                            <input type="date" name="entry_date_to" value="{{ $filters['entry_date_to'] ?? ($filters['date_to'] ?? '') }}" class="form-control form-control-sm">
                        </div>
                        <div class="col-auto d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1.5 shadow-sm">
                                <i class="fa-solid fa-filter"></i>
                                <span>{{ __('Filter') }}</span>
                            </button>
                            <a href="{{ route('provider.finance.index', ['tab' => 'commissions']) }}" class="btn btn-sm btn-outline-secondary px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1">
                                <i class="fa-solid fa-rotate-left"></i>
                                <span>{{ __('Reset') }}</span>
                            </a>
                            <a href="{{ route('provider.finance.export', array_merge(request()->query(), ['tab' => 'commissions'])) }}"
                               class="btn btn-sm btn-outline-success px-3 py-1.5 rounded-3 d-inline-flex align-items-center gap-1.5 shadow-sm"
                               title="{{ __('Export to Excel') }}">
                                <i class="fa-solid fa-file-excel text-success"></i>
                                <span>{{ __('Export Excel') }}</span>
                            </a>
                        </div>
                    </form>
                </div>

                {{-- Statement Table Card --}}
                <div class="finance-table-card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="h6 fw-bold text-dark mb-0 d-flex align-items-center gap-2">
                                <i class="fa-solid fa-file-invoice-dollar text-rounder-orange"></i>
                                {{ __('Commissions and orders statement') }}
                            </h2>
                            <span class="text-secondary small">{{ __('Detailed breakdown of orders, commissions, and net earnings.') }}</span>
                        </div>
                        <div class="text-muted small">
                            {{ __('Orders count:') }} <strong class="text-dark">{{ $filteredEntries['count'] }}</strong>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-modern align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 14%;">{{ __('Reference') }}</th>
                                    <th style="width: 24%;">{{ __('Service / request') }}</th>
                                    <th style="width: 14%;">{{ __('Order amount') }}</th>
                                    <th style="width: 16%;">{{ __('Platform commission') }}</th>
                                    <th style="width: 14%;">{{ __('Net provider amount') }}</th>
                                    <th style="width: 10%;">{{ __('Status') }}</th>
                                    <th style="width: 8%;">{{ __('Calculation date') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($entries as $entry)
                                    @php
                                        $serviceName = $entry->booking?->service?->translations?->firstWhere('locale', app()->getLocale())?->name
                                            ?? $entry->booking?->service?->code;
                                        $requestName = $entry->emergencyRequest?->emergencyType?->translations?->firstWhere('locale', app()->getLocale())?->name
                                            ?? $entry->emergencyRequest?->reference;
                                        $netAmount = (float) $entry->gross_amount - (float) $entry->commission_amount;
                                        $statusClass = match($entry->status?->code) {
                                            'settled' => 'bg-success-subtle text-success border border-success-subtle',
                                            'reversed' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                            default => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
                                        };
                                        $statusLabel = match($entry->status?->code) {
                                            'settled' => __('Settled'),
                                            'reversed' => __('Reversed'),
                                            default => __('Pending'),
                                        };
                                    @endphp
                                    <tr>
                                        <td>
                                            @if($entry->booking_id)
                                                <a href="{{ route('provider.orders.show', $entry->booking_id) }}" class="fw-bold text-decoration-none text-dark d-inline-flex align-items-center gap-1.5">
                                                    <span class="pill-ref-badge">#{{ $entry->booking_id }}</span>
                                                    <i class="fa-solid fa-arrow-up-right-from-square text-secondary" style="font-size: 0.72rem;"></i>
                                                </a>
                                            @else
                                                <span class="pill-ref-badge font-monospace">
                                                    {{ $entry->emergencyRequest?->reference ?? '—' }}
                                                </span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="fw-bold text-dark">{{ $serviceName ?? $requestName ?? '—' }}</div>
                                            <div class="text-muted small mt-0.5">
                                                @if($entry->booking_id)
                                                    <i class="fa-solid fa-calendar-check text-secondary opacity-75 me-1"></i>{{ __('Booking') }}
                                                @else
                                                    <i class="fa-solid fa-triangle-exclamation text-danger opacity-75 me-1"></i>{{ __('Emergency request') }}
                                                @endif
                                            </div>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-dark">{{ number_format((float) $entry->gross_amount, 2) }}</span>
                                            <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-baseline gap-1">
                                                <span class="fw-bold text-danger">{{ number_format((float) $entry->commission_amount, 2) }}</span>
                                                <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                            </div>
                                            <span class="badge bg-light text-secondary border font-monospace" style="font-size: 0.7rem;">{{ number_format((float) $entry->commission_percent_snapshot, 1) }}%</span>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-baseline gap-1">
                                                <span class="val-positive">{{ number_format($netAmount, 2) }}</span>
                                                <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge rounded-pill px-2.5 py-1 small fw-bold {{ $statusClass }}">
                                                {{ $statusLabel }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="text-secondary small font-monospace">{{ $entry->calculated_at?->format('Y-m-d') ?? '—' }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-5">
                                            <div class="py-4">
                                                <div class="rounded-circle d-inline-flex align-items-center justify-content-center bg-light text-secondary mb-3 shadow-sm" style="width: 68px; height: 68px;">
                                                    <i class="fa-solid fa-receipt fa-2x opacity-50 text-rounder-orange"></i>
                                                </div>
                                                <h6 class="fw-bold text-dark mb-1">{{ __('No financial entries are recorded yet.') }}</h6>
                                                <p class="text-muted small mb-0">{{ __('When bookings and emergency services are completed, financial commission calculations will appear here.') }}</p>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($entries->count() > 0)
                                <tfoot>
                                    <tr>
                                        <td colspan="2" class="text-dark small">{{ __('Total') }}</td>
                                        <td>
                                            <span class="fw-bold text-dark">{{ number_format($filteredEntries['gross'], 2) }}</span>
                                            <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-danger">{{ number_format($filteredEntries['commission'], 2) }}</span>
                                            <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                        </td>
                                        <td>
                                            <span class="val-positive">{{ number_format($filteredEntries['net'], 2) }}</span>
                                            <span class="small text-muted fw-bold">{{ __('SAR') }}</span>
                                        </td>
                                        <td colspan="2" class="text-muted small">
                                            {{ __('Orders count:') }} <strong class="text-dark">{{ $filteredEntries['count'] }}</strong>
                                        </td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                    @if($entries->hasPages())
                        <div class="p-3 border-top bg-light">
                            {{ $entries->appends(request()->query())->links() }}
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>
</div>
@endsection
