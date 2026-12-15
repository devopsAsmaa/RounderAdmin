@php
    $names = $names ?? collect();
@endphp

<form method="post" action="{{ $action }}">
    @csrf
    @if(($method ?? 'POST') !== 'POST')
        @method($method)
    @endif

    {{-- Section: Basic Settings --}}
    <div class="mb-4">
        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <i class="fa-solid fa-sliders text-rounder-orange"></i>
            <span>{{ __('Basic settings') }}</span>
        </h6>

        <div class="row g-3">
            <div class="col-md-5">
                <label class="form-label small fw-semibold text-secondary">
                    {{ __('Emergency type code') }} <span class="text-muted fw-normal">({{ __('Optional') }})</span>
                </label>
                <div class="input-group">
                    <span class="input-group-text bg-white text-secondary border-end-0" style="border-radius: 0 10px 10px 0;">
                        <i class="fa-solid fa-barcode"></i>
                    </span>
                    <input name="code"
                           value="{{ old('code', $emergencyType?->code) }}"
                           class="form-control border-start-0 font-monospace @error('code') is-invalid @enderror"
                           maxlength="60"
                           pattern="[A-Za-z0-9_-]+"
                           placeholder="e.g. water_leak, power_outage, fire_alarm"
                           style="border-radius: 10px 0 0 10px;">
                    @error('code')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror
                </div>
                <small class="text-muted d-block mt-1">{{ __('Unique slug/identifier. Generated automatically if left blank.') }}</small>
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-semibold text-secondary">
                    <i class="fa-regular fa-clock text-rounder-orange me-1"></i> {{ __('Expected technician repair time (minutes)') }}
                </label>
                <div class="input-group">
                    <input name="estimated_time_minutes"
                           type="number"
                           min="1"
                           max="10080"
                           value="{{ old('estimated_time_minutes', $emergencyType?->estimated_time_minutes ?? 30) }}"
                           class="form-control font-monospace @error('estimated_time_minutes') is-invalid @enderror"
                           style="border-radius: 0 10px 10px 0;">
                    <span class="input-group-text bg-white text-secondary" style="border-radius: 10px 0 0 10px;">
                        {{ __('minutes') }}
                    </span>
                </div>
                @error('estimated_time_minutes')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-semibold text-secondary">
                    <i class="fa-solid fa-toggle-on text-rounder-orange me-1"></i> {{ __('Status') }}
                </label>
                <select name="is_active" class="form-select @error('is_active') is-invalid @enderror" style="border-radius: 10px;">
                    <option value="1" @selected((int) old('is_active', $emergencyType?->is_active ?? 1) === 1)>{{ __('Active') }}</option>
                    <option value="0" @selected((int) old('is_active', $emergencyType?->is_active ?? 1) === 0)>{{ __('Inactive') }}</option>
                </select>
                @error('is_active')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>
    </div>

    <hr class="my-4 text-muted opacity-25">

    {{-- Section: Multilingual Names --}}
    <div class="mb-4">
        <h6 class="fw-bold text-dark mb-3 d-flex align-items-center gap-2">
            <i class="fa-solid fa-language text-rounder-orange"></i>
            <span>{{ __('Multilingual names') }}</span>
        </h6>

        <div class="row g-3">
            @php
                $typeLangs = [
                    'ar' => ['label' => 'العربية', 'flag' => '🇸🇦', 'placeholder' => 'مثال: تسرب مياه، انقطاع كهرباء', 'required' => true],
                    'en' => ['label' => 'English', 'flag' => '🇬🇧', 'placeholder' => 'e.g. Water Leak, Power Outage', 'required' => false],
                    'ur' => ['label' => 'اردو', 'flag' => '🇵🇰', 'placeholder' => 'مثال: پانی کا رساؤ', 'required' => false],
                ];
            @endphp

            @foreach($typeLangs as $langCode => $meta)
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold text-secondary d-flex align-items-center justify-content-between">
                        <span>
                            <span class="me-1">{{ $meta['flag'] }}</span>
                            {{ __('Emergency type name') }} ({{ $meta['label'] }})
                            @if($meta['required'])
                                <span class="text-danger">*</span>
                            @endif
                        </span>
                        @if($meta['required'])
                            <span class="badge bg-danger-subtle text-danger" style="font-size: 0.7rem;">{{ __('Required') }}</span>
                        @else
                            <span class="badge bg-light text-muted border" style="font-size: 0.7rem;">{{ __('Optional') }}</span>
                        @endif
                    </label>
                    <input type="text"
                           name="name_{{ $langCode }}"
                           value="{{ old('name_'.$langCode, $names[$langCode] ?? '') }}"
                           class="form-control @error('name_'.$langCode) is-invalid @enderror"
                           @required($meta['required'])
                           maxlength="120"
                           placeholder="{{ $meta['placeholder'] }}"
                           style="border-radius: 10px;"
                           dir="{{ in_array($langCode, ['ar', 'ur']) ? 'rtl' : 'ltr' }}">
                    @error('name_'.$langCode)
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            @endforeach
        </div>
    </div>

    {{-- Form Actions --}}
    <div class="d-flex justify-content-end gap-2 pt-3 border-top">
        <a href="{{ route('admin.emergency-types.index') }}" class="btn btn-outline-secondary px-4" style="border-radius: 10px;">
            {{ __('Cancel') }}
        </a>
        <button type="submit" class="btn btn-brand px-4 py-2 d-inline-flex align-items-center gap-2 shadow-sm" style="border-radius: 10px;">
            <i class="fa-solid fa-check"></i>
            <span>{{ __('Save') }}</span>
        </button>
    </div>
</form>
