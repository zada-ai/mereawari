/**
 * Format a datetime for the logged-in admin's timezone.
 * @param {string|Date|number|null|undefined} value
 * @param {string} [timeZone]
 * @param {Intl.DateTimeFormatOptions} [options]
 * @returns {string}
 */
export function formatAdminDateTime(value, timeZone, options = {}) {
  if (value === null || value === undefined || value === '') {
    return '—';
  }

  const date = value instanceof Date ? value : new Date(value);
  if (Number.isNaN(date.getTime())) {
    return typeof value === 'string' ? value : '—';
  }

  const tz = timeZone || 'UTC';

  try {
    return new Intl.DateTimeFormat(undefined, {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: 'numeric',
      minute: '2-digit',
      hour12: true,
      timeZone: tz,
      ...options,
    }).format(date);
  } catch {
    return date.toLocaleString();
  }
}

export function getAdminTimezone(pageProps) {
  return pageProps?.auth?.user?.timezone || 'UTC';
}
