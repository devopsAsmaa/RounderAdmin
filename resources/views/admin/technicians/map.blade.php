@extends('layouts.admin')
@section('title', __('Technicians live map') . ' · Rounder')
@section('body')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<style>
    .tracking-map-shell { height: 620px; border-radius: 16px; overflow: hidden; border: 1px solid #dce6e3; z-index: 1; }
    .tech-list-scroll { max-height: 540px; overflow-y: auto; }
    .tech-card { cursor: pointer; transition: all .15s ease; border: 1px solid #e6efec; border-radius: 12px; }
    .tech-card:hover { background: #f5faf8; border-color: #b7d7ce; }
    .tech-card.active-tech { background: #fff8f2; border-color: var(--orange, #fb822f); }
    .tech-card.overstay-card { background: #fef2f2; border-color: #ef4444; }
    .status-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; flex-shrink: 0; }
    .dot-fresh { background: #16a34a; box-shadow: 0 0 0 3px rgba(22, 163, 74, .18); }
    .dot-delayed { background: #f59e0b; box-shadow: 0 0 0 3px rgba(245, 158, 11, .18); }
    .dot-stale { background: #94a3b8; box-shadow: 0 0 0 3px rgba(148, 163, 184, .18); }
    .dot-overstay { background: #dc2626; box-shadow: 0 0 0 4px rgba(220, 38, 38, .28); animation: pulse-red 1.4s infinite; }
    .tech-pin-wrapper { background: transparent; border: none; }
    .tech-pin {
        width: 34px; height: 34px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
        color: #fff; font-weight: 700; font-size: 13px; border: 2.5px solid #fff;
        box-shadow: 0 3px 10px rgba(2, 51, 62, .28);
    }
    .pin-fresh { background: #16a34a; }
    .pin-delayed { background: #f59e0b; }
    .pin-stale { background: #64748b; opacity: .82; }
    .pin-overstay { background: #dc2626; border-color: #fee2e2; box-shadow: 0 0 0 6px rgba(220, 38, 38, .35); animation: pulse-red 1.4s infinite; }
    @keyframes pulse-red {
        0% { box-shadow: 0 0 0 0 rgba(220, 38, 38, .55); }
        70% { box-shadow: 0 0 0 12px rgba(220, 38, 38, 0); }
        100% { box-shadow: 0 0 0 0 rgba(220, 38, 38, 0); }
    }
</style>

<main class="container-fluid px-3 px-lg-4 py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1 d-flex align-items-center gap-2">
                <i class="fa-solid fa-location-dot text-rounder-orange"></i>
                <span>{{ __('Technicians live map') }}</span>
            </h1>
            <p class="text-secondary mb-0 small">{{ __('Track technician locations in real time via Pusher with location freshness status.') }}</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span id="pusher-status-badge" class="pill px-3 py-2">
                <span class="status-dot dot-stale" id="pusher-status-dot"></span>
                <span id="pusher-status-text">{{ __('Connecting to live stream...') }}</span>
            </span>
            <button type="button" id="fit-all-btn" class="btn btn-outline-primary btn-sm px-3">
                <i class="fa-solid fa-expand"></i>
                <span>{{ __('Fit all') }}</span>
            </button>
            <a href="{{ route('admin.technicians.index') }}" class="btn btn-outline-secondary btn-sm px-3">
                <i class="fa-solid fa-list"></i>
                <span>{{ __('Technicians list') }}</span>
            </a>
        </div>
    </div>

    {{-- Summary Metrics --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg">
            <div class="metric">
                <div class="small text-secondary fw-semibold mb-1">{{ __('Total technicians') }}</div>
                <div class="value" id="stat-total">0</div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="metric">
                <div class="small text-secondary fw-semibold mb-1">{{ __('Available for service') }}</div>
                <div class="value text-success" id="stat-available">0</div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="metric">
                <div class="small text-secondary fw-semibold mb-1">{{ __('Fresh location (<= 30m)') }}</div>
                <div class="value text-primary" id="stat-fresh">0</div>
            </div>
        </div>
        <div class="col-6 col-lg">
            <div class="metric">
                <div class="small text-secondary fw-semibold mb-1">{{ __('Delayed / Offline') }}</div>
                <div class="value mark" id="stat-stale">0</div>
            </div>
        </div>
        <div class="col-12 col-lg">
            <div class="metric" style="border-color:#fecaca;background:#fff5f5;">
                <div class="small text-danger fw-bold mb-1"><i class="fa-solid fa-triangle-exclamation me-1"></i>{{ __('Overstay alerts') }}</div>
                <div class="value text-danger" id="stat-overstay">0</div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        {{-- Sidebar List & Filters --}}
        <div class="col-12 col-lg-4 col-xl-3">
            <div class="panel p-3 h-100">
                <div class="mb-2">
                    <input type="text" id="search-input" class="form-control form-control-sm" placeholder="{{ __('Search by name or phone...') }}">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <select id="availability-filter" class="form-select form-select-sm">
                            <option value="all">{{ __('All statuses') }}</option>
                            <option value="available">{{ __('Available') }}</option>
                            <option value="unavailable">{{ __('Unavailable') }}</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <select id="freshness-filter" class="form-select form-select-sm">
                            <option value="all">{{ __('All times') }}</option>
                            <option value="overstay">{{ __('Overstay alerts') }}</option>
                            <option value="fresh">{{ __('Fresh (<= 30m)') }}</option>
                            <option value="delayed">{{ __('Delayed (30-60m)') }}</option>
                            <option value="stale">{{ __('Stale / Offline') }}</option>
                        </select>
                    </div>
                </div>
                <div id="technicians-list" class="d-flex flex-column gap-2 tech-list-scroll"></div>
            </div>
        </div>

        {{-- Leaflet OpenStreetMap --}}
        <div class="col-12 col-lg-8 col-xl-9">
            <div class="panel p-2">
                <div id="tracking-map" class="tracking-map-shell"></div>
            </div>
            <div class="d-flex flex-wrap gap-3 mt-2 small text-secondary px-1">
                <span class="d-inline-flex align-items-center gap-1 text-danger fw-semibold"><span class="status-dot dot-overstay"></span> {{ __('Overstay alert (> 30 minutes at customer location)') }}</span>
                <span class="d-inline-flex align-items-center gap-1"><span class="status-dot dot-fresh"></span> {{ __('Fresh (within 30 minutes)') }}</span>
                <span class="d-inline-flex align-items-center gap-1"><span class="status-dot dot-delayed"></span> {{ __('Delayed (30 - 60 minutes)') }}</span>
                <span class="d-inline-flex align-items-center gap-1"><span class="status-dot dot-stale"></span> {{ __('Stale / Offline (over 60 minutes)') }}</span>
            </div>
        </div>
    </div>
</main>
@endsection

@push('scripts')
@php
    $i18n = [
        'noLocation' => __('No recorded location'),
        'justNow' => __('Just now'),
        'minutesAgo' => __(':count min ago'),
        'hoursAgo' => __(':count hr ago'),
        'daysAgo' => __(':count d ago'),
        'available' => __('Available'),
        'unavailable' => __('Unavailable'),
        'busy' => __('Busy with order'),
        'noMatches' => __('No matching technicians found.'),
        'noCoords' => __('No coordinates'),
        'pusherConnected' => __('Connected to live stream (Pusher)'),
        'pusherError' => __('Failed to connect to live stream'),
        'pusherReconnecting' => __('Reconnecting to live stream...'),
        'pusherUnconfigured' => __('Pusher is not configured'),
        'defaultInitial' => __('T'),
        'overstayBadge' => __('Overstay: :count min'),
        'overstayOrderClosed' => __('Order already closed'),
        'overstayLeft' => __('Left location — awaiting review'),
        'resolveBtn' => __('Mark reviewed / Clear red alert'),
        'resolvingBtn' => __('Closing...'),
    ];
@endphp
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
<script src="https://js.pusher.com/8.4.0/pusher.min.js" crossorigin=""></script>
<script>
(() => {
    const initialTechnicians = @json($technicians);
    const pusherConfig = @json($pusher);
    const canResolveOverstay = @json(app(\App\Modules\Access\Services\AdminPermissionService::class)->allowsRoute(auth()->user(), 'admin.technicians.overstays.resolve', 'POST'));
    const popupDir = @json(app()->getLocale() === 'ar' ? 'rtl' : 'ltr');
    const i18n = @json($i18n);

    const techMap = new Map();
    const markers = new Map();
    let selectedTechId = null;
    let listRenderTimer = null;

    const els = {
        search: document.getElementById('search-input'),
        avail: document.getElementById('availability-filter'),
        fresh: document.getElementById('freshness-filter'),
        list: document.getElementById('technicians-list'),
        statTotal: document.getElementById('stat-total'),
        statAvailable: document.getElementById('stat-available'),
        statFresh: document.getElementById('stat-fresh'),
        statStale: document.getElementById('stat-stale'),
        statOverstay: document.getElementById('stat-overstay'),
        dot: document.getElementById('pusher-status-dot'),
        txt: document.getElementById('pusher-status-text'),
    };

    // Default center: Riyadh, Saudi Arabia
    const map = L.map('tracking-map').setView([24.7136, 46.6753], 6);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    function formatUnit(template, count) {
        return String(template).replace(':count', String(count));
    }

    function timestampOf(tech) {
        return tech && tech.location_updated_at ? new Date(tech.location_updated_at).getTime() : 0;
    }

    function hasCoords(tech) {
        return tech.latitude !== null && tech.latitude !== undefined && tech.longitude !== null && tech.longitude !== undefined;
    }

    function getFreshness(isoString) {
        if (!isoString) {
            return { key: 'stale', label: i18n.noLocation, badge: 'bg-secondary-subtle text-secondary', pinClass: 'pin-stale', dotClass: 'dot-stale' };
        }
        const diffMinutes = Math.max(0, Math.floor((Date.now() - new Date(isoString).getTime()) / 60000));
        if (diffMinutes <= 30) {
            return {
                key: 'fresh',
                label: diffMinutes <= 1 ? i18n.justNow : formatUnit(i18n.minutesAgo, diffMinutes),
                badge: 'bg-success-subtle text-success',
                pinClass: 'pin-fresh',
                dotClass: 'dot-fresh'
            };
        }
        if (diffMinutes <= 60) {
            return {
                key: 'delayed',
                label: formatUnit(i18n.minutesAgo, diffMinutes),
                badge: 'bg-warning-subtle text-warning-emphasis',
                pinClass: 'pin-delayed',
                dotClass: 'dot-delayed'
            };
        }
        const hours = Math.floor(diffMinutes / 60);
        return {
            key: 'stale',
            label: hours < 24 ? formatUnit(i18n.hoursAgo, hours) : formatUnit(i18n.daysAgo, Math.floor(hours / 24)),
            badge: 'bg-secondary-subtle text-secondary',
            pinClass: 'pin-stale',
            dotClass: 'dot-stale'
        };
    }

    function availabilityView(tech) {
        if (tech.is_available) {
            return { text: i18n.available, badge: 'bg-success-subtle text-success', textCls: 'text-success' };
        }
        if (tech.availability_status === 'busy') {
            return { text: i18n.busy, badge: 'bg-warning-subtle text-warning-emphasis', textCls: 'text-warning-emphasis' };
        }
        return { text: i18n.unavailable, badge: 'bg-danger-subtle text-danger', textCls: 'text-secondary' };
    }

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m]));
    }

    function isOverstay(tech) {
        return Boolean(tech && tech.overstay && tech.overstay.active);
    }

    function overstayMinutes(tech) {
        const ov = tech && tech.overstay;
        if (!ov || !ov.active) return 0;
        if (ov.entered_at) {
            const endMs = ov.left_at ? new Date(ov.left_at).getTime() : Date.now();
            return Math.max(1, Math.floor((endMs - new Date(ov.entered_at).getTime()) / 60000));
        }
        return ov.minutes || 30;
    }

    function pinClassFor(tech, freshness) {
        return isOverstay(tech) ? 'pin-overstay' : freshness.pinClass;
    }

    function dotClassFor(tech, freshness) {
        return isOverstay(tech) ? 'dot-overstay' : freshness.dotClass;
    }

    function buildPinIcon(tech, freshness) {
        const initial = escapeHtml((tech.name || i18n.defaultInitial).trim().charAt(0));
        return L.divIcon({
            className: 'tech-pin-wrapper',
            html: `<div class="tech-pin ${pinClassFor(tech, freshness)}">${initial}</div>`,
            iconSize: [34, 34],
            iconAnchor: [17, 17],
            popupAnchor: [0, -18]
        });
    }

    function buildPopupHtml(tech, freshness) {
        const av = availabilityView(tech);
        const providerLine = tech.provider_name ? `<div class="small text-secondary mb-1"><i class="fa-solid fa-building me-1"></i>${escapeHtml(tech.provider_name)}</div>` : '';
        let overstayBlock = '';
        if (isOverstay(tech)) {
            const ov = tech.overstay;
            const extraNotes = [];
            if (ov.order_closed_at) extraNotes.push(escapeHtml(i18n.overstayOrderClosed));
            if (ov.left_at) extraNotes.push(escapeHtml(i18n.overstayLeft));
            const extraHtml = extraNotes.length ? `<div class="mt-1" style="font-size:11px;">${extraNotes.join(' · ')}</div>` : '';
            const resolveBtnHtml = canResolveOverstay ? `
                    <button type="button" class="btn btn-danger btn-sm w-100 mt-2 js-resolve-overstay" data-stay-id="${ov.stay_id}" data-tech-id="${tech.id}">
                        <i class="fa-solid fa-check me-1"></i>${escapeHtml(i18n.resolveBtn)}
                    </button>` : '';
            overstayBlock = `
                <div class="p-2 mb-2 rounded-2" style="background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;">
                    <div class="fw-bold small"><i class="fa-solid fa-triangle-exclamation me-1"></i>${escapeHtml(formatUnit(i18n.overstayBadge, overstayMinutes(tech)))} (#${escapeHtml(ov.reference_id || '')})</div>
                    ${extraHtml}
                    ${resolveBtnHtml}
                </div>
            `;
        }
        return `
            <div dir="${popupDir}" style="min-width:210px;font-family:Tajawal,sans-serif;">
                <div class="fw-bold text-dark mb-1">${escapeHtml(tech.name)}</div>
                ${providerLine}
                <div class="small text-secondary mb-2"><i class="fa-solid fa-phone me-1"></i>${escapeHtml(tech.phone || '-')}</div>
                ${overstayBlock}
                <div class="d-flex flex-wrap gap-1 mb-2">
                    <span class="badge ${av.badge}">${escapeHtml(av.text)}</span>
                    <span class="badge ${freshness.badge}">${escapeHtml(freshness.label)}</span>
                </div>
                <div class="text-muted" style="font-size:11px;">${Number(tech.latitude)}, ${Number(tech.longitude)}</div>
            </div>
        `;
    }

    function matchesFilters(tech, freshness) {
        const q = els.search.value.trim().toLowerCase();
        const avail = els.avail.value;
        const fresh = els.fresh.value;

        if (q && !String(tech.name || '').toLowerCase().includes(q) && !String(tech.phone || '').toLowerCase().includes(q)) {
            return false;
        }
        if (avail === 'available' && !tech.is_available) return false;
        if (avail === 'unavailable' && tech.is_available) return false;
        if (fresh === 'overstay' && !isOverstay(tech)) return false;
        if (fresh !== 'all' && fresh !== 'overstay' && freshness.key !== fresh) return false;
        return true;
    }

    /** Create/update a single technician's marker; only touches the DOM when something actually changed. */
    function syncMarker(tech) {
        const f = getFreshness(tech.location_updated_at);
        let marker = markers.get(tech.id);

        if (!hasCoords(tech)) {
            if (marker) {
                map.removeLayer(marker);
                markers.delete(tech.id);
            }
            return;
        }

        const lat = Number(tech.latitude);
        const lng = Number(tech.longitude);

        if (!marker) {
            marker = L.marker([lat, lng], { icon: buildPinIcon(tech, f) }).bindPopup(buildPopupHtml(tech, f));
            marker._pinClass = pinClassFor(tech, f);
            marker._initial = (tech.name || '').trim().charAt(0);
            marker.on('click', () => {
                selectedTechId = tech.id;
                scheduleListRender();
            });
            markers.set(tech.id, marker);
        } else {
            const pos = marker.getLatLng();
            if (pos.lat !== lat || pos.lng !== lng) {
                marker.setLatLng([lat, lng]);
            }
            const initial = (tech.name || '').trim().charAt(0);
            const targetPinClass = pinClassFor(tech, f);
            if (marker._pinClass !== targetPinClass || marker._initial !== initial) {
                marker.setIcon(buildPinIcon(tech, f));
                marker._pinClass = targetPinClass;
                marker._initial = initial;
            }
            marker.setPopupContent(buildPopupHtml(tech, f));
        }

        const visible = matchesFilters(tech, f);
        if (visible && !map.hasLayer(marker)) marker.addTo(map);
        if (!visible && map.hasLayer(marker)) map.removeLayer(marker);
    }

    function updateStats() {
        let total = 0, available = 0, freshCount = 0, staleCount = 0, overstayCount = 0;
        techMap.forEach(tech => {
            total++;
            if (tech.is_available) available++;
            if (isOverstay(tech)) overstayCount++;
            if (getFreshness(tech.location_updated_at).key === 'fresh') freshCount++;
            else staleCount++;
        });
        els.statTotal.textContent = total;
        els.statAvailable.textContent = available;
        els.statFresh.textContent = freshCount;
        els.statStale.textContent = staleCount;
        if (els.statOverstay) els.statOverstay.textContent = overstayCount;
    }

    function renderList() {
        listRenderTimer = null;
        const items = [];
        techMap.forEach(tech => {
            const f = getFreshness(tech.location_updated_at);
            if (matchesFilters(tech, f)) items.push({ tech, f });
        });

        if (items.length === 0) {
            els.list.innerHTML = `<div class="text-center text-secondary small py-4">${escapeHtml(i18n.noMatches)}</div>`;
            return;
        }

        els.list.innerHTML = items.map(({ tech, f }) => {
            const overstay = isOverstay(tech);
            const activeCls = selectedTechId === tech.id ? 'active-tech' : (overstay ? 'overstay-card' : '');
            const av = availabilityView(tech);
            const rightBadge = overstay
                ? `<span class="badge bg-danger text-white">${escapeHtml(formatUnit(i18n.overstayBadge, overstayMinutes(tech)))}</span>`
                : `<span class="badge ${f.badge}">${escapeHtml(hasCoords(tech) ? f.label : i18n.noCoords)}</span>`;
            return `
                <div class="tech-card p-2 ${activeCls}" data-tech-id="${tech.id}">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="fw-bold small ${overstay ? 'text-danger' : 'text-dark'} d-inline-flex align-items-center gap-2">
                            <span class="status-dot ${dotClassFor(tech, f)}"></span>
                            ${escapeHtml(tech.name)}
                        </span>
                        <span class="small fw-semibold ${av.textCls}">${escapeHtml(av.text)}</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center" style="font-size:12px;">
                        <span class="text-secondary">${escapeHtml(tech.phone || '-')}</span>
                        ${rightBadge}
                    </div>
                </div>
            `;
        }).join('');
    }

    /** Coalesce bursts of updates into a single list re-render. */
    function scheduleListRender() {
        if (listRenderTimer !== null) return;
        listRenderTimer = setTimeout(renderList, 250);
    }

    /** Full refresh: used on filter changes, the minute ticker, and resync. */
    function renderAll() {
        techMap.forEach(syncMarker);
        updateStats();
        if (listRenderTimer !== null) {
            clearTimeout(listRenderTimer);
        }
        renderList();
    }

    /** Apply one live update; ignores out-of-order (older) payloads. */
    function applyUpdate(payload) {
        if (!payload || !payload.id) return;
        const current = techMap.get(payload.id);
        if (current && timestampOf(payload) < timestampOf(current)) return;

        techMap.set(payload.id, { ...(current || {}), ...payload });
        syncMarker(techMap.get(payload.id));
        updateStats();
        scheduleListRender();
    }

    /** Reload authoritative positions from the database (e.g. after a Pusher reconnect). */
    async function resync() {
        if (!pusherConfig.dataEndpoint) return;
        try {
            const res = await fetch(pusherConfig.dataEndpoint, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            if (!res.ok) return;
            const body = await res.json();
            const rows = Array.isArray(body.data) ? body.data : [];
            const seen = new Set();

            rows.forEach(row => {
                seen.add(row.id);
                const current = techMap.get(row.id);
                if (!current || timestampOf(row) >= timestampOf(current)) {
                    techMap.set(row.id, row);
                } else {
                    // Keep the newer live position but refresh availability from the server.
                    techMap.set(row.id, { ...current, is_available: row.is_available, availability_status: row.availability_status });
                }
            });

            Array.from(techMap.keys()).forEach(id => {
                if (!seen.has(id)) {
                    techMap.delete(id);
                    const marker = markers.get(id);
                    if (marker) {
                        map.removeLayer(marker);
                        markers.delete(id);
                    }
                }
            });

            renderAll();
        } catch (e) {
            // Network hiccup: the next reconnect or page reload will resync.
        }
    }

    function fitAllMarkers() {
        const coords = [];
        markers.forEach(marker => {
            if (map.hasLayer(marker)) coords.push(marker.getLatLng());
        });
        if (coords.length === 1) {
            map.setView(coords[0], 14);
        } else if (coords.length > 1) {
            map.fitBounds(L.latLngBounds(coords), { padding: [40, 40] });
        }
    }

    els.list.addEventListener('click', e => {
        const card = e.target.closest('[data-tech-id]');
        if (!card) return;
        const id = Number(card.dataset.techId);
        selectedTechId = id;
        const tech = techMap.get(id);
        const marker = markers.get(id);
        if (tech && marker && hasCoords(tech)) {
            if (!map.hasLayer(marker)) marker.addTo(map);
            map.flyTo([Number(tech.latitude), Number(tech.longitude)], 15, { duration: 0.6 });
            marker.openPopup();
        }
        renderList();
    });

    document.addEventListener('click', async e => {
        const btn = e.target.closest('.js-resolve-overstay');
        if (!btn || !pusherConfig.resolveEndpointTemplate) return;
        const stayId = btn.dataset.stayId;
        const techId = Number(btn.dataset.techId);
        if (!stayId) return;
        btn.disabled = true;
        btn.textContent = i18n.resolvingBtn;
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        try {
            const res = await fetch(pusherConfig.resolveEndpointTemplate.replace('__STAY_ID__', stayId), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (res.ok && techMap.has(techId)) {
                const tech = techMap.get(techId);
                tech.overstay = { active: false, stay_id: null, minutes: 0 };
                syncMarker(tech);
                updateStats();
                renderList();
            }
        } catch (err) {
            btn.disabled = false;
            btn.textContent = i18n.resolveBtn;
        }
    });

    els.search.addEventListener('input', renderAll);
    els.avail.addEventListener('change', renderAll);
    els.fresh.addEventListener('change', renderAll);
    document.getElementById('fit-all-btn').addEventListener('click', fitAllMarkers);

    initialTechnicians.forEach(t => techMap.set(t.id, t));
    renderAll();
    fitAllMarkers();

    // Refresh relative timestamps / freshness colors every minute.
    setInterval(renderAll, 60000);

    function setStatus(dotClass, text) {
        els.dot.className = `status-dot ${dotClass}`;
        els.txt.textContent = text;
    }

    // Real-time Pusher private channel subscription
    if (pusherConfig.key && pusherConfig.cluster) {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const pusher = new Pusher(pusherConfig.key, {
            cluster: pusherConfig.cluster,
            channelAuthorization: {
                endpoint: pusherConfig.authEndpoint,
                headers: { 'X-CSRF-TOKEN': csrfToken }
            }
        });

        let connectedOnce = false;
        pusher.connection.bind('state_change', ({ current }) => {
            if (current === 'connected') {
                setStatus('dot-fresh', i18n.pusherConnected);
                // Updates sent while we were offline are lost by Pusher, so reload from the DB.
                if (connectedOnce) resync();
                connectedOnce = true;
            } else if (current === 'connecting' || current === 'unavailable') {
                setStatus('dot-delayed', i18n.pusherReconnecting);
            } else if (current === 'failed' || current === 'disconnected') {
                setStatus('dot-stale', i18n.pusherError);
            }
        });
        pusher.connection.bind('error', () => setStatus('dot-delayed', i18n.pusherError));

        const channel = pusher.subscribe(pusherConfig.channel);
        channel.bind('pusher:subscription_error', () => setStatus('dot-stale', i18n.pusherError));
        channel.bind('technician.location.updated', applyUpdate);
    } else {
        setStatus('dot-stale', i18n.pusherUnconfigured);
    }
})();
</script>
@endpush
