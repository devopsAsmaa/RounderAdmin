@extends('layouts.admin')
@section('title', __('Service orders').' · Rounder')

@push('styles')
<link rel="stylesheet" href="{{ asset('assets/vendor/select2/select2.min.css') }}?v=4.1.0">
<link rel="stylesheet" href="{{ asset('assets/vendor/select2/select2-bootstrap-5-theme.rtl.min.css') }}?v=1.3.0">
<style>
.order-kpi-card {
    background: #ffffff;
    border: 1px solid #e2ece8;
    border-radius: 14px;
    padding: 1.15rem 1.25rem;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.order-kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(0,0,0,0.06);
}
.order-filter-panel {
    background: #ffffff;
    border: 1.5px solid #dce8e4;
    border-radius: 14px;
    padding: 1.25rem;
}
.btn-orange {
    background-color: var(--orange, #fb822f) !important;
    border-color: var(--orange, #fb822f) !important;
    color: #ffffff !important;
}
.btn-orange:hover, .btn-orange:focus {
    background-color: #e46e1b !important;
    border-color: #e46e1b !important;
    color: #ffffff !important;
}
.select2-container--bootstrap-5 .select2-selection {
    border-radius: 9px !important;
    min-height: 38px;
    padding: 4px 10px;
    border-color: #dee2e6;
    font-size: 0.86rem;
}
.select2-container--bootstrap-5.select2-container--focus .select2-selection,
.select2-container--bootstrap-5.select2-container--open .select2-selection {
    border-color: var(--orange, #fb822f) !important;
    box-shadow: 0 0 0 0.2rem rgba(251, 130, 47, 0.2) !important;
}
.select2-container--bootstrap-5 .select2-dropdown {
    border-radius: 9px !important;
    border-color: #dee2e6;
    box-shadow: 0 10px 25px rgba(0,0,0,0.08);
    font-size: 0.86rem;
}
.select2-container--bootstrap-5 .select2-results__option--highlighted[aria-selected] {
    background-color: var(--orange, #fb822f) !important;
    color: #fff !important;
}
</style>
@endpush

@section('body')
<div class="container-fluid">
    <div class="row g-3 p-3 p-lg-4">
        <main class="col-12 content">
            <!-- ========================================== -->
            <!-- 1. HEADER SECTION                         -->
            <!-- ========================================== -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <div class="small text-secondary fw-medium">{{ __('Provider assignment and commissions') }}</div>
                    <h1 class="h3 fw-bold mb-0 text-dark">{{ __('Service orders') }}</h1>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <!-- View Mode Switcher -->
                    <div class="btn-group shadow-sm" role="group" aria-label="{{ __('View mode') }}" style="border-radius: 10px; overflow: hidden;">
                        <button type="button" class="btn btn-sm btn-outline-primary active" id="btnViewTable" onclick="switchOrdersView('table')" style="padding: 0.45rem 0.95rem; font-weight: 600; font-size: 0.82rem;">
                            <i class="fa-solid fa-table-list me-1"></i> {{ __('Table view') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="btnViewCards" onclick="switchOrdersView('cards')" style="padding: 0.45rem 0.95rem; font-weight: 600; font-size: 0.82rem;">
                            <i class="fa-solid fa-table-cells-large me-1"></i> {{ __('Cards view') }}
                        </button>
                    </div>

                    <!-- Export Excel Button -->
                    <a href="{{ route('admin.service-orders.export', request()->query()) }}"
                       class="btn btn-outline-success d-inline-flex align-items-center gap-1.5 shadow-sm"
                       style="border-radius: 10px; padding: 0.45rem 1rem; font-weight: 600; font-size: 0.85rem;"
                       title="{{ __('Export to Excel') }}">
                        <i class="fa-solid fa-file-excel"></i>
                        <span>{{ __('Export Excel') }}</span>
                    </a>

                    <!-- Create Service Order Button -->
                    @adminCan('admin.service-orders.create')
                    <a class="btn btn-orange d-inline-flex align-items-center gap-1.5 shadow-sm text-white"
                       href="{{ route('admin.service-orders.create') }}"
                       style="border-radius: 10px; padding: 0.45rem 1rem; font-weight: 600; font-size: 0.85rem;">
                        <i class="fa-solid fa-plus"></i>
                        <span>{{ __('Create service order') }}</span>
                    </a>
                    @endadminCan
                </div>
            </div>

            @include('admin.partials.feedback')

            <!-- ========================================== -->
            <!-- 2. SUMMARY KPI STATS CARDS                -->
            <!-- ========================================== -->
            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="order-kpi-card shadow-sm d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-secondary small fw-medium mb-1">{{ __('Total orders') }}</div>
                            <div class="h3 fw-bold mb-0 text-dark">{{ number_format($kpiStats['total_orders'] ?? $orders->total()) }}</div>
                            <div class="text-muted small mt-1" style="font-size: 0.74rem;">{{ __('Filtered ledger records') }}</div>
                        </div>
                        <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px; background: rgba(2, 51, 62, 0.08); color: var(--petrol); font-size: 1.25rem;">
                            <i class="fa-solid fa-clipboard-list"></i>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="order-kpi-card shadow-sm d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-secondary small fw-medium mb-1">{{ __('Completed orders') }}</div>
                            <div class="h3 fw-bold mb-0 text-success">{{ number_format($kpiStats['completed_orders'] ?? 0) }}</div>
                            <div class="text-muted small mt-1" style="font-size: 0.74rem;">{{ __('Successfully finished') }}</div>
                        </div>
                        <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px; background: #eef8f4; color: #0e6c51; font-size: 1.25rem;">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="order-kpi-card shadow-sm d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-secondary small fw-medium mb-1">{{ __('Pending & in-progress') }}</div>
                            <div class="h3 fw-bold mb-0 text-warning" style="color: #ea580c !important;">{{ number_format($kpiStats['pending_orders'] ?? 0) }}</div>
                            <div class="text-muted small mt-1" style="font-size: 0.74rem;">{{ __('Active in pipeline') }}</div>
                        </div>
                        <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px; background: #fff7ed; color: #ea580c; font-size: 1.25rem;">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="order-kpi-card shadow-sm d-flex align-items-center justify-content-between">
                        <div>
                            <div class="text-secondary small fw-medium mb-1">{{ __('Total amounts') }}</div>
                            <div class="h3 fw-bold mb-0" style="color: var(--petrol);">
                                {{ number_format($kpiStats['total_amount'] ?? 0, 2) }}
                                <span class="small fw-normal text-secondary" style="font-size: 0.8rem;">{{ __('SAR') }}</span>
                            </div>
                            <div class="text-muted small mt-1" style="font-size: 0.74rem;">{{ __('Gross value of filtered orders') }}</div>
                        </div>
                        <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 46px; height: 46px; background: #f0fdfa; color: #0d9488; font-size: 1.25rem;">
                            <i class="fa-solid fa-coins"></i>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- 3. ADVANCED FILTER BAR                     -->
            <!-- ========================================== -->
            <div class="order-filter-panel shadow-sm mb-4">
                <form method="get" action="{{ route('admin.service-orders.index') }}" id="serviceOrdersFilterForm">
                    <div class="row g-2.5 align-items-end">
                        <!-- 1. Quick Search input -->
                        <div class="col-12 col-md-4 col-xl-3">
                            <label class="form-label small text-secondary fw-semibold mb-1">
                                <i class="fa-solid fa-magnifying-glass me-1 text-rounder-orange"></i>{{ __('Quick search') }}
                            </label>
                            <input type="text" name="q" value="{{ $input['q'] ?? '' }}" class="form-control form-control-sm"
                                   placeholder="{{ __('Order #, customer, phone, home...') }}" style="border-radius: 8px; min-height: 38px;">
                        </div>

                        <!-- 2. Status Select -->
                        <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                            <label class="form-label small text-secondary fw-semibold mb-1">
                                <i class="fa-solid fa-traffic-light me-1 text-rounder-orange"></i>{{ __('Status') }}
                            </label>
                            <select name="booking_status_id" class="form-select form-select-sm select2-filter" style="border-radius: 8px; min-height: 38px;">
                                <option value="">{{ __('All statuses') }}</option>
                                @foreach($statuses as $st)
                                    <option value="{{ $st->id }}" {{ (string)($input['booking_status_id'] ?? ($input['status_id'] ?? '')) === (string)$st->id ? 'selected' : '' }}>
                                        {{ $st->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- 2.5 Payment Status Select -->
                        <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                            <label class="form-label small text-secondary fw-semibold mb-1">
                                <i class="fa-solid fa-credit-card me-1 text-rounder-orange"></i>{{ __('Payment status') }}
                            </label>
                            <select name="payment_status" class="form-select form-select-sm" style="border-radius: 8px; min-height: 38px;">
                                <option value="paid" {{ ($input['payment_status'] ?? 'paid') === 'paid' ? 'selected' : '' }}>{{ __('Paid') }}</option>
                                <option value="unpaid" {{ ($input['payment_status'] ?? 'paid') === 'unpaid' ? 'selected' : '' }}>{{ __('Unpaid') }}</option>
                            </select>
                        </div>

                        <!-- 3. Provider Select -->
                        <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                            <label class="form-label small text-secondary fw-semibold mb-1">
                                <i class="fa-solid fa-truck-fast me-1 text-rounder-orange"></i>{{ __('Provider') }}
                            </label>
                            <select name="provider_id" class="form-select form-select-sm select2-filter" style="border-radius: 8px; min-height: 38px;">
                                <option value="">{{ __('All providers') }}</option>
                                <option value="unassigned" {{ ($input['provider_id'] ?? '') === 'unassigned' ? 'selected' : '' }}>
                                    -- {{ __('Not assigned yet') }} --
                                </option>
                                @foreach($providers as $pr)
                                    <option value="{{ $pr->id }}" {{ (string)($input['provider_id'] ?? '') === (string)$pr->id ? 'selected' : '' }}>
                                        {{ $pr->company_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- 4. Customer Select -->
                        <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                            <label class="form-label small text-secondary fw-semibold mb-1">
                                <i class="fa-solid fa-user me-1 text-rounder-orange"></i>{{ __('Customer') }}
                            </label>
                            <select name="resident_id" class="form-select form-select-sm select2-filter" style="border-radius: 8px; min-height: 38px;">
                                <option value="">{{ __('All customers') }}</option>
                                @foreach($residents as $res)
                                    <option value="{{ $res->id }}" {{ (string)($input['resident_id'] ?? '') === (string)$res->id ? 'selected' : '' }}>
                                        {{ $res->name }} @if($res->phone) ({{ $res->phone }}) @endif
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <!-- 5. Date From -->
                        <div class="col-6 col-sm-3 col-md-2 col-xl-1.5" style="min-width: 130px;">
                            <label class="form-label small text-secondary fw-semibold mb-1">
                                <i class="fa-regular fa-calendar me-1 text-rounder-orange"></i>{{ __('From date') }}
                            </label>
                            <input type="date" name="date_from" value="{{ $input['date_from'] ?? '' }}"
                                   class="form-control form-control-sm" style="border-radius: 8px; min-height: 38px;">
                        </div>

                        <!-- 6. Date To -->
                        <div class="col-6 col-sm-3 col-md-2 col-xl-1.5" style="min-width: 130px;">
                            <label class="form-label small text-secondary fw-semibold mb-1">
                                <i class="fa-regular fa-calendar me-1 text-rounder-orange"></i>{{ __('To date') }}
                            </label>
                            <input type="date" name="date_to" value="{{ $input['date_to'] ?? '' }}"
                                   class="form-control form-control-sm" style="border-radius: 8px; min-height: 38px;">
                        </div>

                        <!-- 7. Filter Buttons -->
                        <div class="col-12 col-md-4 col-xl-auto d-flex align-items-center gap-2 mt-2 mt-md-0">
                            <button type="submit" class="btn btn-orange btn-sm fw-semibold d-inline-flex align-items-center gap-1.5 shadow-sm px-3" style="min-height: 38px; border-radius: 8px;">
                                <i class="fa-solid fa-filter"></i>
                                <span>{{ __('Filter') }}</span>
                            </button>

                            @if(!empty($input['q']) || !empty($input['booking_status_id']) || !empty($input['status_id']) || ($input['payment_status'] ?? 'paid') !== 'paid' || !empty($input['provider_id']) || !empty($input['resident_id']) || !empty($input['date_from']) || !empty($input['date_to']))
                                <a href="{{ route('admin.service-orders.index') }}" class="btn btn-outline-secondary btn-sm fw-semibold d-inline-flex align-items-center gap-1 px-3 shadow-sm" style="min-height: 38px; border-radius: 8px;" title="{{ __('Reset filters') }}">
                                    <i class="fa-solid fa-rotate-left"></i>
                                    <span>{{ __('Reset') }}</span>
                                </a>
                            @endif
                        </div>
                    </div>
                </form>
            </div>

            <!-- ========================================== -->
            <!-- 4. BULK ACTIONS BAR (FOR SELECTED ORDERS)  -->
            <!-- ========================================== -->
            @adminCan('admin.service-orders.update','PUT')
            <div class="panel p-3 mb-4 shadow-sm" style="border-radius: 14px; border: 1.5px solid #dce8e4; background: #ffffff;">
                <form id="adminBulkActionForm" method="post" action="{{ route('admin.service-orders.bulk-update') }}">
                    @csrf
                    @method('put')
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                        <div class="d-flex align-items-center gap-2">
                            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 38px; height: 38px; background: rgba(2, 51, 62, 0.08); color: var(--petrol);">
                                <i class="fa-solid fa-layer-group"></i>
                            </div>
                            <div>
                                <div class="fw-bold text-dark small">{{ __('Bulk action') }}</div>
                                <span class="badge rounded-pill bg-light text-secondary border fw-normal" id="adminSelectedBadge">
                                    <span id="adminSelectedCount">0</span> {{ __('orders selected') }}
                                </span>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 flex-grow-1 justify-content-end">
                            <!-- Status select -->
                            <div style="min-width: 165px;">
                                <select class="form-select form-select-sm" name="booking_status_id" style="border-radius: 8px;">
                                    <option value="">-- {{ __('Status (no change)') }} --</option>
                                    @foreach($statuses as $st)
                                        <option value="{{ $st->id }}">{{ $st->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Technician / Delegate select -->
                            <div style="min-width: 185px;">
                                <select class="form-select form-select-sm" name="technician_id" style="border-radius: 8px;">
                                    <option value="">-- {{ __('Technician (no change)') }} --</option>
                                    <option value="unassign">{{ __('Unassign technician') }}</option>
                                    @foreach($technicians as $tech)
                                        <option value="{{ $tech->id }}">{{ $tech->name }} @if($tech->provider_name) ({{ $tech->provider_name }}) @endif</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Provider select (optional) -->
                            <div style="min-width: 165px;">
                                <select class="form-select form-select-sm" name="provider_profile_id" style="border-radius: 8px;">
                                    <option value="">-- {{ __('Provider (no change)') }} --</option>
                                    @foreach($providers as $pr)
                                        <option value="{{ $pr->id }}">{{ $pr->company_name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Note input -->
                            <div style="min-width: 150px;">
                                <input type="text" name="note" class="form-control form-control-sm" placeholder="{{ __('Internal note') }}" style="border-radius: 8px;" maxlength="500">
                            </div>

                            <!-- Submit button -->
                            <button type="submit" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1.5 shadow-sm" id="adminBulkSubmitBtn" disabled style="border-radius: 8px; font-weight: 600; padding: 0.42rem 1rem;">
                                <i class="fa-solid fa-check-double"></i>
                                <span>{{ __('Apply to selected') }}</span>
                            </button>
                        </div>
                    </div>
                    <!-- Hidden container for selected order IDs -->
                    <div id="adminSelectedOrdersContainer"></div>
                </form>
            </div>
            @endadminCan

            <!-- ========================================== -->
            <!-- 5. TABLE VIEW (DEFAULT)                   -->
            <!-- ========================================== -->
            <div id="ordersTableView" class="orders-view-pane">
                <div class="panel p-3 p-lg-4 mb-4 shadow-sm" style="border-radius: 14px; background: #ffffff; border: 1.5px solid #dce8e4;">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0" style="min-width: 960px;">
                            <thead>
                                <tr style="border-bottom: 2px solid #e5ede9; background: #fafcfb;">
                                    <th style="width: 38px;">
                                        <input type="checkbox" id="selectAllAdminTable" class="form-check-input" title="{{ __('Select all') }}">
                                    </th>
                                    <th style="width: 14%;">{{ __('Order') }}</th>
                                    <th style="width: 18%;">{{ __('Resident and home') }}</th>
                                    <th style="width: 17%;">{{ __('Service') }}</th>
                                    <th style="width: 20%;">{{ __('Assigned provider') }}</th>
                                    <th style="width: 8%;">{{ __('Photos') }}</th>
                                    <th style="width: 12%;">{{ __('Status') }}</th>
                                    <th style="width: 11%;" class="text-end">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($orders as $order)
                                    @php
                                        $statusColor = match($order->status_code) {
                                            'completed' => ['bg' => '#eef8f4', 'color' => '#0e6c51', 'border' => '#bde4d5', 'dot' => '#10b981'],
                                            'cancelled' => ['bg' => '#fdf2f2', 'color' => '#b32a2a', 'border' => '#f4c7c7', 'dot' => '#ef4444'],
                                            'in_progress', 'accepted', 'delegate_accepted' => ['bg' => '#e8f4f8', 'color' => '#035368', 'border' => '#bce3eb', 'dot' => '#06b6d4'],
                                            default => ['bg' => '#fff8ec', 'color' => '#b45309', 'border' => '#fed7aa', 'dot' => '#f59e0b'],
                                        };
                                        try {
                                            $schedDate = !empty($order->scheduled_at) ? \Carbon\Carbon::parse($order->scheduled_at)->translatedFormat('d M Y · h:i A') : '—';
                                        } catch (\Throwable $e) {
                                            $schedDate = $order->scheduled_at;
                                        }
                                        $createdDate = $order->created_at ? $order->created_at->translatedFormat('d M Y · h:i A') : '—';
                                    @endphp
                                    <tr style="border-bottom: 1px solid #edf3f0;">
                                        <!-- Checkbox -->
                                        <td class="py-3">
                                            <input type="checkbox" value="{{ $order->id }}" class="form-check-input admin-order-cb" data-order-id="{{ $order->id }}">
                                        </td>

                                        <!-- 1. Order ID & Dates -->
                                        <td class="py-3">
                                            <div class="d-flex align-items-center gap-1.5 mb-1">
                                                <a href="{{ route('admin.service-orders.show', $order->id) }}" class="badge text-decoration-none shadow-sm" style="background: var(--petrol); color: #fff; font-size: 0.8rem; padding: 0.35rem 0.65rem; border-radius: 7px; font-weight: 700;" title="{{ __('View details') }}">
                                                    #{{ $order->id }}
                                                </a>
                                            </div>
                                            <div class="small text-muted" style="font-size: 0.74rem;" title="{{ __('Created at') }}">
                                                <i class="fa-regular fa-clock text-secondary me-1"></i>{{ $createdDate }}
                                            </div>
                                            @if($order->scheduled_at)
                                                <div class="small text-secondary mt-1" style="font-size: 0.74rem;" title="{{ __('Scheduled at') }}">
                                                    <i class="fa-regular fa-calendar text-rounder-orange me-1"></i>{{ $schedDate }}
                                                </div>
                                            @endif
                                            @if($order->notes)
                                                <div class="small text-muted text-truncate mt-1" style="max-width: 160px; font-size: 0.73rem;" title="{{ $order->notes }}">
                                                    <i class="fa-regular fa-comment-dots text-rounder-orange me-1"></i>{{ $order->notes }}
                                                </div>
                                            @endif
                                        </td>

                                        <!-- 2. Resident & Home -->
                                        <td class="py-3">
                                            <div class="fw-bold text-dark fs-6">{{ $order->resident_name }}</div>
                                            @if($order->resident_phone)
                                                <div class="small text-muted mt-0.5" style="font-size: 0.76rem;">
                                                    <a href="tel:{{ $order->resident_phone }}" class="text-decoration-none text-muted">
                                                        <i class="fa-solid fa-phone text-rounder-orange me-1"></i>{{ $order->resident_phone }}
                                                    </a>
                                                </div>
                                            @endif
                                            <div class="small text-secondary mt-1" style="font-size: 0.78rem;">
                                                <i class="fa-solid fa-house-chimney text-rounder-orange me-1"></i>{{ $order->home_name }}
                                            </div>
                                        </td>

                                        <!-- 3. Service & Price -->
                                        <td class="py-3">
                                            <div>
                                                <a href="{{ route('admin.service-orders.show', $order->id) }}" class="fw-bold text-dark text-decoration-none" title="{{ __('View details') }}">
                                                    {{ $order->service_name ?? $order->service_code }}
                                                </a>
                                            </div>
                                            @if($order->sub_service_name || $order->sub_service_code)
                                                <div class="mt-1">
                                                    <span class="badge" style="background: rgba(2, 51, 62, 0.08); color: var(--petrol); font-weight: 600; padding: 0.25rem 0.55rem; border-radius: 6px; font-size: 0.74rem;">
                                                        {{ $order->sub_service_name ?? $order->sub_service_code }}
                                                    </span>
                                                </div>
                                            @endif
                                            <div class="fw-bold mt-1" style="color: var(--petrol); font-size: 0.92rem;">
                                                {{ number_format($order->total_amount, 2) }}
                                                <span class="small fw-normal text-secondary" style="font-size: 0.76rem;">{{ __('SAR') }}</span>
                                            </div>
                                        </td>

                                        <!-- 4. Assigned Provider -->
                                        <td class="py-3">
                                            @if($order->provider_name)
                                                <div class="d-flex align-items-center gap-2">
                                                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 32px; height: 32px; background: rgba(251, 130, 47, 0.1); color: var(--orange);">
                                                        <i class="fa-solid fa-truck-fast" style="font-size: 0.85rem;"></i>
                                                    </div>
                                                    <div style="min-width: 0;">
                                                        <div class="fw-bold text-dark small" style="line-height: 1.35;">{{ $order->provider_name }}</div>
                                                        <span class="badge mt-1" style="background: #eef8f4; color: #0e6c51; font-size: 0.7rem; font-weight: 600; padding: 0.2rem 0.5rem;">
                                                            <i class="fa-solid fa-check-circle me-1"></i>{{ __('Assigned') }}
                                                        </span>
                                                        @if($order->technician_name)
                                                            <div class="small text-secondary mt-1" style="font-size: 0.74rem;">
                                                                <i class="fa-solid fa-user-gear text-rounder-orange me-1"></i>
                                                                <span>{{ $order->technician_name }}</span>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            @else
                                                <span class="badge" style="background: #f4f7f6; color: #768882; font-weight: 500; font-size: 0.76rem; border: 1px dashed #cddad5; padding: 0.35rem 0.65rem;">
                                                    <i class="fa-solid fa-user-clock me-1"></i>{{ __('Not assigned yet') }}
                                                </span>
                                            @endif
                                        </td>

                                        <!-- 5. Photos -->
                                        <td class="py-3">
                                            @if($order->bookingMedia && $order->bookingMedia->isNotEmpty())
                                                <div class="d-flex flex-wrap gap-1 align-items-center" style="max-width: 90px;">
                                                    @foreach($order->bookingMedia as $media)
                                                        <a href="{{ $media->url }}" target="_blank" rel="noopener noreferrer" title="{{ __('View full image') }}" class="d-inline-block rounded-2 overflow-hidden border shadow-sm">
                                                            <img src="{{ $media->url }}" alt="Photo" width="34" height="34" style="object-fit: cover;">
                                                        </a>
                                                    @endforeach
                                                </div>
                                            @else
                                                <span class="text-secondary small">—</span>
                                            @endif
                                        </td>

                                        <!-- 6. Status & Payment -->
                                        @php
                                            $isPaid = $order->paymentState() === 'paid';
                                        @endphp
                                        <td class="py-3">
                                            <div class="d-flex flex-column align-items-start gap-1">
                                                <span class="badge rounded-pill d-inline-flex align-items-center gap-1.5" style="background: {{ $statusColor['bg'] }}; color: {{ $statusColor['color'] }}; border: 1px solid {{ $statusColor['border'] }}; font-size: 0.78rem; font-weight: 600; padding: 0.35rem 0.75rem;">
                                                    <span style="width: 6px; height: 6px; border-radius: 50%; background: {{ $statusColor['dot'] }};"></span>
                                                    {{ $order->status_name }}
                                                </span>
                                                @if($isPaid)
                                                    <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #eef8f4; color: #0e6c51; border: 1px solid #bde4d5; font-size: 0.72rem; font-weight: 600; padding: 0.28rem 0.65rem;">
                                                        <i class="fa-solid fa-circle-check"></i>
                                                        {{ __('Paid') }}
                                                    </span>
                                                @else
                                                    <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #f4f7f6; color: #64748b; border: 1px solid #d5e0dc; font-size: 0.72rem; font-weight: 600; padding: 0.28rem 0.65rem;">
                                                        <i class="fa-regular fa-clock"></i>
                                                        {{ __('Unpaid') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </td>

                                        <!-- 7. Actions -->
                                        <td class="py-3 text-end">
                                            <div class="dropdown d-inline-block">
                                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle d-inline-flex align-items-center gap-1.5 shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" data-bs-popper-config='{"strategy":"fixed"}' style="border-radius: 9px; font-weight: 600; font-size: 0.8rem; padding: 0.38rem 0.85rem; border-color: #d1dfda; background: #ffffff; color: var(--petrol); white-space: nowrap;">
                                                    <i class="fa-solid fa-sliders text-rounder-orange"></i>
                                                    <span>{{ __('Actions') }}</span>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end shadow border-0" style="border-radius: 12px; font-size: 0.84rem; min-width: 185px; padding: 0.45rem; box-shadow: 0 10px 25px rgba(0,0,0,0.12) !important; z-index: 1060;">
                                                    @adminCan('admin.service-orders.update','PUT')
                                                    <li>
                                                        <button type="button" class="dropdown-item d-flex align-items-center gap-2 py-2 rounded-2" data-bs-toggle="modal" data-bs-target="#orderUpdateModal-{{ $order->id }}">
                                                            <i class="fa-solid fa-sliders text-rounder-orange" style="width: 16px;"></i>
                                                            <span class="fw-semibold">{{ __('Assign & Update') }}</span>
                                                        </button>
                                                    </li>
                                                    @endadminCan

                                                    <li>
                                                        <a class="dropdown-item d-flex align-items-center gap-2 py-2 rounded-2" href="{{ route('admin.service-orders.show', $order->id) }}">
                                                            <i class="fa-solid fa-eye text-primary" style="width: 16px;"></i>
                                                            <span class="fw-semibold">{{ __('View details') }}</span>
                                                        </a>
                                                    </li>

                                                    @adminCan('admin.service-orders.destroy','DELETE')
                                                    <li><hr class="dropdown-divider my-1" style="border-color: #edf3f0;"></li>
                                                    <li>
                                                        <form method="post" action="{{ route('admin.service-orders.destroy', $order->id) }}" class="m-0 delete-record-form">
                                                            @csrf @method('DELETE')
                                                            <button type="button" data-confirm-delete class="dropdown-item d-flex align-items-center gap-2 py-2 rounded-2 text-danger">
                                                                <i class="fa-solid fa-trash-can" style="width: 16px;"></i>
                                                                <span class="fw-semibold">{{ __('Delete') }}</span>
                                                            </button>
                                                        </form>
                                                    </li>
                                                    @endadminCan
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="8" class="text-center py-5 text-secondary">
                                            <i class="fa-solid fa-clipboard-list fs-1 mb-2 text-secondary opacity-50"></i>
                                            <div>{{ __('No service orders found') }}</div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($orders->isNotEmpty())
                                <tfoot style="border-top: 2px solid #dce8e4; background: #f8faf9;">
                                    <tr>
                                        <td colspan="3" class="fw-bold py-3 text-dark">
                                            {{ __('Total on this page') }}: {{ $orders->count() }} {{ __('orders') }}
                                        </td>
                                        <td colspan="5" class="py-3 text-end fw-bold" style="color: var(--petrol);">
                                            {{ __('Total amounts') }}:
                                            {{ number_format($orders->sum('total_amount'), 2) }}
                                            <span class="small fw-normal text-secondary">{{ __('SAR') }}</span>
                                        </td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            </div>

            <!-- ========================================== -->
            <!-- 6. CARDS VIEW                             -->
            <!-- ========================================== -->
            <div id="ordersCardsView" class="orders-view-pane d-none">
                @forelse($orders as $order)
                    @php
                        $statusColor = match($order->status_code) {
                            'completed' => ['bg' => '#eef8f4', 'color' => '#0e6c51', 'border' => '#bde4d5', 'dot' => '#10b981'],
                            'cancelled' => ['bg' => '#fdf2f2', 'color' => '#b32a2a', 'border' => '#f4c7c7', 'dot' => '#ef4444'],
                            'in_progress', 'accepted', 'delegate_accepted' => ['bg' => '#e8f4f8', 'color' => '#035368', 'border' => '#bce3eb', 'dot' => '#06b6d4'],
                            default => ['bg' => '#fff8ec', 'color' => '#b45309', 'border' => '#fed7aa', 'dot' => '#f59e0b'],
                        };
                        try {
                            $schedDate = !empty($order->scheduled_at) ? \Carbon\Carbon::parse($order->scheduled_at)->translatedFormat('d M Y · h:i A') : '—';
                        } catch (\Throwable $e) {
                            $schedDate = $order->scheduled_at;
                        }
                    @endphp
                    <div class="card border-0 shadow-sm mb-3 order-card" style="border-radius: 14px; overflow: hidden; border: 1px solid #e2ece8 !important; background: #ffffff;">
                        <!-- Card Header -->
                        <div class="card-header bg-white py-3 px-3 px-lg-4 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2" style="border-color: #eaf1ee !important;">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <input type="checkbox" value="{{ $order->id }}" class="form-check-input admin-order-cb" data-order-id="{{ $order->id }}" title="{{ __('Select') }}">
                                <span class="badge" style="background: var(--petrol); color: #fff; font-size: 0.85rem; padding: 0.42rem 0.8rem; border-radius: 9px; font-weight: 700;">
                                    #{{ $order->id }}
                                </span>
                                <span class="d-inline-flex align-items-center gap-1 text-secondary small fw-medium" style="background: #f7faf9; padding: 0.35rem 0.75rem; border-radius: 8px; border: 1px solid #e1ece7;">
                                    <i class="fa-regular fa-calendar text-rounder-orange"></i>
                                    <span>{{ $schedDate }}</span>
                                </span>
                                <span class="badge rounded-pill d-inline-flex align-items-center gap-1.5" style="background: {{ $statusColor['bg'] }}; color: {{ $statusColor['color'] }}; border: 1px solid {{ $statusColor['border'] }}; font-size: 0.8rem; font-weight: 600; padding: 0.35rem 0.75rem;">
                                    <span style="width: 6px; height: 6px; border-radius: 50%; background: {{ $statusColor['dot'] }};"></span>
                                    {{ $order->status_name }}
                                </span>
                                @if($order->paymentState() === 'paid')
                                    <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #eef8f4; color: #0e6c51; border: 1px solid #bde4d5; font-size: 0.75rem; font-weight: 600; padding: 0.32rem 0.7rem;">
                                        <i class="fa-solid fa-circle-check"></i>
                                        {{ __('Paid') }}
                                    </span>
                                @else
                                    <span class="badge rounded-pill d-inline-flex align-items-center gap-1" style="background: #f4f7f6; color: #64748b; border: 1px solid #d5e0dc; font-size: 0.75rem; font-weight: 600; padding: 0.32rem 0.7rem;">
                                        <i class="fa-regular fa-clock"></i>
                                        {{ __('Unpaid') }}
                                    </span>
                                @endif
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                @adminCan('admin.service-orders.update','PUT')
                                <button type="button" class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#orderUpdateModal-{{ $order->id }}" style="border-radius: 8px; font-weight: 600; padding: 0.35rem 0.8rem; font-size: 0.82rem;">
                                    <i class="fa-solid fa-sliders"></i>
                                    <span>{{ __('Assign & Update') }}</span>
                                </button>
                                @endadminCan

                                <a href="{{ route('admin.service-orders.show', $order->id) }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1" style="border-radius: 8px; font-weight: 600; padding: 0.35rem 0.8rem; font-size: 0.82rem;">
                                    <i class="fa-solid fa-eye text-rounder-orange"></i>
                                    <span>{{ __('View details') }}</span>
                                </a>

                                @adminCan('admin.service-orders.destroy','DELETE')
                                <form method="post" action="{{ route('admin.service-orders.destroy', $order->id) }}" class="d-inline-flex m-0 delete-record-form">
                                    @csrf @method('DELETE')
                                    <button type="button" data-confirm-delete class="btn btn-sm btn-outline-danger d-inline-flex align-items-center justify-content-center shadow-sm" title="{{ __('Delete') }}" style="width: 34px; height: 34px; border-radius: 8px; padding: 0; border-color: #fca5a5;">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                                @endadminCan
                            </div>
                        </div>

                        <!-- Card Body -->
                        <div class="card-body p-3 p-lg-4">
                            <div class="row g-3">
                                <!-- Resident and Home -->
                                <div class="col-md-4">
                                    <div class="p-3 rounded-3 h-100" style="background: #f8faf9; border: 1px solid #e5ede9;">
                                        <div class="small text-secondary mb-1 fw-medium" style="font-size: 0.78rem;">
                                            <i class="fa-solid fa-user me-1 text-rounder-orange"></i> {{ __('Resident and home') }}
                                        </div>
                                        <div class="fw-bold text-dark fs-6">{{ $order->resident_name }}</div>
                                        @if($order->resident_phone)
                                            <div class="small text-muted mt-0.5">
                                                <i class="fa-solid fa-phone me-1 text-rounder-orange"></i>{{ $order->resident_phone }}
                                            </div>
                                        @endif
                                        <div class="small text-secondary mt-1">
                                            <i class="fa-solid fa-house-chimney text-rounder-orange me-1"></i> {{ $order->home_name }}
                                        </div>
                                    </div>
                                </div>

                                <!-- Service & Pricing -->
                                <div class="col-md-4">
                                    <div class="p-3 rounded-3 h-100" style="background: #f8faf9; border: 1px solid #e5ede9;">
                                        <div class="small text-secondary mb-1 fw-medium" style="font-size: 0.78rem;">
                                            <i class="fa-solid fa-wrench me-1 text-rounder-orange"></i> {{ __('Service details') }}
                                        </div>
                                        <div class="fw-bold text-dark fs-6">{{ $order->service_name ?? $order->service_code }}</div>
                                        @if($order->sub_service_name || $order->sub_service_code)
                                            <span class="badge mt-1" style="background: rgba(2, 51, 62, 0.08); color: var(--petrol); font-weight: 600; padding: 0.25rem 0.55rem; border-radius: 6px; font-size: 0.74rem;">
                                                {{ $order->sub_service_name ?? $order->sub_service_code }}
                                            </span>
                                        @endif
                                        <div class="fw-bold mt-2 fs-6" style="color: var(--petrol);">
                                            {{ number_format($order->total_amount, 2) }} <span class="small fw-normal text-secondary">{{ __('SAR') }}</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Assigned Provider -->
                                <div class="col-md-4">
                                    <div class="p-3 rounded-3 h-100" style="background: #f8faf9; border: 1px solid #e5ede9;">
                                        <div class="small text-secondary mb-1 fw-medium" style="font-size: 0.78rem;">
                                            <i class="fa-solid fa-truck-fast me-1 text-rounder-orange"></i> {{ __('Assigned provider') }}
                                        </div>
                                        @if($order->provider_name)
                                            <div class="fw-bold text-dark fs-6" style="line-height: 1.4;">{{ $order->provider_name }}</div>
                                            <div class="mt-1 d-flex flex-wrap gap-1 align-items-center">
                                                <span class="badge" style="background: #eef8f4; color: #0e6c51; font-weight: 600; font-size: 0.75rem;">
                                                    <i class="fa-solid fa-check-circle me-1"></i> {{ __('Assigned') }}
                                                </span>
                                                @if($order->technician_name)
                                                    <span class="badge" style="background: #eff6ff; color: #1d4ed8; font-weight: 500; font-size: 0.75rem;">
                                                        <i class="fa-solid fa-user-gear me-1"></i> {{ $order->technician_name }}
                                                    </span>
                                                @endif
                                            </div>
                                        @else
                                            <div class="text-secondary small mt-1">
                                                <span class="badge" style="background: #f4f7f6; color: #768882; font-weight: 500; font-size: 0.76rem; border: 1px dashed #cddad5; padding: 0.35rem 0.65rem;">
                                                    <i class="fa-solid fa-user-clock me-1"></i> {{ __('Not assigned yet') }}
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="panel p-5 text-center text-secondary shadow-sm" style="border-radius: 14px; background: #ffffff; border: 1px solid #e2ece8;">
                        <i class="fa-solid fa-clipboard-list fs-1 mb-2 text-secondary opacity-50"></i>
                        <div>{{ __('No service orders found') }}</div>
                    </div>
                @endforelse
            </div>

            <!-- ========================================== -->
            <!-- 7. MODALS (ASSIGN & UPDATE STATUS)         -->
            <!-- ========================================== -->
            @foreach($orders as $order)
                @adminCan('admin.service-orders.update','PUT')
                <div class="modal fade" id="orderUpdateModal-{{ $order->id }}" tabindex="-1" aria-labelledby="orderUpdateModalLabel-{{ $order->id }}" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered">
                        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                            <!-- Modal Header -->
                            <div class="modal-header text-white" style="background: var(--petrol); padding: 1rem 1.5rem;">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge rounded-pill" style="background: rgba(255,255,255,0.2); font-size: 0.85rem; padding: 0.35rem 0.75rem;">
                                        #{{ $order->id }}
                                    </span>
                                    <h5 class="modal-title fw-bold mb-0 fs-6" id="orderUpdateModalLabel-{{ $order->id }}">
                                        {{ __('Provider assignment and commissions') }}
                                    </h5>
                                </div>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>

                            <!-- Modal Form -->
                            <form method="post" action="{{ route('admin.service-orders.update', $order->id) }}" enctype="multipart/form-data">
                                @csrf
                                @method('put')
                                <div class="modal-body p-4">
                                    <!-- Order Overview Header -->
                                    <div class="p-3 rounded-3 mb-4 d-flex flex-wrap align-items-center justify-content-between gap-3" style="background: #f7faf9; border: 1px solid #dce8e4;">
                                        <div class="d-flex align-items-center gap-2.5">
                                            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: rgba(2, 51, 62, 0.08); color: var(--petrol); font-size: 1.1rem;">
                                                <i class="fa-solid fa-user"></i>
                                            </div>
                                            <div>
                                                <div class="fw-bold text-dark fs-6">{{ $order->resident_name }}</div>
                                                <div class="small text-secondary"><i class="fa-solid fa-house-chimney text-rounder-orange me-1"></i>{{ $order->home_name }}</div>
                                            </div>
                                        </div>
                                        <div class="text-sm-end">
                                            <div class="fw-bold text-dark">{{ $order->service_name ?? $order->service_code }}</div>
                                            <div class="fw-bold fs-6" style="color: var(--petrol);">{{ number_format($order->total_amount, 2) }} <span class="small fw-normal text-secondary">{{ __('SAR') }}</span></div>
                                        </div>
                                    </div>

                                    @php
                                        $modalIsPaid = $order->paymentState() === 'paid';
                                    @endphp
                                    @if(!$modalIsPaid)
                                        <div class="alert alert-warning d-flex align-items-center gap-2 py-2 px-3 small mb-3" role="alert">
                                            <i class="fa-solid fa-triangle-exclamation"></i>
                                            <span>{{ __('Cannot assign a provider or technician to an unpaid order.') }}</span>
                                        </div>
                                    @endif

                                    <div class="row g-3">
                                        <!-- Provider Selection -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark small mb-1">
                                                <i class="fa-solid fa-truck-fast text-rounder-orange me-1"></i> {{ __('Choose provider') }}
                                            </label>
                                            <select class="form-select provider-select" name="provider_profile_id" @disabled(!$modalIsPaid) style="border-radius: 10px; border-color: #ccdcd6; padding: 0.6rem 0.9rem;">
                                                <option value="">{{ __('Choose provider') }} ({{ __('Not assigned yet') }})</option>
                                                @foreach($providers as $provider)
                                                    @if($provider->services->contains('id', $order->service_id))
                                                        <option value="{{ $provider->id }}" @selected($order->provider_profile_id === $provider->id)>
                                                            {{ $provider->company_name }} · {{ $provider->name }}
                                                        </option>
                                                    @endif
                                                @endforeach
                                            </select>
                                        </div>

                                        <!-- Technician / Delegate Selection -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark small mb-1">
                                                <i class="fa-solid fa-user-gear text-rounder-orange me-1"></i> {{ __('Assign technician') }}
                                            </label>
                                            <select class="form-select technician-select" name="technician_id" @disabled(!$modalIsPaid) style="border-radius: 10px; border-color: #ccdcd6; padding: 0.6rem 0.9rem;">
                                                <option value="">{{ __('No technician / Not assigned') }}</option>
                                                @foreach($technicians as $tech)
                                                    @php
                                                        $supportsOrderService = $tech->technicianServices->contains('id', $order->service_id)
                                                            && ($order->sub_service_id === null || $tech->technicianSubServices->contains('id', $order->sub_service_id));
                                                    @endphp
                                                    @if($supportsOrderService)
                                                        <option value="{{ $tech->id }}" data-provider-id="{{ $tech->provider_profile_id }}" @selected((int)$order->technician_id === (int)$tech->id)>
                                                            {{ $tech->name }} @if($tech->provider_name) ({{ $tech->provider_name }}) @endif
                                                        </option>
                                                    @endif
                                                @endforeach
                                            </select>
                                        </div>

                                        <!-- Booking Status -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark small mb-1">
                                                <i class="fa-solid fa-traffic-light text-rounder-orange me-1"></i> {{ __('Status') }}
                                            </label>
                                            <select class="form-select status-select" name="booking_status_id" required style="border-radius: 10px; border-color: #ccdcd6; padding: 0.6rem 0.9rem;">
                                                @foreach($statuses as $status)
                                                    <option value="{{ $status->id }}" data-code="{{ $status->code }}" @selected($order->booking_status_id === $status->id)>
                                                        {{ $status->name }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <!-- Gross Amount (if complete) -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold text-dark small mb-1">
                                                <i class="fa-solid fa-money-bill-wave text-rounder-orange me-1"></i> {{ __('Gross amount') }} ({{ __('SAR') }})
                                            </label>
                                            <input type="number" step="0.01" min="0" class="form-control gross-amount" name="gross_amount" value="{{ $order->total_amount }}" style="border-radius: 10px; border-color: #ccdcd6; padding: 0.6rem 0.9rem;">
                                        </div>

                                        <!-- Notes -->
                                        <div class="col-12">
                                            <label class="form-label fw-bold text-dark small mb-1">
                                                <i class="fa-solid fa-note-sticky text-rounder-orange me-1"></i> {{ __('Status update note') }}
                                            </label>
                                            <textarea class="form-control" name="note" rows="2" placeholder="{{ __('Optional internal note') }}" style="border-radius: 10px; border-color: #ccdcd6;"></textarea>
                                        </div>

                                        <!-- Upload Images -->
                                        <div class="col-12">
                                            <label class="form-label fw-bold text-dark small mb-1">
                                                <i class="fa-solid fa-camera text-rounder-orange me-1"></i> {{ __('Upload order images') }}
                                            </label>
                                            <input type="file" name="images[]" multiple accept="image/*" class="form-control" style="border-radius: 10px; border-color: #ccdcd6;">
                                        </div>
                                    </div>
                                </div>

                                <div class="modal-footer p-3" style="background: #f7faf9; border-top: 1px solid #dce8e4;">
                                    <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 8px;">
                                        {{ __('Cancel') }}
                                    </button>
                                    <button type="submit" class="btn btn-orange px-4 fw-semibold text-white shadow-sm" style="border-radius: 8px;">
                                        <i class="fa-solid fa-check me-1"></i> {{ __('Save changes') }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                @endadminCan
            @endforeach

            <!-- Pagination -->
            <div class="mt-4 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="small text-secondary">
                    {{ __('Showing') }} <span class="fw-bold text-dark">{{ $orders->firstItem() ?? 0 }}</span> - <span class="fw-bold text-dark">{{ $orders->lastItem() ?? 0 }}</span> {{ __('of') }} <span class="fw-bold text-dark">{{ $orders->total() }}</span> {{ __('orders') }}
                </div>
                <div>
                    {{ $orders->links() }}
                </div>
            </div>
        </main>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('assets/vendor/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('assets/vendor/select2/select2.min.js') }}"></script>
<script>
$(document).ready(function () {
    const isRtl = $('html').attr('dir') === 'rtl';

    $('.select2-filter').select2({
        theme: 'bootstrap-5',
        dir: isRtl ? 'rtl' : 'ltr',
        width: '100%',
        dropdownAutoWidth: true,
        language: {
            noResults: function () {
                return "{{ __('No matching results found') }}";
            }
        }
    });
});

// Sync status dropdown, gross amount requirement, and technician filtering in modals
document.querySelectorAll('.modal').forEach(modal => {
    const select = modal.querySelector('.status-select');
    const amount = modal.querySelector('.gross-amount');
    if (select && amount) {
        const sync = () => {
            const option = select.selectedOptions[0];
            const code = option ? option.dataset.code : '';
            const complete = code === 'completed';
            amount.required = complete;
            amount.placeholder = complete ? @json(__('Final amount for commission')) : @json(__('Optional final amount'));
        };
        select.addEventListener('change', sync);
        sync();
    }

    const providerSelect = modal.querySelector('.provider-select');
    const technicianSelect = modal.querySelector('.technician-select');
    if (providerSelect && technicianSelect) {
        const filterTechnicians = () => {
            const selectedProviderId = providerSelect.value;
            let selectedOptionInvalid = false;

            Array.from(technicianSelect.options).forEach(option => {
                if (!option.value) {
                    option.hidden = false;
                    option.disabled = false;
                    return;
                }
                const matches = !selectedProviderId || option.dataset.providerId === selectedProviderId;
                option.hidden = !matches;
                option.disabled = !matches;
                if (!matches && option.selected) {
                    selectedOptionInvalid = true;
                }
            });

            if (selectedOptionInvalid) {
                technicianSelect.value = '';
            }
        };

        providerSelect.addEventListener('change', filterTechnicians);
        filterTechnicians();
    }
});

// View switch handler (Table vs Cards) with localStorage memory
function switchOrdersView(mode) {
    const tablePane = document.getElementById('ordersTableView');
    const cardsPane = document.getElementById('ordersCardsView');
    const btnTable = document.getElementById('btnViewTable');
    const btnCards = document.getElementById('btnViewCards');

    if (!tablePane || !cardsPane || !btnTable || !btnCards) return;

    if (mode === 'cards') {
        tablePane.classList.add('d-none');
        cardsPane.classList.remove('d-none');
        btnCards.classList.add('active');
        btnTable.classList.remove('active');
        try { localStorage.setItem('rounder_orders_view', 'cards'); } catch(e){}
    } else {
        cardsPane.classList.add('d-none');
        tablePane.classList.remove('d-none');
        btnTable.classList.add('active');
        btnCards.classList.remove('active');
        try { localStorage.setItem('rounder_orders_view', 'table'); } catch(e){}
    }
}

// Restore user view preference (defaults to table)
document.addEventListener('DOMContentLoaded', function() {
    try {
        const savedView = localStorage.getItem('rounder_orders_view');
        if (savedView === 'cards') {
            switchOrdersView('cards');
        }
    } catch(e) {}

    // Bulk selection management
    const bulkForm = document.getElementById('adminBulkActionForm');
    const selectAllTable = document.getElementById('selectAllAdminTable');
    const checkboxes = document.querySelectorAll('.admin-order-cb');
    const selectedCountEl = document.getElementById('adminSelectedCount');
    const bulkSubmitBtn = document.getElementById('adminBulkSubmitBtn');
    const container = document.getElementById('adminSelectedOrdersContainer');

    function updateAdminSelection() {
        const selected = new Set();
        checkboxes.forEach(cb => {
            if (cb.checked) {
                selected.add(cb.value);
            }
        });

        if (selectedCountEl) {
            selectedCountEl.textContent = selected.size;
        }

        if (bulkSubmitBtn) {
            bulkSubmitBtn.disabled = selected.size === 0;
        }

        const totalUniqueOrders = new Set(Array.from(checkboxes).map(cb => cb.value)).size;
        if (selectAllTable) {
            selectAllTable.checked = totalUniqueOrders > 0 && selected.size === totalUniqueOrders;
            selectAllTable.indeterminate = selected.size > 0 && selected.size < totalUniqueOrders;
        }

        // Sync table and card checkboxes for the same order
        checkboxes.forEach(cb => {
            cb.checked = selected.has(cb.value);
        });

        if (container) {
            container.innerHTML = '';
            selected.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'order_ids[]';
                input.value = id;
                container.appendChild(input);
            });
        }
    }

    if (selectAllTable) {
        selectAllTable.addEventListener('change', function() {
            checkboxes.forEach(cb => {
                cb.checked = selectAllTable.checked;
            });
            updateAdminSelection();
        });
    }

    checkboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            const val = this.value;
            const isChecked = this.checked;
            document.querySelectorAll('.admin-order-cb[value="' + val + '"]').forEach(c => {
                c.checked = isChecked;
            });
            updateAdminSelection();
        });
    });

    if (bulkForm) {
        bulkForm.addEventListener('submit', function(e) {
            const selected = container ? container.querySelectorAll('input[name="order_ids[]"]') : [];
            if (selected.length === 0) {
                e.preventDefault();
                alert(@json(__('Select at least one order.')));
                return;
            }

            const statusVal = bulkForm.querySelector('[name="booking_status_id"]')?.value;
            const techVal = bulkForm.querySelector('[name="technician_id"]')?.value;
            const provVal = bulkForm.querySelector('[name="provider_profile_id"]')?.value;

            if (!statusVal && !techVal && !provVal) {
                e.preventDefault();
                alert(@json(__('Select a status, a technician, or a provider to update.')));
                return;
            }
        });
    }
});
</script>
@endpush
