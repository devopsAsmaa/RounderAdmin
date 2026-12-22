@extends('layouts.admin')
@section('title', 'إضافة سلايدر جديد · Rounder')

@section('body')
<main class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-plus-circle text-rounder-orange"></i>
                <span>إضافة سلايدر إعلاني جديد</span>
            </h1>
            <p class="text-secondary mb-0 small">ارفع صورة الإعلان وأدخل العنوان والوصف بالعربية (ويمكنك إضافة الإنجليزية اختيارياً).</p>
        </div>
        <a href="{{ route('admin.sliders.index') }}" class="btn btn-outline-secondary rounded-3 px-3">
            <i class="fa-solid fa-arrow-right me-1"></i> العودة للقائمة
        </a>
    </div>

    @include('admin.partials.feedback')

    <form method="POST" action="{{ route('admin.sliders.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="row g-4">
            <div class="col-12 col-lg-8">
                {{-- العربية --}}
                <div class="card border-0 shadow-sm rounded-4 p-4 mb-4">
                    <h2 class="h6 fw-bold mb-3 d-flex align-items-center gap-2">
                        <span class="badge bg-primary-subtle text-primary rounded-pill">AR</span>
                        <span>المحتوى العربي (إلزامي)</span>
                    </h2>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">العنوان <span class="text-danger">*</span></label>
                        <input type="text" name="title_ar" value="{{ old('title_ar') }}" class="form-control @error('title_ar') is-invalid @enderror" maxlength="180" required placeholder="مثال: خصم 20% على صيانة التكييف">
                        @error('title_ar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label fw-semibold">الوصف (Subtitle)</label>
                        <textarea name="subtitle_ar" rows="3" class="form-control @error('subtitle_ar') is-invalid @enderror" maxlength="1000" placeholder="وصف مختصر يظهر أسفل العنوان">{{ old('subtitle_ar') }}</textarea>
                        @error('subtitle_ar')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                {{-- الإنجليزية --}}
                <div class="card border-0 shadow-sm rounded-4 p-4">
                    <h2 class="h6 fw-bold mb-3 d-flex align-items-center gap-2">
                        <span class="badge bg-secondary-subtle text-secondary rounded-pill">EN</span>
                        <span>المحتوى الإنجليزي (اختياري)</span>
                    </h2>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Title</label>
                        <input type="text" name="title_en" value="{{ old('title_en') }}" dir="ltr" class="form-control @error('title_en') is-invalid @enderror" maxlength="180" placeholder="e.g. 20% off AC maintenance">
                        @error('title_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <label class="form-label fw-semibold">Subtitle</label>
                        <textarea name="subtitle_en" rows="3" dir="ltr" class="form-control @error('subtitle_en') is-invalid @enderror" maxlength="1000" placeholder="Short description shown under the title">{{ old('subtitle_en') }}</textarea>
                        @error('subtitle_en')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                {{-- الصورة والإعدادات --}}
                <div class="card border-0 shadow-sm rounded-4 p-4">
                    <h2 class="h6 fw-bold mb-3">الصورة وإعدادات العرض</h2>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">صورة السلايدر <span class="text-danger">*</span></label>
                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control @error('image') is-invalid @enderror" required>
                        <div class="form-text">الصيغ المسموحة: JPG, PNG, WEBP (الحد الأقصى 5MB).</div>
                        @error('image')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">الترتيب</label>
                        <input type="number" name="sort_order" value="{{ old('sort_order', 0) }}" min="0" class="form-control @error('sort_order') is-invalid @enderror">
                        <div class="form-text">الرقم الأصغر يظهر أولاً في السلايدر.</div>
                        @error('sort_order')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="form-check form-switch mb-4">
                        <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', true))>
                        <label class="form-check-label fw-semibold" for="is_active">تفعيل وعرض في التطبيق</label>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 rounded-3 mb-2">
                        <i class="fa-solid fa-check me-1"></i> حفظ السلايدر
                    </button>
                    <a href="{{ route('admin.sliders.index') }}" class="btn btn-light border w-100 py-2 rounded-3 text-secondary">
                        إلغاء
                    </a>
                </div>
            </div>
        </div>
    </form>
</main>
@endsection
