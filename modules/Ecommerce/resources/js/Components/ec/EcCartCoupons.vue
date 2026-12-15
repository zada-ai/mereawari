<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { money } from '../../lib/format.js';

// "Coupons & Bank Offers" card: a one-line summary plus a sheet listing every code with whether it works now and why not
// (the app's EcommerceCouponsCard). The server decides what works; this only shows it and sends apply / remove.
const props = defineProps({
  offers: { type: Object, default: () => ({ offers: [], applied: null }) },
  busy: Boolean,
  error: { type: String, default: '' },
});
const emit = defineEmits(['apply', 'remove']);
const page = usePage();
const cur = computed(() => page.props.currency || '₹');
const open = ref(false);
const code = ref('');

const list = computed(() => props.offers?.offers || []);
const applied = computed(() => props.offers?.applied || null);
const eligible = computed(() => list.value.filter((o) => o.eligible));
const best = computed(() => Math.max(0, ...eligible.value.map((o) => Number(o.estimated_discount || 0))));
const summary = computed(() => {
  if (applied.value) return `${applied.value.code} applied - you save ${money(applied.value.discount, cur.value)}`;
  if (best.value > 0) return `Save upto ${money(best.value, cur.value)}`;

  return 'No coupon works for this cart yet';
});

function submit() {
  if (!code.value.trim() || props.busy) return;
  emit('apply', code.value.trim());
}
</script>

<template>
  <div class="ec-card ec-coupons">
    <div class="d-flex align-items-center gap-3">
      <i class="ri-coupon-3-line ec-coupons__icon"></i>
      <div class="flex-grow-1">
        <div class="fw-bold">Coupons &amp; Bank Offers</div>
        <div class="small" :class="applied ? 'text-success' : 'text-muted'">{{ summary }}</div>
      </div>
      <button v-if="applied" type="button" class="btn btn-sm btn-outline-danger rounded-pill" :disabled="busy" @click="emit('remove')">Remove</button>
      <button type="button" class="btn btn-sm btn-link fw-bold text-decoration-none" @click="open = true">View All Offers</button>
    </div>
    <p v-if="error && !open" class="text-danger small mt-2 mb-0">{{ error }}</p>

    <div v-if="open" class="ec-sheet" role="dialog" aria-modal="true" aria-label="Coupons and offers" @click.self="open = false">
      <div class="ec-sheet__panel">
        <div class="d-flex align-items-center justify-content-between mb-3">
          <h5 class="mb-0">Coupons &amp; Bank Offers</h5>
          <button type="button" class="btn-close" aria-label="Close" @click="open = false"></button>
        </div>
        <form class="d-flex gap-2 mb-2" @submit.prevent="submit">
          <input v-model="code" type="text" class="form-control text-uppercase" placeholder="Have a coupon code?" maxlength="50" autocomplete="off" />
          <button type="submit" class="btn btn-primary" :disabled="busy || !code.trim()">Apply</button>
        </form>
        <p v-if="error" class="text-danger small">{{ error }}</p>
        <p v-if="!list.length" class="text-muted my-4 text-center">No coupons are available right now.</p>
        <ul class="list-unstyled mb-0 d-grid gap-2">
          <li v-for="o in list" :key="o.code" class="ec-offer" :class="{ 'ec-offer--off': !o.eligible && !o.applied }">
            <div class="flex-grow-1">
              <div class="ec-offer__code">{{ o.code }}</div>
              <div class="small">{{ o.title || o.description }}</div>
              <div v-if="o.title && o.description" class="small text-muted">{{ o.description }}</div>
              <div v-if="o.eligible && o.estimated_discount" class="small text-success fw-semibold">Extra {{ money(o.estimated_discount, cur) }} OFF</div>
              <div v-else-if="!o.eligible && o.reason" class="small text-danger">{{ o.reason }}</div>
            </div>
            <button v-if="o.applied" type="button" class="btn btn-sm btn-outline-danger rounded-pill" :disabled="busy" @click="emit('remove')">Remove</button>
            <button v-else type="button" class="btn btn-sm btn-primary rounded-pill" :disabled="busy || !o.eligible" @click="emit('apply', o.code)">Apply</button>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ec-coupons__icon { font-size: 1.6rem; color: var(--ec-primary); }
.ec-sheet { position: fixed; inset: 0; z-index: 1090; background: rgba(15, 23, 42, 0.5); display: flex; align-items: flex-end; justify-content: center; }
.ec-sheet__panel { background: var(--ec-surface); width: 100%; max-width: 560px; max-height: 85vh; overflow: auto; border-radius: var(--ec-radius-xl) var(--ec-radius-xl) 0 0; padding: 1.25rem; }
@media (min-width: 768px) { .ec-sheet { align-items: center; } .ec-sheet__panel { border-radius: var(--ec-radius-xl); } }
.ec-offer { display: flex; align-items: center; gap: 0.75rem; border: 1px dashed var(--ec-primary); border-radius: var(--ec-radius-md); padding: 0.75rem 0.9rem; background: var(--ec-primary-soft); }
.ec-offer--off { border-color: var(--ec-border); background: #f3f4f6; opacity: 0.85; }
.ec-offer__code { font-weight: 800; letter-spacing: 0.6px; }
</style>
