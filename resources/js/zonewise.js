/**
 * ZONEWISE: zone field on create/edit forms and zone switcher on settings pages.
 * Works without touching the page components: it watches Inertia navigation,
 * injects a small control into the page and adds a header to axios requests.
 *
 *   X-Zone-Assign: <zone id> | all   (promo, banner, push, rental, subscription, agent forms)
 *   X-Zone-Edit:   <zone id>         (wallet, tip, referral, payment, sms settings)
 */
import axios from 'axios';
import { router } from '@inertiajs/vue3';

const ASSIGN_PAGES = [
    /^\/promo-code\/(create|edit\/[^/]+)\/?$/,
    /^\/banner-image\/(create|edit\/[^/]+)\/?$/,
    /^\/push-notifications\/(create|edit\/[^/]+)\/?$/,
    /^\/rental-package-types\/(create|edit\/[^/]+)\/?$/,
    /^\/subscription\/(create|edit\/[^/]+)\/?$/,
    /^\/agents\/(create|edit\/[^/]+)\/?$/,
    /^\/airport\/(create|edit\/[^/]+)\/?$/, // ZW5
];
const EDIT_PAGES = [
    'wallet-settings', 'tip-settings', 'referral-settings', 'driver-referral-settings',
    'franchiser-referral-settings', 'payment-gateway', 'sms-gateway',
];
const DASH_PAGE = /^\/referral-dashboard\/?$/;
// ZW5: zone filter on list pages. api = list request that gets ?zone_id, url = page reloads with ?zone_id
const LIST_FILTERS = [
    { re: /^\/driver-banner-promotion\/?$/, key: 'zw_dbp_zone', api: /driver-banner-promotion\/list/ },
    { re: /^\/franchiser-referral-tracking\/?$/, key: 'zw_frt_zone', url: true },
];
const DASH_KEY = 'zw_dash_zone';

const state = { mode: null, page: null, value: '', keepUntil: 0, keepZone: '' };
let zonesPromise = null;
let observer = null;

function zones() {
    if (!zonesPromise) {
        zonesPromise = axios.get('/zone-wise/zones')
            .then((r) => (r.data && r.data.zones) || [])
            .catch(() => { zonesPromise = null; return []; });
    }
    return zonesPromise;
}

function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function options(list, selected, firstLabel) {
    let html = `<option value="">${esc(firstLabel)}</option>`;
    let group = null;
    list.forEach((z) => {
        const g = z.service_location_name || '';
        if (g !== group) {
            if (group !== null) html += '</optgroup>';
            html += `<optgroup label="${esc(g || '-')}">`;
            group = g;
        }
        html += `<option value="${esc(z.id)}"${z.id === selected ? ' selected' : ''}>${esc(z.name)}</option>`;
    });
    if (group !== null) html += '</optgroup>';
    return html;
}

const RECORD_PROPS = ['promo', 'bannerimage', 'notification', 'packageType', 'plan', 'agent', 'airport'];

function findZoneId(props) {
    if (!props || typeof props !== 'object') return null;
    if (/\/create\/?$/.test(window.location.pathname)) return null;
    for (const k of RECORD_PROPS) {
        const v = props[k];
        if (v && typeof v === 'object' && Object.prototype.hasOwnProperty.call(v, 'zone_id')) return v.zone_id || '';
    }
    for (const k of Object.keys(props)) {
        if (['auth', 'user', 'errors', 'jetstream', 'flash'].includes(k)) continue;
        const v = props[k];
        if (v && typeof v === 'object' && !Array.isArray(v) && Object.prototype.hasOwnProperty.call(v, 'zone_id')) {
            return v.zone_id || '';
        }
    }
    return null;
}

function stopObserver() {
    if (observer) { observer.disconnect(); observer = null; }
}

function keepInjected(id, inject) {
    stopObserver();
    const root = document.querySelector('.page-content') || document.body;
    observer = new MutationObserver(() => {
        if (!document.getElementById(id)) inject();
    });
    observer.observe(root, { childList: true, subtree: true });
}

/* ---------- create / edit forms ---------- */
/* ZW4: the zone field sits next to the form's location field and only lists the
   zones of the chosen location. Forms without a location field list every zone. */
function findLocationField(form) {
    const native = form.querySelector('#service_location, select[id*="service_location"]');
    if (native && native.tagName === 'SELECT') return { kind: 'native', el: native };
    const multi = form.querySelector('#select_service_locations, [id*="service_location"]');
    if (multi) return { kind: 'multi', el: multi.closest('.multiselect') || multi };
    return null;
}

