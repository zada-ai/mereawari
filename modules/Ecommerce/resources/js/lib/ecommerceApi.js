import axios from 'axios';

const BASE = '/api/v1/ecommerce';
const STORAGE_KEY = 'ecommerce_delivery_location';

// The delivery location lives in the browser (and in the server session once saved). It is sent on every call as
// X-Ecommerce-Lat / X-Ecommerce-Lng, which is how the customer app talks to the same API.
let currentLocation = readStoredLocation();

function readStoredLocation() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);

    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export function getLocation() {
  return currentLocation;
}

export function hasLocation(location = currentLocation) {
  const lat = location?.lat;
  const lng = location?.lng;

  return lat !== null && lat !== undefined && lat !== '' && lng !== null && lng !== undefined && lng !== '';
}

export function rememberLocation(location) {
  currentLocation = location;
  try {
    if (location) {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(location));
    } else {
      localStorage.removeItem(STORAGE_KEY);
    }
  } catch {
    // Private mode: the server session still holds it.
  }
}

function locationHeaders() {
  return hasLocation() ? { 'X-Ecommerce-Lat': String(currentLocation.lat), 'X-Ecommerce-Lng': String(currentLocation.lng) } : {};
}

const client = axios.create({
  baseURL: BASE,
  withCredentials: true,
  headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
});

client.interceptors.request.use((config) => {
  config.headers = { ...locationHeaders(), ...config.headers };

  return config;
});

/**
 * A failed call, reduced to what a customer may be told (never a stack trace or a raw server message for a 5xx), the
 * same stance as the app's EcommerceApiException.
 */
export class EcommerceApiError extends Error {
  constructor(message, { status = 0, errors = {}, code = null, quote = null, issues = [] } = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
    // Checkout refusals carry a machine code (quote_changed, cart_has_issues, ...) and sometimes the fresh quote.
    this.code = code;
    this.quote = quote;
    this.issues = issues;
  }

  get unauthenticated() {
    return this.status === 401;
  }
}

function toError(e) {
  const status = e?.response?.status ?? 0;
  const body = e?.response?.data;
  const errors = body?.errors && typeof body.errors === 'object' ? body.errors : {};
  const first = Object.values(errors).flat()[0];

  let message = 'Something went wrong. Please try again.';
  if (status === 0) {
    message = 'No internet connection. Check your network and try again.';
  } else if (status === 429) {
    message = 'Too many requests. Please wait a moment.';
  } else if (status < 500 && (first || body?.message)) {
    message = first || body.message;
  }

  return new EcommerceApiError(message, { status, errors, code: body?.error_code ?? null, quote: body?.quote ?? null, issues: body?.issues ?? [] });
}

async function call(method, path, { params, data } = {}) {
  try {
    const response = await client.request({ method, url: path, params, data });

    return { data: response.data?.data ?? null, meta: response.data?.meta ?? {} };
  } catch (e) {
    throw toError(e);
  }
}

export const ecommerceApi = {
  get: (path, params) => call('get', path, { params }),
  post: (path, data) => call('post', path, { data }),
  patch: (path, data) => call('patch', path, { data }),
  put: (path, data) => call('put', path, { data }),
  delete: (path, params) => call('delete', path, { params }),

  /** Save the delivery location on the server session and remember it in the browser. */
  async saveLocation(payload) {
    const { data } = await call('post', '/location', { data: payload });
    const saved = { lat: data.lat, lng: data.lng, address: data.address ?? payload.address ?? null, zone_id: data.zone_id, serviceable: data.serviceable };
    rememberLocation(saved);

    return saved;
  },
};
