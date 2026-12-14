<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money } from '../../../lib/format.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String, orderId: String });
const page = usePage();
const { isAuthenticated, requestLogin, notify, refreshCart } = useEcommerceShell();

// Pick a gateway and pay on the gateway's own page (a full-page redirect: many gateways refuse to be framed). The outcome
// is never taken from the redirect: the gateway returns to the order, and the order page asks the server whether it was paid.
const order = ref(null);
const gateways = ref([]);
const status = ref('loading'); // loading | ready | error | notfound
const error = ref('');
const cancelling = ref(false);
const confirmCancel = ref(false);
const now = ref(Date.now());
let ticker = null;

const m = (v) => money(v, props.currency || '₹');
const usable = computed(() => gateways.value.filter((g) => g.enabled && g.url));
const left = computed(() => (order.value?.payment_expires_at ? new Date(order.value.payment_expires_at).getTime() - now.value : null));
const expired = computed(() => left.value !== null && left.value <= 0);
const countdown = computed(() => {
  const total = Math.max(0, Math.floor((left.value || 0) / 1000));
  const mm = String(Math.floor(total / 60)).padStart(2, '0');
  const ss = String(total % 60).padStart(2, '0');

  return `${mm}:${ss}`;
});

// Same convention as Grocery and Pharmacy: the shared payment pipeline reads these parameters.
function gatewayHref(g) {
  const sep = g.url.includes('?') ? '&' : '?';

  return `${g.url}${sep}user_id=${page.props.auth?.user?.id}&ecommerce_order_id=${order.value.id}&amount=${Number(order.value.amount_due).toFixed(2)}&payment_for=ecommerce`;
}

async function load() {
  if (!isAuthenticated.value) return;
  status.value = 'loading';
  try {
    const [o, g] = await Promise.all([
      ecommerceApi.get(`/orders/${props.orderId}`),
      ecommerceApi.get('/payment-gateways').then((r) => r.data || []).catch(() => []),
    ]);
    order.value = o.data;
    gateways.value = g;
    // Already paid (a second tab, or the callback landed): there is nothing to pay.
    if (o.data.is_paid) { router.visit(`/ecommerce/orders/${props.orderId}/placed`); return; }
    status.value = 'ready';
  } catch (e) {
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  }
}

async function cancelUnpaid() {
  cancelling.value = true;
  try {
    order.value = (await ecommerceApi.post(`/orders/${props.orderId}/cancel-unpaid`, {})).data;
    confirmCancel.value = false;
    refreshCart().catch(() => {});
    notify('Order cancelled', 'success');
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    cancelling.value = false;
  }
}

onMounted(() => {
  ticker = setInterval(() => (now.value = Date.now()), 1000);
  load();
});
onBeforeUnmount(() => clearInterval(ticker));
</script>

<template>
  <EcommerceCustomerLayout title="Pay online" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" focused>
    <Head title="Pay online" />
    <div class="container py-3 py-lg-4" style="max-width: 640px">
      <div class="ec-page-hero"><h1 class="ec-page-hero__title">Pay online</h1></div>

      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to pay for your order.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="status === 'loading'" class="text-center text-muted py-5">Loading…</div>
      <EcEmpty v-else-if="status === 'notfound'" icon="ri-file-search-line" title="Order not found" message="We couldn't find this order on your account.">
        <Link href="/ecommerce" class="btn btn-primary rounded-pill px-4">Continue shopping</Link>
      </EcEmpty>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>

      <template v-else-if="order">
        <EcEmpty v-if="!order.payment_due" icon="ri-time-line" title="The payment time has ended" message="The payment time for this order has ended and the items were released.">
          <Link href="/ecommerce/cart" class="btn btn-primary rounded-pill px-4">Back to cart</Link>
        </EcEmpty>
        <template v-else>
          <div class="ec-card p-3 mb-3">
            <div class="text-muted">Amount to pay</div>
            <div class="ec-pay-amount">{{ m(order.amount_due) }}</div>
            <div class="small text-muted">Order {{ order.order_no }}</div>
            <div v-if="order.payment_expires_at" class="ec-pay-timer" :class="{ 'is-over': expired }" role="timer">
              <i class="ri-time-line"></i>
              <span v-if="!expired">Pay within {{ countdown }}</span>
              <span v-else>The payment time has ended</span>
            </div>
          </div>

          <h2 class="h6 fw-bold mb-2">Choose how to pay</h2>
          <p v-if="!usable.length" class="text-muted text-center py-4">No payment methods are available right now.</p>
          <div v-else class="ec-gw" :class="{ 'is-disabled': expired }">
            <a v-for="g in usable" :key="g.gateway" :href="expired ? undefined : gatewayHref(g)" class="ec-gw__tile" :aria-disabled="expired" :tabindex="expired ? -1 : 0">
              <img v-if="g.image" :src="g.image" :alt="g.gateway" />
              <span v-else>{{ g.gateway }}</span>
            </a>
          </div>
          <p class="small text-muted mt-3">You'll be taken to the payment page and brought back here. We confirm the payment with our records, so a slow bank page won't double-charge you.</p>

          <div class="mt-4 pt-3 border-top">
            <button v-if="!confirmCancel" type="button" class="btn btn-outline-danger rounded-pill" @click="confirmCancel = true">Cancel this order</button>
            <div v-else class="d-flex align-items-center gap-2 flex-wrap">
              <span class="small fw-semibold">Cancel this unpaid order?</span>
              <button type="button" class="btn btn-sm btn-danger rounded-pill" :disabled="cancelling" @click="cancelUnpaid">Yes, cancel</button>
              <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="confirmCancel = false">Keep it</button>
            </div>
          </div>
        </template>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-pay-amount { font-size: 1.9rem; font-weight: 800; color: var(--ec-primary); }
.ec-pay-timer { margin-top: 0.7rem; display: inline-flex; align-items: center; gap: 0.4rem; background: var(--ec-warning-soft); color: var(--ec-warning); border-radius: 999px; padding: 0.3rem 0.8rem; font-weight: 700; font-size: 0.88rem; }
.ec-pay-timer.is-over { background: var(--ec-danger-soft); color: var(--ec-danger); }
.ec-gw { display: grid; grid-template-columns: repeat(2, 1fr); gap: 0.75rem; }
.ec-gw.is-disabled { opacity: 0.5; pointer-events: none; }
.ec-gw__tile { display: flex; align-items: center; justify-content: center; min-height: 70px; padding: 0.75rem; background: var(--ec-surface); border: 1px solid var(--ec-border); border-radius: var(--ec-radius-md); box-shadow: var(--ec-shadow-sm); text-align: center; font-weight: 700; color: var(--ec-text); text-decoration: none; }
.ec-gw__tile:hover { box-shadow: var(--ec-shadow-md); }
.ec-gw__tile img { max-width: 130px; max-height: 40px; object-fit: contain; }
</style>
