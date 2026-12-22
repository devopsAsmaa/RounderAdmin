@extends('layouts.admin')
@section('title', __('Edit slider') . ' · Rounder')

@section('body')
<main class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-regular fa-pen-to-square text-rounder-orange"></i>
                <span>{{ __('Edit slider') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Update the slider image, title, subtitle, or display order.') }}</p>
        </div>
        <a href="{{ route('admin.sliders.index') }}" class="btn btn-outline-secondary rounded-3 px-3">
            <i class="fa-solid fa-arrow-right me-1"></i> {{ __('Back to list') }}
        </a>
    </div>

    @include('admin.partials.feedback')

    <form method="POST" action="{{ route('admin.sliders.update', $slider->id) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        <div class="row g-4">
            <div class="col-12 col-lg-8">
                {{-- العربية --}}
                <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                    <h2 class="h6 fw-bold mb-3 d-flex align-items-center gap-2">
                        <span class="badge bg-primary-subtle text-primary rounded-pill">AR</span>
                        <span>{{ __('Arabic content (required)') }}</span>
                    </h2>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('Title') }} <span class="text-danger">*</span></label>
                        <input type="text" name="title_ar" value="{{ old('title_ar', $transAr?->title) }}" class="form-control @error('title_ar') is-invalid @enderror" maxlength="180" required>
                        @error('title_ar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label fw-semibold">{{ __('Subtitle') }}</label>
                        <textarea name="subtitle_ar" rows="3" class="form-control @error('subtitle_ar') is-invalid @enderror" maxlength="1000">{{ old('subtitle_ar', $transAr?->subtitle) }}</textarea>
                        @error('subtitle_ar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                {{-- الإنجليزية --}}
                <div class="card border-0 shadow-sm rounded-4 p-4">
                    <h2 class="h6 fw-bold mb-3 d-flex align-items-center gap-2">
                        <span class="badge bg-secondary-subtle text-secondary rounded-pill">EN</span>
                        <span>{{ __('English content (optional)') }}</span>
                    </h2>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Title</label>
                        <input type="text" name="title_en" value="{{ old('title_en', $transEn?->title) }}" dir="ltr" class="form-control @error('title_en') is-invalid @enderror" maxlength="180">
                        @error('title_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label fw-semibold">Subtitle</label>
                        <textarea name="subtitle_en" rows="3" dir="ltr" class="form-control @error('subtitle_en') is-invalid @enderror" maxlength="1000">{{ old('subtitle_en', $transEn?->subtitle) }}</textarea>
                        @error('subtitle_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                {{-- الصورة والإعدادات --}}
                <div class="card border-0 shadow-sm rounded-4 p-4">
                    <h2 class="h6 fw-bold mb-3">{{ __('Image and display settings') }}</h2>

                    @if($slider->image_url)
                        <div class="mb-3">
                            <div class="small text-secondary mb-1">{{ __('Current image:') }}</div>
                            <img src="{{ $slider->image_url }}" alt="{{ $transAr?->title }}" class="img-fluid rounded-3 border w-100 object-fit-cover" style="max-height: 180px;">
                        </div>
                    @endif

                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('Change image (optional)') }}</label>
                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control @error('image') is-invalid @enderror">
                        <div class="form-text">{{ __('Leave empty to keep the current image (max 5MB).') }}</div>
                        @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">{{ __('Sort order') }}</label>
                        <input type="number" name="sort_order" value="{{ old('sort_order', $slider->sort_order) }}" min="0" class="form-control @error('sort_order') is-invalid @enderror">
                        @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="form-check form-switch mb-4">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $slider->is_active))>
                        <label class="form-check-label fw-semibold" for="is_active">{{ __('Enable and show in the app') }}</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 mb-2">
                        <i class="fa-solid fa-floppy-disk me-1"></i> {{ __('Save changes') }}
                    </button>
                    <a href="{{ route('admin.sliders.index') }}" class="btn btn-light border w-100 py-2 rounded-3 text-secondary">
                        {{ __('Cancel') }}
                    </a>
                </div>
            </div>
        </div>
    </form>
</main>
@endsection
