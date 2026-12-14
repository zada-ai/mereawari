<script setup>
import { computed } from 'vue';

const props = defineProps({ status: String, label: String });
const tone = computed(() => {
  if (['delivered', 'refunded', 'completed', 'paid'].includes(props.status)) return 'good';
  if (['cancelled', 'expired', 'seller_rejected', 'delivery_failed', 'returned_to_seller', 'rejected', 'declined', 'admin_rejected', 'lapsed'].includes(props.status)) return 'bad';
  if (['pending_payment', 'awaiting_payment', 'requested', 'disputed', 'courier_unavailable', 'returning_to_seller', 'partially_delivered'].includes(props.status)) return 'warn';

  return 'info';
});
</script>

<template><span class="ec-chip" :class="`ec-chip--${tone}`">{{ label || status }}</span></template>

<style scoped>
.ec-chip { display: inline-block; border-radius: 999px; padding: 0.15rem 0.7rem; font-size: 0.78rem; font-weight: 700; white-space: nowrap; }
.ec-chip--good { background: var(--ec-deal-soft); color: var(--ec-deal); }
.ec-chip--bad { background: var(--ec-danger-soft); color: var(--ec-danger); }
.ec-chip--warn { background: var(--ec-warning-soft); color: var(--ec-warning); }
.ec-chip--info { background: var(--ec-primary-soft); color: var(--ec-primary-dark); }
</style>
