// Money and counts, formatted the way the customer app does ("₹499", no trailing .00 for whole amounts).
export function money(value, currency = '₹') {
  const n = Number(value);
  if (!Number.isFinite(n)) return '';
  const text = Number.isInteger(n) ? n.toLocaleString() : n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  return `${currency}${text}`;
}

/** Products with this many or fewer left show "Only N left" (the app's EcommerceProductSummary.lowStockThreshold). */
export const LOW_STOCK_THRESHOLD = 10;

/** Milliseconds until the next local midnight: "Deals of the Day" end then (a platform-wide window, as in the app). */
export function msUntilMidnight(now = new Date()) {
  const next = new Date(now);
  next.setHours(24, 0, 0, 0);

  return next - now;
}

export function clock(ms) {
  const total = Math.max(0, Math.floor(ms / 1000));
  const pad = (n) => String(n).padStart(2, '0');

  return `${pad(Math.floor(total / 3600))}h ${pad(Math.floor((total % 3600) / 60))}m ${pad(total % 60)}s`;
}

export function shortDate(iso, withTime = false) {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '';
  const date = d.toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });

  return withTime ? `${date}, ${d.toLocaleTimeString(undefined, { hour: '2-digit', minute: '2-digit' })}` : date;
}

/** "Mon, 3 Nov": how an arrival date reads. */
export function arrivalDate(iso) {
  if (!iso) return '';

  return new Date(iso).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
}

/** mm:ss (or h:mm:ss) left until a deadline; "00:00" once it has passed. */
export function countdownText(ms) {
  const total = Math.max(0, Math.floor(ms / 1000));
  const h = Math.floor(total / 3600);
  const mm = String(Math.floor((total % 3600) / 60)).padStart(2, '0');
  const ss = String(total % 60).padStart(2, '0');

  return h > 0 ? `${h}:${mm}:${ss}` : `${mm}:${ss}`;
}
