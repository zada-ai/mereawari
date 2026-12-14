<script setup>
import { onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { ecommerceApi } from '../../lib/ecommerceApi.js';
import { money, shortDate } from '../../lib/format.js';

// Cancel one seller's package: the server quotes what it would cost right now (fee, what comes back, a plain warning)
// before anything happens, and the customer confirms that quote. Nothing here works out money.
const props = defineProps({ orderId: String, sub: Object, paymentMethod: String });
const emit = defineEmits(['close', 'done']);
const cur = usePage().props.currency || '₹';
const quote = ref(null);
const error = ref('');
const busy = ref(false);
const reason = ref('');
const REASONS = ['Ordered by mistake', 'Found a better price', 'Delivery is taking too long', 'Want to change the items', 'Other'];

onMounted(async () => {
  try {
    quote.value = (await ecommerceApi.get(`/orders/${props.orderId}/sub-orders/${props.sub.id}/cancel-quote`)).data;
  } catch (e) {
    error.value = e.message;
  }
});

async function confirm() {
  busy.value = true;
  error.value = '';
  try {
    const { data } = await ecommerceApi.post(`/orders/${props.orderId}/sub-orders/${props.sub.id}/cancel`, { reason: reason.value || undefined });
    emit('done', data);
  } catch (e) {
    error.value = e.message;
    busy.value = false;
  }
}
const refundTo = () => (props.paymentMethod === 'wallet' ? 'your wallet' : 'your original payment method');
</script>

<template>
  <div class="ec-modal" role="dialog" aria-modal="true" aria-label="Cancel package" @click.self="emit('close')">
    <div class="ec-modal__panel">
      <div class="d-flex justify-content-between align-items-center mb-2"><h5 class="mb-0">Cancel package {{ sub.sub_order_no }}</h5><button type="button" class="btn-close" aria-label="Close" @click="emit('close')"></button></div>
      <div v-if="!quote && !error" class="text-muted py-4 text-center">Checking what cancelling would cost…</div>
      <p v-if="error" class="text-danger">{{ error }}</p>
      <template v-if="quote">
        <div v-if="!quote.can_cancel" class="alert alert-warning mb-0">{{ quote.warning_message || 'This package can no longer be cancelled.' }}</div>
        <template v-else>
          <div class="alert mb-3" :class="quote.fee > 0 ? 'alert-warning' : 'alert-success'">{{ quote.warning_message }}<div v-if="quote.free_until && quote.fee === 0" class="small mt-1">Free until {{ shortDate(quote.free_until, true) }}</div></div>
          <dl class="ec-quote">
            <template v-if="quote.is_paid">
              <dt>Cancellation fee</dt><dd>{{ money(quote.fee, cur) }}</dd>
              <dt v-if="quote.delivery_refund > 0">Delivery charge returned</dt><dd v-if="quote.delivery_refund > 0">{{ money(quote.delivery_refund, cur) }}</dd>
              <dt class="fw-bold">You get back</dt><dd class="fw-bold text-success">{{ money(quote.refund_amount, cur) }}</dd>
              <dd class="ec-quote__note">Refunded to {{ refundTo() }}.</dd>
            </template>
            <template v-else><dt>Nothing was paid yet</dt><dd>No charge</dd></template>
          </dl>
          <label class="form-label small text-muted" for="cancel-reason">Reason (optional)</label>
          <select id="cancel-reason" v-model="reason" class="form-select mb-3"><option value="">Choose a reason</option><option v-for="r in REASONS" :key="r" :value="r">{{ r }}</option></select>
          <div class="d-flex gap-2 justify-content-end"><button type="button" class="btn btn-outline-secondary rounded-pill" @click="emit('close')">Keep package</button><button type="button" class="btn btn-danger rounded-pill" :disabled="busy" @click="confirm">{{ busy ? 'Cancelling…' : 'Cancel package' }}</button></div>
        </template>
      </template>
    </div>
  </div>
</template>

<style scoped>
.ec-modal { position: fixed; inset: 0; z-index: 1090; background: rgba(15, 23, 42, 0.5); display: flex; align-items: center; justify-content: center; padding: 1rem; }
.ec-modal__panel { background: var(--ec-surface); width: 100%; max-width: 480px; max-height: 90vh; overflow: auto; border-radius: var(--ec-radius-xl); padding: 1.25rem; }
.ec-quote { display: grid; grid-template-columns: 1fr auto; gap: 0.3rem 1rem; margin-bottom: 1rem; }
.ec-quote dt { font-weight: 500; color: var(--ec-text-muted); }
.ec-quote dd { margin: 0; text-align: end; }
.ec-quote__note { grid-column: 1 / -1; text-align: start !important; color: var(--ec-text-muted); font-size: 0.85rem; }
</style>
