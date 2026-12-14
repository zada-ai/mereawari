/**
 * Map marker images for vehicle types. The admin can upload a top-view map icon per vehicle type
 * (Vehicle Type > Map icon); `GET /api/v1/common/map-icons` returns them keyed by icon type (car, motor_bike, ...).
 * Without an upload the built-in /image/map/{stem}.png files are used, as before.
 */
let overrides = {};
let loading = null;

export function loadMapIcons() {
    if (!loading) {
        loading = fetch('/api/v1/common/map-icons', { headers: { Accept: 'application/json' } })
            .then((res) => (res.ok ? res.json() : null))
            .then((json) => {
                if (json && json.data && typeof json.data === 'object') {
                    overrides = json.data;
                }
            })
            .catch(() => {
                loading = null; // try again on the next call
            });
    }

    return loading;
}

/** `car-online` / `bike-onride` / `car` -> the icon type the admin uploads for (`car`, `bike`). */
function iconTypeOf(stem) {
    return String(stem || 'car').replace(/\.png$/i, '').replace(/-(online|onride)\d*$/i, '');
}

/** The uploaded icon for a vehicle icon type, if there is one. Admin "bike" = the app's `motor_bike`. */
export function uploadedMapIcon(stem) {
    const type = iconTypeOf(stem);

    return overrides[type] || (type === 'bike' ? overrides.motor_bike : null) || null;
}

/** Image URL for a marker stem: the uploaded icon, else the built-in file. */
export function mapIconUrl(stem, baseUrl = '') {
    const uploaded = uploadedMapIcon(stem);
    if (uploaded) return uploaded;
    const prefix = baseUrl ? String(baseUrl).replace(/\/$/, '') : '';

    return `${prefix}/image/map/${String(stem || 'car').replace(/\.png$/i, '')}.png`;
}
