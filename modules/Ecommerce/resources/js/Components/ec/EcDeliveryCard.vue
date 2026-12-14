<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { money } from '../../lib/format.js';

const props = defineProps({
  delivery: { type: Object, default: null },
  loading: Boolean,
  hasLocation: Boolean,
  address: { type: String, default: null },
  seller: { type: Object, default: null },
  returnPolicy: { type: Object, default: null },
});
defineEmits(['change-location']);

const page = usePage();
const cur = computed(() => page.props.currency || '₹');

function eta(mins) {
  if (mins === null || mins === undefined) return null;
  if (mins < 90) return `about ${Math.max(5, Math.round(mins / 5) * 5)} mins`;
  const h = Math.round(mins / 60);

  return h < 24 ? `about ${h} hr` : `about ${Math.round(h / 24)} day${Math.round(h / 24) === 1 ? '' : 's'}`;
}

const fee = computed(() => {
  const d = props.delivery;
  if (!d) return null;
  if (d.free_shipping_applied) return 'Free delivery';
  const v = d.shipping_fee ?? d.shipping_cost;

  return v === null || v === undefined ? null : `Delivery ${money(v, cur.value)}`;
});
</script>

<template>
  <section class="ec-card ec-del">
    <div class="ec-del__head">
      <strong>Delivery &amp; services</strong>
      <button type="button" class="ec-del__change" @click="$emit('change-location')">{{ hasLocation ? 'Change' : 'Set location' }}</button>
    </div>
    <p v-if="!hasLocation" class="text-muted small mb-0">Set your delivery location to see the delivery time and fee.</p>
    <template v-else>
      <p v-if="address" class="ec-del__addr"><i class="ri-map-pin-2-line"></i> {{ address }}</p>
      <div v-if="loading" class="text-muted small">Checking delivery…</div>
      <p v-else-if="delivery?.shipping_error" class="text-danger small mb-0">{{ delivery.shipping_error }}</p>
      <ul v-else-if="delivery" class="ec-del__list">
        <li v-if="delivery.eta_mins != null"><i class="ri-truck-line"></i> Delivered in {{ eta(delivery.eta_mins) }}</li>
        <li v-if="fee"><i class="ri-money-rupee-circle-line"></i> {{ fee }}<span v-if="!delivery.free_shipping_applied && delivery.free_shipping_threshold" class="text-muted"> · free above {{ money(delivery.free_shipping_threshold, cur) }}</span></li>
        <li v-if="seller && seller.handling_fee > 0"><i class="ri-hand-coin-line"></i> Handling fee {{ money(seller.handling_fee, cur) }}</li>
        <li v-else-if="seller"><i class="ri-hand-coin-line"></i> No handling fee</li>
        <li v-if="delivery.dispatch_in_mins"><i class="ri-box-3-line"></i> Dispatched within {{ eta(delivery.dispatch_in_mins) }}</li>
        <li><i class="ri-wallet-3-line"></i> {{ delivery.cod?.available === false ? (delivery.cod?.reason || 'Cash on delivery unavailable') : 'Pay on delivery available' }}</li>
        <li v-if="returnPolicy"><i class="ri-arrow-go-back-line"></i> {{ returnPolicy.returnable ? `Easy returns within ${returnPolicy.window_days} days` : 'Not returnable' }}</li>
      </ul>
    </template>
  </section>
</template>

<style scoped>
.ec-del__head { display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem; }
.ec-del__change { border: 0; background: none; color: var(--ec-primary); font-weight: 700; font-size: 0.85rem; cursor: pointer; }
.ec-del__addr { color: var(--ec-text-muted); font-size: 0.85rem; margin: 0 0 0.5rem; }
.ec-del__list { list-style: none; padding: 0; margin: 0; display: grid; gap: 0.45rem; font-size: 0.9rem; }
.ec-del__list i { color: var(--ec-primary); margin-inline-end: 0.4rem; }
</style>
