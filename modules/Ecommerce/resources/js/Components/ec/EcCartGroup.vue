<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import EcImage from './EcImage.vue';
import { money } from '../../lib/format.js';

// One seller's package in the cart: its lines, each with whether it can be ordered, and the subtotal of the ones that can.
const props = defineProps({ group: { type: Object, required: true }, busyIds: { type: Array, default: () => [] } });
const emit = defineEmits(['quantity', 'remove']);
const page = usePage();
const cur = computed(() => page.props.currency || '₹');

const okCount = computed(() => props.group.items.filter((l) => l.status === 'ok').reduce((n, l) => n + l.quantity, 0));

function problem(line) {
  switch (line.status) {
    case 'out_of_stock': return 'Out of stock - remove it to continue';
    case 'insufficient_stock': return `Only ${line.available_qty} available - reduce the quantity`;
    case 'unavailable': return 'No longer available - remove it';
    case 'seller_closed': return "This seller isn't taking orders right now";
    case 'seller_unavailable': return "This seller doesn't deliver to your location";
    default: return '';
  }
}
const maxQty = (line) => Math.max(1, Math.min(99, line.available_qty || 99));
const busy = (line) => props.busyIds.includes(line.id);
</script>

<template>
  <section class="ec-card ec-cgroup" :aria-label="`Items from ${group.seller.name}`">
    <header class="ec-cgroup__head">
      <Link :href="`/ecommerce/sellers/${group.seller.id}`" class="ec-cgroup__seller"><i class="ri-store-2-line"></i> {{ group.seller.name }}</Link>
      <span v-if="group.seller.city" class="small text-muted">{{ group.seller.city }}</span>
    </header>

    <article v-for="line in group.items" :key="line.id" class="ec-line" :class="{ 'ec-line--bad': line.status !== 'ok' }">
      <Link :href="`/ecommerce/p/${line.product_id}`" class="ec-line__img"><EcImage :src="line.image_url" :alt="line.name" /></Link>
      <div class="ec-line__body">
        <Link :href="`/ecommerce/p/${line.product_id}`" class="ec-line__name">{{ line.name }}</Link>
        <div v-if="line.label" class="small text-muted">{{ line.label }}</div>
        <div class="ec-line__price">
          <strong>{{ money(line.unit_price, cur) }}</strong>
          <s v-if="line.compare_at_price" class="text-muted small">{{ money(line.compare_at_price, cur) }}</s>
          <span v-if="line.discount_percent > 0" class="ec-line__off">{{ line.discount_percent }}% off</span>
        </div>
        <div v-if="line.price_changed" class="small ec-line__changed">Price changed from {{ money(line.price_snapshot, cur) }} to {{ money(line.unit_price, cur) }}</div>
        <div v-if="line.status !== 'ok'" class="small ec-line__problem"><i class="ri-error-warning-line"></i> {{ problem(line) }}</div>
        <div class="ec-line__actions">
          <div v-if="line.status === 'ok' || line.status === 'insufficient_stock'" class="ec-qty" role="group" aria-label="Quantity">
            <button type="button" :disabled="busy(line) || line.quantity <= 1" aria-label="Decrease quantity" @click="emit('quantity', line, line.quantity - 1)"><i class="ri-subtract-line"></i></button>
            <span aria-live="polite">{{ line.quantity }}</span>
            <button type="button" :disabled="busy(line) || line.quantity >= maxQty(line)" aria-label="Increase quantity" @click="emit('quantity', line, line.quantity + 1)"><i class="ri-add-line"></i></button>
          </div>
          <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none" :disabled="busy(line)" @click="emit('remove', line)"><i class="ri-delete-bin-6-line"></i> Remove</button>
          <strong class="ms-auto">{{ money(line.line_total, cur) }}</strong>
        </div>
      </div>
    </article>

    <footer v-if="okCount" class="ec-cgroup__foot">
      <span>Store Subtotal ({{ okCount }} {{ okCount === 1 ? 'item' : 'items' }}):</span>
      <strong>{{ money(group.payable_items_total, cur) }}</strong>
    </footer>
  </section>
</template>

<style scoped>
.ec-cgroup { padding: 0; overflow: hidden; margin-bottom: 1rem; }
.ec-cgroup__head { display: flex; align-items: center; justify-content: space-between; padding: 0.8rem 1rem; border-bottom: 1px solid var(--ec-border); }
.ec-cgroup__seller { font-weight: 800; color: var(--ec-text); text-decoration: none; }
.ec-line { display: flex; gap: 0.9rem; padding: 1rem; border-bottom: 1px solid var(--ec-border); }
.ec-line--bad { background: #fffbfb; }
.ec-line__img { flex: 0 0 84px; height: 84px; border-radius: var(--ec-radius-md); overflow: hidden; background: var(--ec-primary-soft); }
.ec-line__body { flex: 1; min-width: 0; }
.ec-line__name { font-weight: 700; color: var(--ec-text); text-decoration: none; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.ec-line__price { display: flex; align-items: baseline; gap: 0.45rem; margin-top: 0.2rem; }
.ec-line__off { color: var(--ec-deal); font-weight: 700; font-size: 0.8rem; }
.ec-line__changed { color: var(--ec-warning); }
.ec-line__problem { color: var(--ec-danger); font-weight: 600; margin-top: 0.2rem; }
.ec-line__actions { display: flex; align-items: center; gap: 0.75rem; margin-top: 0.55rem; flex-wrap: wrap; }
.ec-qty { display: inline-flex; align-items: center; border: 1px solid var(--ec-border); border-radius: var(--ec-radius-pill); overflow: hidden; }
.ec-qty button { border: 0; background: transparent; width: 34px; height: 34px; color: var(--ec-primary); }
.ec-qty button:disabled { color: #b8bcc8; }
.ec-qty span { min-width: 30px; text-align: center; font-weight: 700; }
.ec-cgroup__foot { display: flex; justify-content: space-between; padding: 0.8rem 1rem; background: var(--ec-primary-soft); }
</style>