function currentLocation(loc, list) {
    if (!loc) return null;
    if (loc.kind === 'native') return loc.el.value || '';
    const label = loc.el.querySelector('.multiselect-single-label, .multiselect-single-label-text');
    const text = label ? label.textContent.trim() : '';
    if (!text) return '';
    const hit = list.find((z) => (z.service_location_name || '').trim() === text);
    return hit ? hit.service_location_id : '';
}

function locationOptions(list, location, selected) {
    if (location === '') {
        return '<option value="">Select a location first</option>';
    }
    const zones = list.filter((z) => z.service_location_id === location);
    let html = `<option value="">All zones of this location</option>`;
    zones.forEach((z) => {
        html += `<option value="${esc(z.id)}"${z.id === selected ? ' selected' : ''}>${esc(z.name)}</option>`;
    });
    if (!zones.length) html += '<option value="" disabled>No zones in this location</option>';
    return html;
}

let locTimer = null;

function mountAssign(page) {
    const current = findZoneId(page.props);
    state.mode = 'assign';
    state.value = current || '';
    if (locTimer) { clearInterval(locTimer); locTimer = null; }

    zones().then((list) => {
        if (state.mode !== 'assign') return;
        let lastLoc = null;

        const render = (el, loc) => {
            const select = el.querySelector('select');
            const help = el.querySelector('small');
            if (!loc) {
                select.innerHTML = options(list, state.value, 'All Zones');
                select.disabled = false;
                return;
            }
            const location = currentLocation(loc, list);
            if (location !== lastLoc) {
                // a zone of another location can not stay selected
                const keep = list.find((z) => z.id === state.value && z.service_location_id === location);
                if (!keep) state.value = '';
                lastLoc = location;
            }
            select.innerHTML = locationOptions(list, location, state.value);
            select.disabled = location === '';
            if (help) help.textContent = location === ''
                ? 'Pick the location first, then its zone.'
                : '"All zones of this location" = applies in every zone of the location. Pick a zone to use it only there.';
        };

        const inject = () => {
            if (document.getElementById('zw-assign')) return true;
            const form = document.querySelector('.page-content form');
            if (!form) return false;
            const loc = findLocationField(form);
            const el = document.createElement('div');
            el.id = 'zw-assign';
            el.className = 'col-md-6';
            el.innerHTML = `<div class="mb-3">
                <label class="form-label" for="zw-assign-select">Zone</label>
                <select id="zw-assign-select" class="form-select"></select>
                <small class="text-muted">"All Zones" = applies in every zone. Pick a zone to use it only there.</small>
                <div id="zw-assign-error" class="text-danger"></div>
            </div>`;
            // ZW5: next to the location field, as a grid column if the field is one, else as a plain block
            const col = loc ? loc.el.closest('[class*="col-"]') : null;
            const block = loc ? (loc.el.closest('.mb-3') || loc.el.parentNode) : null;
            if (col && form.contains(col) && col.parentNode) {
                col.parentNode.insertBefore(el, col.nextSibling);
            } else if (block && form.contains(block) && block.parentNode) {
                el.className = '';
                block.parentNode.insertBefore(el, block.nextSibling);
            } else {
                const row = form.querySelector('.row') || form;
                row.prepend(el);
            }
            el.querySelector('select').addEventListener('change', (e) => {
                state.value = e.target.value;
                const err = document.getElementById('zw-assign-error');
                if (err) err.textContent = '';
            });
            lastLoc = null;
            render(el, loc);
            if (loc) {
                if (locTimer) clearInterval(locTimer);
                locTimer = setInterval(() => {
                    const box = document.getElementById('zw-assign');
                    if (state.mode !== 'assign' || !box) { clearInterval(locTimer); locTimer = null; return; }
                    const f = document.querySelector('.page-content form');
                    const l = f ? findLocationField(f) : null;
                    if (l && currentLocation(l, list) !== lastLoc) render(box, l);
                }, 400);
            }
            return true;
        };
        let tries = 0;
        const wait = () => { if (!inject() && tries++ < 40) setTimeout(wait, 150); };
        wait();
        keepInjected('zw-assign', inject);
    });
}

