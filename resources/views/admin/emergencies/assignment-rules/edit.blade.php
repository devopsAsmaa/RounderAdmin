@extends('layouts.admin')
@section('title', __('Edit assignment rule') . ' · Rounder')
@section('body')
<main class="container py-4">
    {{-- Top Header & Navigation --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <a class="btn btn-sm btn-outline-secondary rounded-pill px-3" href="{{ route('admin.emergency-assignment-rules.index') }}">
                    <i class="fa-solid fa-arrow-right me-1"></i> {{ __('Emergency assignment rules') }}
                </a>
                <span class="text-muted">/</span>
                <span class="text-secondary small fw-semibold">{{ __('Edit assignment rule') }}</span>
            </div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-diagram-project text-rounder-orange"></i>
                <span>{{ __('Edit assignment rule') }} #{{ $rule->id }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Update provider, emergency type, technician, region, covered cities, and rule priority.') }}</p>
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Main Panel Form --}}
    <div class="panel p-3 p-lg-4 shadow-sm" style="border-top: 3px solid var(--orange, #fb822f); border-radius: 14px;">
        @adminCan('admin.emergency-assignment-rules.update', 'PUT')
            @include('admin.emergencies.assignment-rules.partials.form', [
                'action' => route('admin.emergency-assignment-rules.update', $rule->id),
                'method' => 'PUT',
                'rule' => $rule,
            ])
        @endadminCan
    </div>
</main>
@endsection
