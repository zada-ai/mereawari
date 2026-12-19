<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Store Registration — {{ get_settings('app_name') ?: config('app.name', 'MereSwari') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @php
        $googleMapKey = '';
        if (function_exists('get_map_settings')) {
            $googleMapKey = trim((string) (get_map_settings('google_map_key') ?: get_map_settings('google_map_key_for_distance_matrix')));
        }
    @endphp
    @if($googleMapKey !== '')
    <script src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($googleMapKey) }}&libraries=places" async defer></script>
    @endif
    <style>
        body { background: #f4f6f9; }
        .reg-card { max-width: 780px; margin: 32px auto; border: 0; border-radius: 14px; box-shadow: 0 8px 30px rgba(15,23,42,0.08); }
        .reg-header { background: linear-gradient(135deg, #1b2845 0%, #274060 100%); color: #fff; border-radius: 14px 14px 0 0; padding: 24px 28px; }
    </style>
</head>
<body>
<div class="container px-3">
    <div class="card reg-card">
        <div class="reg-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h4 class="mb-1 fw-bold">Register Your Store</h4>
                <div class="small opacity-75">Create your official Store Owner account &amp; Store branch directly on {{ get_settings('app_name') ?: config('app.name', 'MereSwari') }}</div>
            </div>
            <div class="d-flex gap-2">
                <a href="/store/login" class="btn btn-sm btn-light fw-semibold">Store Login</a>
                <a href="/" class="btn btn-sm btn-outline-light">&larr; Home</a>
            </div>
        </div>

        <div class="card-body p-4">
            <div id="loadingBox" class="text-center py-5 text-muted">Loading registration form...</div>

            <div id="disabledBox" class="alert alert-warning d-none mb-0">
                <h6 class="fw-bold mb-1">Store Self-Registration Disabled</h6>
                <p class="mb-0 small">Store self-registration is currently disabled by the administrator. Please check back later or contact support.</p>
            </div>

            <form id="storeRegForm" class="d-none">
                <h6 class="fw-bold text-primary mb-3">1. Select Business Module</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Module / Vertical <span class="text-danger">*</span></label>
                        <select id="vertical" class="form-select" required></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Company / Brand Name (Optional)</label>
                        <input type="text" id="company_name" class="form-control" placeholder="e.g. Al-Madina Foods Pvt Ltd">
                    </div>
                </div>

                <h6 class="fw-bold text-primary mb-3">2. Store Owner Account</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Owner Full Name <span class="text-danger">*</span></label>
                        <input type="text" id="name" class="form-control" required placeholder="Full name">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                        <input type="email" id="email" class="form-control" required placeholder="owner@example.com">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Country <span class="text-danger">*</span></label>
                        <select id="country" class="form-select" required></select>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label fw-semibold">Mobile Number <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text" id="dialBadge">+92</span>
                            <input type="text" id="mobile" class="form-control" required placeholder="3001234567">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Password <span class="text-danger">*</span></label>
                        <input type="password" id="password" class="form-control" required minlength="6" placeholder="Min 6 characters">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                        <input type="password" id="confirm_password" class="form-control" required minlength="6" placeholder="Re-enter password">
                    </div>
                </div>

                <h6 class="fw-bold text-primary mb-3">3. Store / Branch Details</h6>
                <div class="row g-3 mb-4">
                    <div class="col-md-12">
                        <label class="form-label fw-semibold">Store Name <span class="text-danger">*</span></label>
                        <input type="text" id="store_name" class="form-control" required placeholder="e.g. Karachi Super Mart">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Service Location (Country/Region) <span class="text-danger">*</span></label>
                        <select id="service_location_id" class="form-select" required></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Zone / City</label>
                        <select id="zone_id" class="form-select"></select>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label fw-semibold">Full Store Address (Google Verified) <span class="text-danger">*</span></label>
                        <input type="text" id="address" class="form-control" required placeholder="Start typing your store address and select from Google suggestions..." autocomplete="off">
                        <div class="form-text" id="addressHint">Select your exact address from Google suggestions to auto-fill verified coordinates.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Latitude</label>
                        <input type="number" step="any" id="latitude" class="form-control" placeholder="e.g. 31.5204">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Longitude</label>
                        <input type="number" step="any" id="longitude" class="form-control" placeholder="e.g. 74.3587">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button type="button" id="btnGps" class="btn btn-outline-primary w-100">Use Current GPS</button>
                    </div>
                </div>

                <button type="submit" id="btnSubmit" class="btn btn-primary btn-lg w-100 fw-semibold">
                    Register Store
                </button>
            </form>
        </div>
    </div>
</div>

<script>
(async function () {
    const loadingBox = document.getElementById('loadingBox');
    const disabledBox = document.getElementById('disabledBox');
    const form = document.getElementById('storeRegForm');
    const verticalSel = document.getElementById('vertical');
    const countrySel = document.getElementById('country');
    const dialBadge = document.getElementById('dialBadge');
    const locSel = document.getElementById('service_location_id');
    const zoneSel = document.getElementById('zone_id');
    const btnSubmit = document.getElementById('btnSubmit');

    const params = new URLSearchParams(window.location.search);
    const requestedVertical = (params.get('vertical') || '').toLowerCase();

    let optionsData = null;

    try {
        const res = await fetch('/api/v1/store-portal/register-options');
        optionsData = await res.json();
    } catch (e) {
        loadingBox.textContent = 'Failed to load registration form. Please refresh.';
        return;
    }

    loadingBox.classList.add('d-none');

    const enabledVerticals = (optionsData.verticals || []).filter(v => v.enabled !== false);
    if (!enabledVerticals.length) {
        disabledBox.classList.remove('d-none');
        return;
    }

    enabledVerticals.forEach(v => {
        const opt = document.createElement('option');
        opt.value = v.key;
        opt.textContent = v.label;
        if (v.key === requestedVertical) opt.selected = true;
        verticalSel.appendChild(opt);
    });

    (optionsData.countries || []).forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.id;
        opt.dataset.dial = c.dial_code || '';
        opt.textContent = `${c.name} (${c.dial_code || ''})`;
        if (c.code === 'PK') opt.selected = true;
        countrySel.appendChild(opt);
    });

    const syncDial = () => {
        const sel = countrySel.options[countrySel.selectedIndex];
        dialBadge.textContent = sel?.dataset?.dial || '+';
    };
    countrySel.addEventListener('change', syncDial);
    syncDial();

    const locations = optionsData.service_locations || [];
    locations.forEach(l => {
        const opt = document.createElement('option');
        opt.value = l.id;
        opt.textContent = l.name;
        locSel.appendChild(opt);
    });

    const populateZones = () => {
        zoneSel.innerHTML = '<option value="">Auto-detect / Select Zone</option>';
        const loc = locations.find(l => l.id === locSel.value);
        (loc?.zones || []).forEach(z => {
            const opt = document.createElement('option');
            opt.value = z.id;
            opt.textContent = z.name;
            zoneSel.appendChild(opt);
        });
    };
    locSel.addEventListener('change', populateZones);
    populateZones();

    form.classList.remove('d-none');

    // Initialize Google Places Autocomplete for verified store address + coordinates
    const initGooglePlaces = () => {
        const addrInput = document.getElementById('address');
        if (!addrInput || !window.google || !window.google.maps || !window.google.maps.places) {
            return false;
        }
        const autocomplete = new window.google.maps.places.Autocomplete(addrInput, {
            fields: ['formatted_address', 'geometry', 'name'],
        });
        autocomplete.addListener('place_changed', () => {
            const place = autocomplete.getPlace();
            if (place && place.geometry && place.geometry.location) {
                addrInput.value = place.formatted_address || place.name || addrInput.value;
                document.getElementById('latitude').value = place.geometry.location.lat().toFixed(6);
                document.getElementById('longitude').value = place.geometry.location.lng().toFixed(6);
                const hint = document.getElementById('addressHint');
                if (hint) {
                    hint.textContent = 'Google address verified and coordinates filled.';
                    hint.className = 'form-text text-success fw-semibold';
                }
            }
        });
        return true;
    };
    if (!initGooglePlaces()) {
        let tries = 0;
        const timer = setInterval(() => {
            tries++;
            if (initGooglePlaces() || tries >= 25) clearInterval(timer);
        }, 300);
    }

    document.getElementById('btnGps').addEventListener('click', () => {
        if (!navigator.geolocation) {
            Swal.fire('Not Supported', 'GPS is not available in this browser.', 'warning');
            return;
        }
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                document.getElementById('latitude').value = pos.coords.latitude.toFixed(6);
                document.getElementById('longitude').value = pos.coords.longitude.toFixed(6);
            },
            () => Swal.fire('GPS Denied', 'Could not read current location. You can enter coordinates manually or leave blank.', 'info')
        );
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const password = document.getElementById('password').value;
        const confirm = document.getElementById('confirm_password').value;
        if (password !== confirm) {
            Swal.fire('Password Mismatch', 'Password and Confirm Password do not match.', 'warning');
            return;
        }

        btnSubmit.disabled = true;
        btnSubmit.textContent = 'Submitting...';

        const payload = {
            vertical: verticalSel.value,
            name: document.getElementById('name').value.trim(),
            email: document.getElementById('email').value.trim(),
            mobile: document.getElementById('mobile').value.trim(),
            password,
            country: Number(countrySel.value),
            company_name: document.getElementById('company_name').value.trim() || null,
            store_name: document.getElementById('store_name').value.trim(),
            service_location_id: locSel.value || null,
            zone_id: zoneSel.value || null,
            address: document.getElementById('address').value.trim(),
            latitude: document.getElementById('latitude').value ? Number(document.getElementById('latitude').value) : null,
            longitude: document.getElementById('longitude').value ? Number(document.getElementById('longitude').value) : null,
        };

        try {
            const res = await fetch('/api/v1/store-portal/register', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();

            if (!res.ok || !data.success) {
                const errList = data.errors ? Object.values(data.errors).flat().join('\n') : (data.message || 'Registration failed.');
                Swal.fire('Registration Error', errList, 'error');
                return;
            }

            const result = await Swal.fire({
                icon: 'success',
                title: 'Store Registered Successfully!',
                text: data.message || 'Your store account has been created. Log in to your Store Portal to get started.',
                confirmButtonText: 'Go to Store Login →',
                showCancelButton: true,
                cancelButtonText: 'Stay Here',
            });
            if (result.isConfirmed) {
                window.location.href = '/store/login';
                return;
            }
            form.reset();
            syncDial();
            populateZones();
        } catch (err) {
            Swal.fire('Network Error', 'Unable to connect to server. Please try again.', 'error');
        } finally {
            btnSubmit.disabled = false;
            btnSubmit.textContent = 'Register Store';
        }
    });
})();
</script>
</body>
</html>
