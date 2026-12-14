import axios from 'axios';

let csrfUrl = '/food-delivery/auth/csrf-token';

/**
 * Point CSRF refreshes at a module's own csrf-token endpoint (e.g. called once from
 * each storefront's *CustomerLayout.vue on mount). The endpoint itself just echoes the
 * session's global csrf_token(), so any module's works — this only exists so a
 * module's auth calls never depend on another module's routes being installed.
 */
export function setCsrfEndpoint(url) {
  csrfUrl = url;
}

const client = axios.create({
  withCredentials: true,
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'application/json',
  },
});

// Manage CSRF explicitly — avoids stale meta/cookie mismatches.
client.defaults.xsrfCookieName = '';
client.defaults.xsrfHeaderName = '';

let cachedToken = null;
let inflight = null;

export function setCsrfToken(token) {
  cachedToken = token || null;

  const meta = document.head.querySelector('meta[name="csrf-token"]');
  if (meta && token) {
    meta.setAttribute('content', token);
  }
}

export function seedCsrfToken(token) {
  if (token) {
    setCsrfToken(token);
  }
}

export async function refreshCsrfToken(force = false) {
  if (force) {
    cachedToken = null;
  }

  if (!force && cachedToken) {
    return cachedToken;
  }

  if (inflight) {
    return inflight;
  }

  inflight = axios
    .get(csrfUrl, { withCredentials: true, headers: { Accept: 'application/json' } })
    .then((response) => {
      const token = response.data?.csrf_token;
      if (!token) {
        throw new Error('CSRF token missing from response.');
      }
      setCsrfToken(token);
      return token;
    })
    .finally(() => {
      inflight = null;
    });

  return inflight;
}

function isApiUrl(url) {
  return String(url).includes('/api/');
}

/**
 * POST to Laravel web routes with a fresh CSRF token (retries once on 419).
 * Uses X-CSRF-TOKEN header only — never sends _token in the body, because a
 * stale body token overrides the valid XSRF-TOKEN cookie and causes 419 errors.
 */
export async function webPost(url, data = {}, config = {}) {
  const post = async (token) => client.post(url, data, {
    ...config,
    headers: {
      ...config.headers,
      'X-CSRF-TOKEN': token,
    },
  });

  try {
    const token = await refreshCsrfToken(true);
    return await post(token);
  } catch (error) {
    if (error.response?.status === 419) {
      const freshToken = await refreshCsrfToken(true);
      return await post(freshToken);
    }

    throw error;
  }
}

/**
 * Plain axios for CSRF-exempt API routes (/api/v1/*).
 */
export function apiPost(url, data = {}, config = {}) {
  return axios.post(url, data, {
    withCredentials: true,
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
    ...config,
  });
}

export { isApiUrl };
