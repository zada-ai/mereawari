// Shared labels/badges for courier job, stop and parcel states.
export const ORDER_STATUSES = [
  { value: 'pending_payment', label: 'Awaiting payment', badge: 'bg-warning' },
  { value: 'placed', label: 'Placed', badge: 'bg-secondary' },
  { value: 'pooled', label: 'In pool', badge: 'bg-info' },
  { value: 'assigned', label: 'Assigned', badge: 'bg-primary' },
  { value: 'in_progress', label: 'In progress', badge: 'bg-warning' },
  { value: 'completed', label: 'Completed', badge: 'bg-success' },
  { value: 'cancelled', label: 'Cancelled', badge: 'bg-dark' },
  { value: 'failed', label: 'Failed', badge: 'bg-danger' },
  { value: 'expired', label: 'Expired', badge: 'bg-secondary' },
];

const byValue = Object.fromEntries(ORDER_STATUSES.map((s) => [s.value, s]));

export const statusLabel = (status) => byValue[status]?.label ?? status;
export const statusBadge = (status) => `badge ${byValue[status]?.badge ?? 'bg-secondary'}`;

export const stopBadge = (status) =>
  ({
    pending: 'badge bg-secondary',
    arrived: 'badge bg-warning',
    completed: 'badge bg-success',
    failed: 'badge bg-danger',
  })[status] ?? 'badge bg-secondary';

export const formatMoney = (value) => Number(value ?? 0).toFixed(2);

export const errorText = (error, fallback = 'Something went wrong.') => {
  const data = error?.response?.data;
  if (data?.errors) {
    return Object.values(data.errors).flat().join(' ');
  }
  return data?.alertMessage || data?.message || fallback;
};
