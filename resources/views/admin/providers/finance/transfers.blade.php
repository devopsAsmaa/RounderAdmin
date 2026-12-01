@extends('layouts.admin')
@section('title', __('Transfers ledger').' · Rounder')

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
    .card-kpi-orange {
        border-top: 3.5px solid var(--orange) !important;
    }
</style>

<main class="container-xxl px-3 px-lg-4 py-4">
    {{-- Header & Title --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold text-dark mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-money-bill-transfer text-orange" style="color: #FB822F;"></i>
                {{ __('Transfers ledger') }}
            </h1>
            <p class="text-secondary small mb-0">
                {{ __('Track all bank payouts and transfers sent to service providers with attached receipts.') }}
            </p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-orange px-3 py-2 fw-semibold d-inline-flex align-items-center gap-2 shadow-sm"
                    data-bs-toggle="modal" data-bs-target="#createTransferModal">
                <i class="fa-solid fa-plus-circle"></i>
                <span>{{ __('Record payout transfer') }}</span>
            </button>
            <a href="{{ route('admin.providers.transfers.export', request()->query()) }}"
               class="btn btn-outline-success px-3 py-2 fw-semibold d-inline-flex align-items-center gap-2 shadow-sm">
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

    {{-- Flash Errors --}}
    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
            <h6 class="fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-triangle-exclamation"></i>
                {{ __('Please correct the errors below:') }}
            </h6>
            <ul class="mb-0 small">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('Close') }}"></button>
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 h-100 card-kpi-orange">
                <div class="card-body p-3 p-lg-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-secondary small fw-semibold">{{ __('Total transferred amounts') }}</span>
                            <span class="rounded-circle p-2 bg-success-subtle text-success">
                                <i class="fa-solid fa-arrow-up-right-from-square"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-dark">{{ number_format($filteredTotals['amount'], 2) }}</span>
                            <span class="text-secondary small fw-medium">{{ __('SAR') }}</span>
                        </div>
                    </div>
                    <div class="text-muted small mt-2">
                        {{ __('Total payouts filtered in ledger') }}
                    </div>
                </div>
            </div>
        </div>

        <div class="col-sm-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 p-lg-4 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="text-secondary small fw-semibold">{{ __('Transfers count') }}</span>
                            <span class="rounded-circle p-2 bg-primary-subtle text-primary">
                                <i class="fa-solid fa-receipt"></i>
                            </span>
                        </div>
                        <div class="d-flex align-items-baseline gap-1.5 mt-1">
                            <span class="fs-4 fw-bold text-dark">{{ $filteredTotals['count'] }}</span>
                        </div>
                    </div>
                    <div class="text-muted small mt-2">
                        {{ __('Completed transfer operations') }}
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Search & Filters --}}
    <div class="panel p-3 p-lg-4 shadow-sm mb-4" style="border-radius: 16px; background: #fff;">
        <form method="get" action="{{ route('admin.providers.transfers.index') }}">
            <div class="row g-3 align-items-end">
                <div class="col-12 col-md-4 col-xl-3">
                    <label class="form-label small text-secondary fw-semibold">{{ __('Quick search') }}</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                        <input type="text" name="q" value="{{ $input['q'] ?? '' }}" class="form-control border-start-0"
                               placeholder="{{ __('Search by reference, provider, notes...') }}">
                    </div>
                </div>

                <div class="col-12 col-md-3 col-xl-3">
                    <label class="form-label small text-secondary fw-semibold">{{ __('Provider') }}</label>
                    <select name="provider_id" class="form-select select2-provider">
                        <option value="">{{ __('All providers') }}</option>
                        @foreach($providersList as $p)
                            <option value="{{ $p->id }}" {{ (string)($input['provider_id'] ?? '') === (string)$p->id ? 'selected' : '' }}>
                                {{ $p->company_name ?: ($p->trade_name ?: 'Provider #'.$p->id) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold">{{ __('Date from') }}</label>
                    <input type="date" name="date_from" value="{{ $input['date_from'] ?? '' }}" class="form-control">
                </div>

                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label small text-secondary fw-semibold">{{ __('Date to') }}</label>
                    <input type="date" name="date_to" value="{{ $input['date_to'] ?? '' }}" class="form-control">
                </div>

                <div class="col-12 col-md-1 col-xl-2 d-flex gap-2">
                    <button type="submit" class="btn btn-orange px-3 flex-fill">
                        <i class="fa-solid fa-filter me-1"></i> {{ __('Filter') }}
                    </button>
                    @if(!empty($input['q']) || !empty($input['provider_id']) || !empty($input['date_from']) || !empty($input['date_to']))
                        <a href="{{ route('admin.providers.transfers.index') }}" class="btn btn-outline-secondary px-3" title="{{ __('Reset filters') }}">
                            <i class="fa-solid fa-rotate-left"></i>
                        </a>
                    @endif
                </div>
            </div>
        </form>
    </div>

    {{-- Transfers Table --}}
    <div class="panel p-3 p-lg-4 shadow-sm" style="border-radius: 16px; background: #fff;">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="border-collapse: separate; border-spacing: 0;">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3" style="width: 5%;">#</th>
                        <th style="width: 24%;">{{ __('Provider / Company') }}</th>
                        <th class="text-end" style="width: 15%;">{{ __('Transferred amount') }}</th>
                        <th style="width: 15%;">{{ __('Reference / Bank receipt') }}</th>
                        <th style="width: 12%;">{{ __('Transfer date') }}</th>
                        <th class="text-center" style="width: 14%;">{{ __('Receipt image') }}</th>
                        <th style="width: 15%;">{{ __('Recorded by') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($transfers as $transfer)
                        <tr>
                            <td class="ps-3 text-muted small">
                                {{ ($transfers->firstItem() ?? 1) + $loop->index }}
                            </td>
                            <td>
                                <div class="fw-bold text-dark">{{ $transfer->providerProfile?->company_name ?? '—' }}</div>
                                @if($transfer->providerProfile?->user?->phone)
                                    <div class="small text-muted mt-0.5 d-inline-flex align-items-center gap-1">
                                        <i class="fa-solid fa-phone text-secondary opacity-75" style="font-size: 0.72rem;"></i>
                                        <span dir="ltr">{{ $transfer->providerProfile->user->phone }}</span>
                                    </div>
                                @endif
                            </td>
                            <td class="text-end">
                                <div class="d-flex align-items-baseline justify-content-end gap-1">
                                    <span class="fw-bold text-success fs-6">
                                        {{ number_format($transfer->amount, 2) }}
                                    </span>
                                    <span class="text-secondary small">{{ __('SAR') }}</span>
                                </div>
                            </td>
                            <td>
                                @if($transfer->reference_number)
                                    <span class="badge bg-light text-dark border px-2 py-1">
                                        <i class="fa-solid fa-hashtag text-secondary opacity-75 me-0.5"></i> {{ $transfer->reference_number }}
                                    </span>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                                @if($transfer->notes)
                                    <div class="small text-muted text-truncate mt-1" style="max-width: 180px;" title="{{ $transfer->notes }}">
                                        {{ $transfer->notes }}
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="text-dark small">{{ $transfer->transfer_date?->format('Y-m-d') }}</div>
                            </td>
                            <td class="text-center">
                                @if($transfer->receipt_photo_path)
                                    <button type="button" class="btn btn-sm btn-outline-primary px-2 py-1 d-inline-flex align-items-center gap-1 rounded-pill"
                                            data-bs-toggle="modal" data-bs-target="#receiptModal-{{ $transfer->id }}">
                                        <i class="fa-solid fa-image"></i>
                                        <span class="small">{{ __('View receipt') }}</span>
                                    </button>
                                @else
                                    <span class="badge bg-light text-muted border small">{{ __('No receipt') }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="small text-dark fw-semibold">{{ $transfer->admin?->name ?? 'System' }}</div>
                                <div class="text-muted" style="font-size: 0.75rem;">{{ $transfer->created_at->format('Y-m-d H:i') }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-5">
                                <i class="fa-solid fa-money-bill-transfer fa-2x mb-2 text-secondary opacity-50"></i>
                                <div>{{ __('No bank transfer entries recorded yet.') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($transfers->count() > 0)
                    <tfoot class="table-light fw-bold" style="border-top: 2px solid #dee2e6;">
                        <tr>
                            <td class="ps-3 text-dark small">{{ __('Total') }}</td>
                            <td class="text-dark small">{{ __('Transfers count:') }} {{ $filteredTotals['count'] }}</td>
                            <td class="text-end">
                                <div class="d-flex align-items-baseline justify-content-end gap-1">
                                    <span class="fw-bold text-success fs-6">{{ number_format($filteredTotals['amount'], 2) }}</span>
                                    <span class="text-secondary small">{{ __('SAR') }}</span>
                                </div>
                            </td>
                            <td colspan="4"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>

        {{-- Pagination --}}
        <div class="mt-4">
            {{ $transfers->links() }}
        </div>
    </div>

    {{-- Modal: Record New Transfer --}}
    <div class="modal fade" id="createTransferModal" tabindex="-1" aria-labelledby="createTransferModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 520px;">
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-header border-bottom pb-3">
                    <div class="d-flex align-items-center gap-2">
                        <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 42px; height: 42px; background: #fff0e6; color: #FB822F;">
                            <i class="fa-solid fa-money-bill-transfer fs-5"></i>
                        </div>
                        <div>
                            <h5 class="modal-title fw-bold mb-0 text-dark" id="createTransferModalLabel">{{ __('Record payout transfer') }}</h5>
                            <span class="text-muted small">{{ __('Transfer money to service provider and attach bank receipt') }}</span>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <form method="post" action="{{ route('admin.providers.transfers.store') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body py-3">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">{{ __('Service provider') }} <span class="text-danger">*</span></label>
                            <select name="provider_profile_id" id="modal_provider_select" class="form-select select2-modal-provider" required>
                                <option value="">{{ __('Select provider...') }}</option>
                                @foreach($providersList as $p)
                                    <option value="{{ $p->id }}" {{ (string)old('provider_profile_id', $input['provider_id'] ?? '') === (string)$p->id ? 'selected' : '' }}>
                                        {{ $p->company_name ?: ($p->trade_name ?: 'Provider #'.$p->id) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-dark">{{ __('Transfer amount') }} ({{ __('SAR') }}) <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" class="form-control" placeholder="0.00" required>
                                    <span class="input-group-text bg-light text-muted small">{{ __('SAR') }}</span>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold text-dark">{{ __('Transfer date') }} <span class="text-danger">*</span></label>
                                <input type="date" name="transfer_date" value="{{ old('transfer_date', date('Y-m-d')) }}" class="form-control" required>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">{{ __('Reference / Transaction number') }}</label>
                            <input type="text" name="reference_number" value="{{ old('reference_number') }}" class="form-control" placeholder="e.g. TR-2026-98124">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold text-dark">{{ __('Attach receipt / proof photo') }}</label>
                            <input type="file" name="receipt_photo" class="form-control" accept="image/png,image/jpeg,image/webp,application/pdf">
                            <span class="text-muted" style="font-size: 0.75rem;">{{ __('Allowed: JPG, PNG, WEBP, PDF (Max 5MB)') }}</span>
                        </div>

                        <div class="mb-0">
                            <label class="form-label small fw-semibold text-dark">{{ __('Notes / Description') }}</label>
                            <textarea name="notes" rows="2" class="form-control" placeholder="{{ __('Optional transfer details or bank name...') }}">{{ old('notes') }}</textarea>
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

    {{-- Modals: Receipt Image Lightboxes --}}
    @foreach($transfers as $transfer)
        {{-- Receipt Modal --}}
        @if($transfer->receipt_photo_path)
            <div class="modal fade" id="receiptModal-{{ $transfer->id }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content rounded-4 border-0 shadow">
                        <div class="modal-header border-bottom pb-2">
                            <div>
                                <h6 class="modal-title fw-bold text-dark mb-0">{{ __('Bank transfer receipt') }} #{{ $transfer->id }}</h6>
                                <span class="text-muted small">{{ $transfer->providerProfile?->company_name }} — {{ $transfer->transfer_date?->format('Y-m-d') }}</span>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                        </div>
                        <div class="modal-body text-center p-3 bg-light">
                            @php
                                $ext = pathinfo($transfer->receipt_photo_path, PATHINFO_EXTENSION);
                            @endphp
                            @if(strtolower($ext) === 'pdf')
                                <div class="py-4">
                                    <i class="fa-solid fa-file-pdf fa-4x text-danger mb-3"></i>
                                    <div>
                                        <a href="{{ $transfer->receipt_url }}" target="_blank" class="btn btn-orange px-4 py-2">
                                            <i class="fa-solid fa-download me-1"></i> {{ __('Open PDF receipt') }}
                                        </a>
                                    </div>
                                </div>
                            @else
                                <img src="{{ $transfer->receipt_url }}" alt="Receipt" class="img-fluid rounded-3 shadow-sm" style="max-height: 520px; object-fit: contain;">
                            @endif
                            <div class="mt-3 d-flex justify-content-between align-items-center bg-white p-2 rounded-3 border">
                                <span class="small text-muted">{{ __('Amount:') }} <strong class="text-success">{{ number_format($transfer->amount, 2) }} {{ __('SAR') }}</strong></span>
                                @if($transfer->reference_number)
                                    <span class="small text-muted">{{ __('Reference:') }} <strong>{{ $transfer->reference_number }}</strong></span>
                                @endif
                                <a href="{{ $transfer->receipt_url }}" target="_blank" download class="btn btn-sm btn-outline-secondary">
                                    <i class="fa-solid fa-arrow-down-to-line me-1"></i> {{ __('Download') }}
                                </a>
                            </div>
                        </div>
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

    if ($('#modal_provider_select').length) {
        $('#modal_provider_select').select2({
            theme: 'bootstrap-5',
            dir: isRtl ? 'rtl' : 'ltr',
            placeholder: "{{ __('Select provider...') }}",
            dropdownParent: $('#createTransferModal'),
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
    }
});
</script>
@endpush
