@extends('layouts.provider')
@section('title', __('Emergency requests'))
@section('body')
@php
    $paymentFilter = $selectedPaymentStatus ?? null;
    $statusFilter = $selectedStatus ?? null;
@endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <h1 class="h3 fw-bold mb-0">{{ __('Emergency requests') }}</h1>
    <div class="d-flex flex-wrap align-items-center gap-2">
        <div class="d-flex flex-wrap gap-1" role="group" aria-label="{{ __('Payment status') }}">
            <a href="{{ route('provider.emergencies.index', array_filter(['status' => $statusFilter])) }}"
               class="btn btn-sm {{ empty($paymentFilter) ? 'btn-dark' : 'btn-outline-secondary' }}">
                {{ __('All') }}
            </a>
            <a href="{{ route('provider.emergencies.index', array_filter(['status' => $statusFilter, 'payment_status' => 'paid'])) }}"
               class="btn btn-sm {{ $paymentFilter === 'paid' ? 'btn-success' : 'btn-outline-success' }}">
                <i class="fa-solid fa-circle-check me-1"></i>{{ __('Paid') }}
            </a>
            <a href="{{ route('provider.emergencies.index', array_filter(['status' => $statusFilter, 'payment_status' => 'unpaid'])) }}"
               class="btn btn-sm {{ $paymentFilter === 'unpaid' ? 'btn-secondary' : 'btn-outline-secondary' }}">
                <i class="fa-regular fa-clock me-1"></i>{{ __('Unpaid') }}
            </a>
        </div>
        @if(!empty($visibleStatuses) && $visibleStatuses->isNotEmpty())
            <div class="vr d-none d-md-block mx-1"></div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('provider.emergencies.index', array_filter(['payment_status' => $paymentFilter])) }}" class="btn btn-sm {{ empty($statusFilter) ? 'btn-primary' : 'btn-outline-secondary' }}">
                    {{ __('All statuses') }}
                </a>
                @foreach($visibleStatuses as $st)
                    <a href="{{ route('provider.emergencies.index', array_filter(['status' => $st->code, 'payment_status' => $paymentFilter])) }}" class="btn btn-sm {{ $statusFilter === $st->code ? 'btn-primary' : 'btn-outline-secondary' }}">
                        {{ $st->translations->firstWhere('locale', app()->getLocale())?->name ?? $st->code }}
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</div>
<section class="panel p-3 p-lg-4">
    @include('provider.emergencies.table', ['emergencies' => $emergencies])
    <div class="mt-3">{{ $emergencies->links() }}</div>
</section>
@endsection
