@extends('layouts.admin')
@section('title', __('Sliders and ads management') . ' · Rounder')

@section('body')
<main class="container py-4">
    {{-- Header --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-images text-rounder-orange" style="font-size: 1.4rem;"></i>
                <span>{{ __('Sliders and ads management') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Manage promotional banners displayed in the app slider.') }}</p>
        </div>
        <div class="d-flex align-items-center gap-2">
           
            @adminCan('admin.sliders.create')
            <a href="{{ route('admin.sliders.create') }}" class="btn btn-primary d-inline-flex align-items-center gap-1 rounded-3">
                <i class="fa-solid fa-plus"></i>
                <span>{{ __('Add new slider') }}</span>
            </a>
            @endadminCan
        </div>
    </div>

    @include('admin.partials.feedback')

    {{-- Search Bar --}}
    <div class="card border-0 shadow-sm rounded-4 mb-4 p-3" style="background: #ffffff;">
        <form method="GET" action="{{ route('admin.sliders.index') }}" class="row g-2 align-items-center">
            <div class="col-12 col-md-9">
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0"><i class="fa-solid fa-magnifying-glass text-secondary"></i></span>
                    <input type="text" name="q" value="{{ $q ?? '' }}" class="form-control border-start-0" placeholder="{{ __('Search by title or subtitle...') }}">
                </div>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100 rounded-3">
                    <i class="fa-solid fa-magnifying-glass me-1"></i> {{ __('Search') }}
                </button>
                @if(!empty($q))
                    <a href="{{ route('admin.sliders.index') }}" class="btn btn-light border rounded-3" title="{{ __('Reset') }}">
                        <i class="fa-solid fa-rotate-left"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>

    {{-- Sliders Table --}}
    <div class="panel p-3 p-lg-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 780px;">
                <thead class="bg-light-subtle">
                    <tr class="text-secondary small fw-bold">
                        <th style="width: 55px;">#</th>
                        <th style="width: 140px;">{{ __('Image') }}</th>
                        <th>{{ __('Title and subtitle') }}</th>
                        <th class="text-center" style="width: 85px;">{{ __('Sort order') }}</th>
                        <th class="text-center" style="width: 110px;">{{ __('Status') }}</th>
                        <th class="text-end pe-3" style="width: 155px;">{{ __('Actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sliders as $item)
                        @php
                            $locale = app()->getLocale();
                            $trans = $item->translations->firstWhere('locale', $locale)
                                ?? $item->translations->firstWhere('locale', 'ar')
                                ?? $item->translations->first();
                        @endphp
                        <tr>
                            <td class="fw-semibold text-secondary">{{ $loop->iteration }}</td>
                            <td>
                                @if($item->image_url)
                                    <img src="{{ $item->image_url }}" alt="{{ $trans?->title ?? 'Slider' }}" class="rounded-3 border object-fit-cover" style="width: 120px; height: 64px;">
                                @else
                                    <div class="rounded-3 border bg-light d-flex align-items-center justify-content-center text-muted" style="width: 120px; height: 64px;">
                                        <i class="fa-regular fa-image"></i>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-bold text-dark mb-1">
                                    {{ $trans?->title ?? '—' }}
                                </div>
                                <div class="text-secondary small text-truncate" style="max-width: 440px;">
                                    {{ $trans?->subtitle ?: '—' }}
                                </div>
                            </td>
                            <td class="text-center font-monospace fw-bold text-secondary">
                                {{ $item->sort_order }}
                            </td>
                            <td class="text-center">
                                @adminCan('admin.sliders.edit')
                                <form method="POST" action="{{ route('admin.sliders.toggle', $item->id) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm p-0 border-0 bg-transparent" title="{{ __('Click to toggle status') }}">
                                        @if($item->is_active)
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill">
                                                <i class="fa-solid fa-circle-check me-1"></i> {{ __('Active') }}
                                            </span>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 rounded-pill">
                                                <i class="fa-solid fa-circle-xmark me-1"></i> {{ __('Inactive') }}
                                            </span>
                                        @endif
                                    </button>
                                </form>
                                @else
                                    @if($item->is_active)
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill">{{ __('Active') }}</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1 rounded-pill">{{ __('Inactive') }}</span>
                                    @endif
                                @endadminCan
                            </td>
                            <td class="text-end pe-3 text-nowrap">
                                @adminCan('admin.sliders.edit')
                                <a href="{{ route('admin.sliders.edit', $item->id) }}" class="btn btn-sm btn-outline-primary rounded-2 px-2.5 py-1 me-1">
                                    <i class="fa-regular fa-pen-to-square"></i>
                                    <span>{{ __('Edit') }}</span>
                                </a>
                                @endadminCan

                                @adminCan('admin.sliders.delete')
                                <form method="POST" action="{{ route('admin.sliders.destroy', $item->id) }}" class="d-inline" onsubmit="return confirm('{{ __('Are you sure you want to permanently delete this slider?') }}');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-2 px-2 py-1" title="{{ __('Delete') }}">
                                        <i class="fa-regular fa-trash-can"></i>
                                    </button>
                                </form>
                                @endadminCan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <div class="mb-2"><i class="fa-solid fa-images fa-2x text-muted opacity-50"></i></div>
                                <div class="fw-semibold">{{ __('No sliders have been added yet') }}</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</main>
@endsection
