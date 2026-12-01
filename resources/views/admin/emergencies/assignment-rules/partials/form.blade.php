@php
    $locale = $locale ?? app()->getLocale();
    $initialProviderId = (string) old('provider_profile_id', $rule?->provider_profile_id ?? '');
    $initialTechnicianId = (string) old('technician_id', $rule?->technician_id ?? '');
    $initialRegionId = (string) old('region_id', $rule?->region_id ?? '');
    $initialCityIds = array_values(array_map('intval', (array) old('city_ids', $selectedCityIds ?? [])));
@endphp

<form method="post" action="{{ $action }}" id="emergencyRuleForm">
    @csrf
    @if(($method ?? 'POST') !== 'POST')
        @method($method)
    @endif
    <input type="hidden" name="city_ids_json" id="cityIdsJson">

    <div class="row g-3">
        {{-- 1. مزود الخدمة --}}
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="providerSelect">
                <i class="fa-solid fa-user-tie text-primary me-1"></i> {{ __('Provider') }} <span class="text-danger">*</span>
            </label>
            <select name="provider_profile_id" id="providerSelect" class="form-select @error('provider_profile_id') is-invalid @enderror" required>
                <option value="">-- {{ __('Select provider') }} --</option>
                @foreach($providers as $provider)
                    <option value="{{ $provider->id }}" @selected($initialProviderId === (string) $provider->id)>
                        {{ $provider->company_name }}
                    </option>
                @endforeach
            </select>
            @error('provider_profile_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        {{-- 2. الفني التابع للمزود --}}
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="technicianSelect">
                <i class="fa-solid fa-user-gear text-rounder-orange me-1"></i> {{ __('Technician') }} <span class="text-danger">*</span>
            </label>
            <select name="technician_id" id="technicianSelect" class="form-select @error('technician_id') is-invalid @enderror" required disabled>
                <option value="">-- {{ __('Select provider first') }} --</option>
            </select>
            <small id="technicianHelp" class="text-muted d-none mt-1"></small>
            @error('technician_id')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>

        {{-- 3. خدمة / نوع الطوارئ --}}
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="emergencyTypeSelect">
                <i class="fa-solid fa-bolt text-danger me-1"></i> {{ __('Emergency type') }}
            </label>
            <select name="emergency_type_id" id="emergencyTypeSelect" class="form-select @error('emergency_type_id') is-invalid @enderror">
                <option value="">{{ __('All emergency types (General rule)') }}</option>
                @foreach($emergencyTypes as $type)
                    @php
                        $tName = $type->translations->firstWhere('locale', $locale)?->name
                            ?? $type->translations->firstWhere('locale', 'ar')?->name
                            ?? $type->code;
                    @endphp
                    <option value="{{ $type->id }}" @selected((string) old('emergency_type_id', $rule?->emergency_type_id ?? '') === (string) $type->id)>
                        {{ $tName }}
                    </option>
                @endforeach
            </select>
            <small class="text-muted d-block mt-1">{{ __('Choose a specific emergency type for higher priority match, or leave as general fallback.') }}</small>
            @error('emergency_type_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        {{-- 4. المنطقة الجغرافية --}}
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="regionSelect">
                <i class="fa-solid fa-map text-primary me-1"></i> {{ __('Region') }} <span class="text-danger">*</span>
            </label>
            <select name="region_id" id="regionSelect" class="form-select @error('region_id') is-invalid @enderror" required>
                <option value="">-- {{ __('Select region') }} --</option>
                @foreach($regions as $region)
                    @php
                        $rName = $region->translations->firstWhere('locale', $locale)?->name
                            ?? $region->translations->firstWhere('locale', 'ar')?->name
                            ?? $region->code;
                    @endphp
                    <option value="{{ $region->id }}" @selected($initialRegionId === (string) $region->id)>
                        {{ $rName }}
                    </option>
                @endforeach
            </select>
            @error('region_id')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        {{-- 5. اختيار المدن (متعدد) --}}
        <div class="col-12" id="citiesCardWrapper">
            <div class="card border">
                <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-semibold">
                            <i class="fa-solid fa-city text-primary me-1"></i> {{ __('Cities') }} <span class="text-danger">*</span>
                        </span>
                        <span class="badge bg-primary rounded-pill" id="selectedCitiesCount">0</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-success" id="btnSelectAll" disabled>
                            <i class="fa-solid fa-check-double me-1"></i> {{ __('Select all') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="btnDeselectAll" disabled>
                            <i class="fa-solid fa-ban me-1"></i> {{ __('Deselect all') }}
                        </button>
                    </div>
                </div>
                <div class="card-body p-3">
                    <div class="row g-2 mb-2">
                        <div class="col-md-6">
                            <input type="text" id="citySearchInput" class="form-control form-control-sm" placeholder="{{ __('Search city') }}" disabled>
                        </div>
                        <div class="col-md-6 text-muted small d-flex align-items-center">
                            <i class="fa-solid fa-circle-info me-1 text-info"></i>
                            {{ __('You can select one or more cities in the selected region.') }}
                        </div>
                    </div>

                    <div id="citiesLoading" class="text-center py-3 d-none">
                        <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                        <span class="ms-2 small text-muted">{{ __('Loading...') }}</span>
                    </div>

                    <div id="citiesPlaceholder" class="text-center py-4 text-muted small">
                        <i class="fa-solid fa-arrow-up me-1"></i> {{ __('Please select a region to load its cities.') }}
                    </div>

                    <div id="citiesContainer" class="d-flex flex-wrap gap-2 pt-2" style="max-height: 280px; overflow-y: auto;"></div>

                    @error('city_ids')
                        <div class="text-danger small mt-2">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        {{-- 6. الأولوية والحالة --}}
        <div class="col-md-6">
            <label class="form-label fw-semibold" for="priorityInput">
                <i class="fa-solid fa-arrow-up-wide-short text-primary me-1"></i> {{ __('Priority') }}
            </label>
            <input type="number" min="0" max="9999" name="priority" id="priorityInput" value="{{ old('priority', $rule?->priority ?? 0) }}" class="form-control font-monospace @error('priority') is-invalid @enderror">
            <small class="text-muted d-block mt-1">{{ __('Higher number has higher precedence when multiple rules match.') }}</small>
            @error('priority')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-md-6">
            <label class="form-label fw-semibold" for="statusSelect">
                <i class="fa-solid fa-toggle-on text-success me-1"></i> {{ __('Status') }}
            </label>
            <select name="is_active" id="statusSelect" class="form-select @error('is_active') is-invalid @enderror">
                <option value="1" @selected((int) old('is_active', $rule?->is_active ?? 1) === 1)>{{ __('Active') }}</option>
                <option value="0" @selected((int) old('is_active', $rule?->is_active ?? 1) === 0)>{{ __('Inactive') }}</option>
            </select>
            @error('is_active')
                <div class="invalid-feedback">{{ $message }}</div>
            @enderror
        </div>

        <div class="col-12 mt-4 d-flex justify-content-end gap-2 pt-3 border-top">
            <a href="{{ route('admin.emergency-assignment-rules.index') }}" class="btn btn-outline-secondary px-4" style="border-radius: 10px;">
                {{ __('Cancel') }}
            </a>
            <button type="submit" class="btn btn-brand px-4 py-2 d-inline-flex align-items-center gap-2 shadow-sm" style="border-radius: 10px;">
                <i class="fa-solid fa-check"></i>
                <span>{{ __('Save') }}</span>
            </button>
        </div>
    </div>
</form>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const providerSelect = document.getElementById('providerSelect');
    const technicianSelect = document.getElementById('technicianSelect');
    const technicianHelp = document.getElementById('technicianHelp');
    const regionSelect = document.getElementById('regionSelect');

    const citiesContainer = document.getElementById('citiesContainer');
    const citiesPlaceholder = document.getElementById('citiesPlaceholder');
    const citiesLoading = document.getElementById('citiesLoading');
    const selectedCitiesCount = document.getElementById('selectedCitiesCount');
    const btnSelectAll = document.getElementById('btnSelectAll');
    const btnDeselectAll = document.getElementById('btnDeselectAll');
    const citySearchInput = document.getElementById('citySearchInput');

    const initialTechId = @json($initialTechnicianId);
    const initialRegionId = @json($initialRegionId);
    const initialCityIds = @json($initialCityIds);

    let firstTechnicianLoad = true;
    let firstRegionLoad = true;

    providerSelect.addEventListener('change', function () {
        const providerId = this.value;
        technicianSelect.innerHTML = '<option value="">-- {{ __('Select technician') }} --</option>';
        technicianHelp.classList.add('d-none');

        if (!providerId) {
            technicianSelect.innerHTML = '<option value="">-- {{ __('Select provider first') }} --</option>';
            technicianSelect.disabled = true;
            return;
        }

        technicianSelect.disabled = true;
        fetch(`{{ url('admin/emergency-assignment-rules/ajax/provider-technicians') }}/${providerId}`)
            .then(res => res.json())
            .then(technicians => {
                technicianSelect.innerHTML = '<option value="">-- {{ __('Select technician') }} --</option>';
                if (!technicians.length) {
                    technicianHelp.textContent = '{{ __('No technicians registered for this provider yet.') }}';
                    technicianHelp.classList.remove('d-none');
                }
                technicians.forEach(tech => {
                    const opt = document.createElement('option');
                    opt.value = tech.id;
                    const phoneText = tech.phone ? ` · ${tech.phone}` : '';
                    const statusText = tech.availability_label ? ` (${tech.availability_label})` : '';
                    opt.textContent = `${tech.name}${phoneText}${statusText}`;
                    if (firstTechnicianLoad && initialTechId && String(tech.id) === String(initialTechId)) {
                        opt.selected = true;
                    }
                    technicianSelect.appendChild(opt);
                });
                firstTechnicianLoad = false;
                technicianSelect.disabled = false;
            })
            .catch(() => {
                firstTechnicianLoad = false;
                technicianSelect.disabled = false;
            });
    });

    regionSelect.addEventListener('change', function () {
        const regionId = this.value;
        citiesContainer.innerHTML = '';
        updateCitiesCount();

        if (!regionId) {
            citiesPlaceholder.classList.remove('d-none');
            btnSelectAll.disabled = true;
            btnDeselectAll.disabled = true;
            citySearchInput.disabled = true;
            return;
        }

        citiesPlaceholder.classList.add('d-none');
        citiesLoading.classList.remove('d-none');
        btnSelectAll.disabled = true;
        btnDeselectAll.disabled = true;
        citySearchInput.disabled = true;

        fetch(`{{ url('admin/emergency-assignment-rules/ajax/region-cities') }}/${regionId}`)
            .then(res => res.json())
            .then(cities => {
                citiesLoading.classList.add('d-none');
                const useSavedSelection = firstRegionLoad && String(regionId) === String(initialRegionId) && initialCityIds.length > 0;
                renderCities(cities, useSavedSelection ? initialCityIds : null);
                firstRegionLoad = false;
                btnSelectAll.disabled = false;
                btnDeselectAll.disabled = false;
                citySearchInput.disabled = false;
            })
            .catch(() => {
                firstRegionLoad = false;
                citiesLoading.classList.add('d-none');
            });
    });

    function renderCities(cities, preselectedIds) {
        citiesContainer.innerHTML = '';
        if (!cities.length) {
            citiesContainer.innerHTML = '<span class="text-muted small p-2">{{ __('No cities in this region') }}</span>';
            updateCitiesCount();
            return;
        }

        cities.forEach(city => {
            const isSelected = Array.isArray(preselectedIds)
                ? preselectedIds.includes(Number(city.id))
                : true;

            const chip = document.createElement('div');
            chip.className = `city-chip badge rounded-pill px-3 py-2 d-inline-flex align-items-center gap-2 border ${isSelected ? 'bg-primary text-white border-primary' : 'bg-light text-secondary border-secondary'}`;
            chip.style.cursor = 'pointer';
            chip.dataset.id = city.id;
            chip.dataset.name = city.name.toLowerCase();

            chip.innerHTML = `
                <span class="city-name">${city.name}</span>
                <i class="fa-solid ${isSelected ? 'fa-xmark' : 'fa-plus'} remove-icon ms-1" style="font-size: 0.85rem;"></i>
                <input type="checkbox" value="${city.id}" ${isSelected ? 'checked' : ''} class="d-none city-checkbox">
            `;

            chip.addEventListener('click', function () {
                setChipState(chip, !chip.querySelector('.city-checkbox').checked);
                updateCitiesCount();
            });

            citiesContainer.appendChild(chip);
        });

        updateCitiesCount();
    }

    function setChipState(chip, checked) {
        const checkbox = chip.querySelector('.city-checkbox');
        const icon = chip.querySelector('.remove-icon');
        checkbox.checked = checked;

        if (checked) {
            chip.classList.remove('bg-light', 'text-secondary', 'border-secondary');
            chip.classList.add('bg-primary', 'text-white', 'border-primary');
            icon.classList.remove('fa-plus');
            icon.classList.add('fa-xmark');
        } else {
            chip.classList.remove('bg-primary', 'text-white', 'border-primary');
            chip.classList.add('bg-light', 'text-secondary', 'border-secondary');
            icon.classList.remove('fa-xmark');
            icon.classList.add('fa-plus');
        }
    }

    btnSelectAll.addEventListener('click', function () {
        citiesContainer.querySelectorAll('.city-chip').forEach(chip => setChipState(chip, true));
        updateCitiesCount();
    });

    btnDeselectAll.addEventListener('click', function () {
        citiesContainer.querySelectorAll('.city-chip').forEach(chip => setChipState(chip, false));
        updateCitiesCount();
    });

    citySearchInput.addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        citiesContainer.querySelectorAll('.city-chip').forEach(chip => {
            chip.classList.toggle('d-none', term !== '' && !chip.dataset.name.includes(term));
        });
    });

    function updateCitiesCount() {
        selectedCitiesCount.textContent = citiesContainer.querySelectorAll('.city-checkbox:checked').length;
    }

    document.getElementById('emergencyRuleForm').addEventListener('submit', function (e) {
        if (!regionSelect.value) {
            e.preventDefault();
            alert('{{ __('Please select a region.') }}');
            return false;
        }

        const ids = Array.from(citiesContainer.querySelectorAll('.city-checkbox:checked'))
            .map(cb => parseInt(cb.value, 10));

        if (!ids.length) {
            e.preventDefault();
            alert('{{ __('Please select at least one city.') }}');
            return false;
        }

        document.getElementById('cityIdsJson').value = JSON.stringify(ids);
    });

    if (providerSelect.value) {
        providerSelect.dispatchEvent(new Event('change'));
    }
    if (regionSelect.value) {
        regionSelect.dispatchEvent(new Event('change'));
    }
});
</script>
@endpush