/* ---------- settings pages ---------- */
function mountEdit(pageName, zoneId) {
    state.mode = 'edit';
    state.page = pageName;
    state.value = zoneId || '';

    zones().then((list) => {
        if (state.mode !== 'edit') return;
        const inject = () => {
            if (document.getElementById('zw-edit')) return true;
            const content = document.querySelector('.page-content .container-fluid') || document.querySelector('.page-content');
            if (!content) return false;
            const header = content.querySelector('.page-title-box');
            const el = document.createElement('div');
            el.id = 'zw-edit';
            el.className = 'card mb-3';
            const zone = list.find((z) => z.id === state.value);
            el.innerHTML = `<div class="card-body py-3">
                <div class="row g-2 align-items-center">
                  <div class="col-md-4">
                    <label class="form-label mb-1" for="zw-edit-select">Settings for zone</label>
                    <select id="zw-edit-select" class="form-select">${options(list, state.value, 'Default (all zones)')}</select>
                  </div>
                  <div class="col-md-8">
                    <div id="zw-edit-info" class="${state.value ? 'text-primary' : 'text-muted'}">
                      ${state.value
                        ? `Editing <b>${esc(zone ? zone.name : 'zone')}</b>. Saving here changes only this zone.`
                        : 'Editing the default settings. A zone without its own settings uses these.'}
                    </div>
                    <button type="button" id="zw-edit-reset" class="btn btn-sm btn-outline-danger mt-1" style="display:none">
                      Remove this zone's own settings (use default)
                    </button>
                  </div>
                </div>
              </div>`;
            const anchor = header ? header.closest('.row') || header : null;
            if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(el, anchor.nextSibling);
            else content.prepend(el);

            el.querySelector('select').addEventListener('change', (e) => {
                const v = e.target.value;
                window.location.href = '/' + pageName + (v ? '?zone_id=' + encodeURIComponent(v) : '');
            });
            if (state.value) {
                axios.get('/zone-wise/status/' + pageName, { params: { zone_id: state.value } }).then((r) => {
                    const info = document.getElementById('zw-edit-info');
                    const btn = document.getElementById('zw-edit-reset');
                    if (r.data && r.data.own) {
                        if (btn) btn.style.display = '';
                    } else if (info) {
                        info.innerHTML += ' <span class="text-muted">(no own settings yet, showing default values)</span>';
                    }
                }).catch(() => {});
                el.querySelector('#zw-edit-reset').addEventListener('click', () => {
                    if (!window.confirm('Remove this zone\'s own settings? The zone will use the default settings.')) return;
                    axios.post('/zone-wise/reset/' + pageName, { zone_id: state.value })
                        .then(() => window.location.reload())
                        .catch(() => window.alert('Could not reset. Please try again.'));
                });
            }
            return true;
        };
        let tries = 0;
        const wait = () => { if (!inject() && tries++ < 40) setTimeout(wait, 150); };
        wait();
        keepInjected('zw-edit', inject);
    });
}

/* ---------- referral dashboard filter ---------- */
function mountDash() {
    let saved = '';
    try { saved = sessionStorage.getItem(DASH_KEY) || ''; } catch (e) { saved = ''; }
    state.mode = 'dash';
    state.value = saved;

    zones().then((list) => {
        if (state.mode !== 'dash') return;
        const inject = () => {
            if (document.getElementById('zw-dash')) return true;
            const content = document.querySelector('.page-content .container-fluid') || document.querySelector('.page-content');
            if (!content) return false;
            const header = content.querySelector('.page-title-box');
            const el = document.createElement('div');
            el.id = 'zw-dash';
            el.className = 'row mb-3';
            el.innerHTML = `<div class="col-md-4"><label class="form-label mb-1" for="zw-dash-select">Zone</label>
                <select id="zw-dash-select" class="form-select">${options(list, state.value, 'All zones')}</select></div>`;
            const anchor = header ? header.closest('.row') || header : null;
            if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(el, anchor.nextSibling);
            else content.prepend(el);
            el.querySelector('select').addEventListener('change', (e) => {
                try { sessionStorage.setItem(DASH_KEY, e.target.value); } catch (err) { /* ignore */ }
                window.location.reload();
            });
            return true;
        };
        let tries = 0;
        const wait = () => { if (!inject() && tries++ < 40) setTimeout(wait, 150); };
        wait();
        keepInjected('zw-dash', inject);
    });
}

/* ---------- ZW5: zone filter on list pages ---------- */
function mountListFilter(cfg) {
    let saved = '';
    if (cfg.url) {
        saved = new URL(window.location.href).searchParams.get('zone_id') || '';
    } else {
        try { saved = sessionStorage.getItem(cfg.key) || ''; } catch (e) { saved = ''; }
    }
    state.mode = 'list';
    state.page = cfg;
    state.value = saved;

    zones().then((list) => {
        if (state.mode !== 'list') return;
        const inject = () => {
            if (document.getElementById('zw-list')) return true;
            const content = document.querySelector('.page-content .container-fluid') || document.querySelector('.page-content');
            if (!content) return false;
            const header = content.querySelector('.page-title-box');
            const el = document.createElement('div');
            el.id = 'zw-list';
            el.className = 'row mb-3';
            el.innerHTML = `<div class="col-md-4"><label class="form-label mb-1" for="zw-list-select">Zone</label>
                <select id="zw-list-select" class="form-select">${options(list, state.value, 'All zones')}</select></div>`;
            const anchor = header ? header.closest('.row') || header : null;
            if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(el, anchor.nextSibling);
            else content.prepend(el);
            el.querySelector('select').addEventListener('change', (e) => {
                const v = e.target.value;
                if (cfg.url) {
                    window.location.href = window.location.pathname + (v ? '?zone_id=' + encodeURIComponent(v) : '');
                    return;
                }
                try { sessionStorage.setItem(cfg.key, v); } catch (err) { /* ignore */ }
                window.location.reload();
            });
            return true;
        };
        let tries = 0;
        const wait = () => { if (!inject() && tries++ < 40) setTimeout(wait, 150); };
        wait();
        keepInjected('zw-list', inject);
    });
}

/* ---------- page detection ---------- */
function onPage(page) {
    stopObserver();
    if (locTimer) { clearInterval(locTimer); locTimer = null; }
    state.mode = null;
    state.page = null;
    state.value = '';

    const url = new URL(window.location.href);
    const path = url.pathname.replace(/\/+$/, '') || '/';
    const first = path.split('/')[1] || '';

    if (ASSIGN_PAGES.some((re) => re.test(path))) {
        mountAssign(page);
        return;
    }
    if (EDIT_PAGES.includes(first) && path === '/' + first) {
        let zone = url.searchParams.get('zone_id') || '';
        // the page reloads itself after "save" without ?zone_id: stay on the zone
        if (!zone && state.keepZone && Date.now() < state.keepUntil && state.keepPage === first) {
            zone = state.keepZone;
            url.searchParams.set('zone_id', zone);
            window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
        }
        state.keepZone = '';
        mountEdit(first, zone);
        return;
    }
    if (DASH_PAGE.test(path)) {
        mountDash();
        return;
    }
    const lf = LIST_FILTERS.find((f) => f.re.test(path));
    if (lf) mountListFilter(lf);
}

axios.interceptors.request.use((config) => {
    try {
        config.headers = config.headers || {};
        if (state.mode === 'assign') {
            config.headers['X-Zone-Assign'] = state.value || 'all';
        } else if (state.mode === 'edit' && state.value) {
            config.headers['X-Zone-Edit'] = state.value;
        } else if (state.mode === 'dash' && state.value && /referral-dashboard\/fetch/.test(config.url || '')) {
            config.params = Object.assign({}, config.params || {}, { zone_id: state.value });
        } else if (state.mode === 'list' && state.value && state.page && state.page.api && state.page.api.test(config.url || '')) {
            config.params = Object.assign({}, config.params || {}, { zone_id: state.value }); // ZW5
        }
    } catch (e) { /* never block a request */ }
    return config;
});

axios.interceptors.response.use((response) => {
    try {
        const method = (response.config && response.config.method || '').toLowerCase();
        if (state.mode === 'edit' && state.value && method !== 'get') {
            state.keepZone = state.value;
            state.keepPage = state.page;
            state.keepUntil = Date.now() + 15000;
        }
    } catch (e) { /* ignore */ }
    return response;
}, (error) => {
    try {
        const errs = error && error.response && error.response.data && error.response.data.errors;
        if (state.mode === 'assign' && errs && errs.zone_id) {
            const el = document.getElementById('zw-assign-error');
            if (el) el.textContent = [].concat(errs.zone_id).join(' ');
        }
    } catch (e) { /* ignore */ }
    return Promise.reject(error);
});

function start() {
    let initial = null;
    try {
        const app = document.getElementById('app');
        initial = app && app.dataset.page ? JSON.parse(app.dataset.page) : null;
    } catch (e) { initial = null; }
    onPage(initial || { props: {} });
    router.on('navigate', (event) => onPage(event.detail.page));
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
