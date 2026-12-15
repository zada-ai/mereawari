<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money } from '../../../lib/format.js';
import { BUILT } from '../../../lib/builtPages.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String, orderId: String });
const { isAuthenticated, requestLogin, notify, refreshBadges } = useEcommerceShell();

// "Order placed". For an online order this is also where the gateway returns: what happened is read from the server,
// never from the redirect (the gateway's callback to us can arrive after the customer does), so a still-unpaid order is
// asked about a few times before it is called "not paid".
const order = ref(null);
const status = ref('loading'); // loading | verifying | ready | error | notfound
const error = ref('');
const copied = ref(false);
let timer = null;
let alive = true;

const m = (v) => money(v, props.currency || '₹');
const paid = computed(() => order.value && (order.value.is_paid || order.value.payment_method !== 'online'));
const gone = computed(() => order.value && order.value.payment_method === 'online' && !order.value.is_paid && !order.value.payment_due);
const sellers = computed(() => order.value?.sub_orders?.length || 0);
const arrival = computed(() => (order.value?.estimated_delivery_at ? new Date(order.value.estimated_delivery_at).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' }) : ''));

async function fetchOrder() {
  return (await ecommerceApi.get(`/orders/${props.orderId}`)).data;
}

async function load() {
  if (!isAuthenticated.value) return;
  status.value = 'loading';
  try {
    order.value = await fetchOrder();
    // Unpaid online order: the callback may still be on its way, so ask again a few times.
    if (order.value.payment_method === 'online' && !order.value.is_paid && order.value.payment_due) {
      status.value = 'verifying';
      for (let attempt = 1; attempt < 4 && alive; attempt++) {
        await new Promise((resolve) => { timer = setTimeout(resolve, 2000); });
        if (!alive) return;
        try { order.value = await fetchOrder(); } catch { /* a flaky connection right after the redirect is normal */ }
        if (order.value.is_paid || !order.value.payment_due) break;
      }
    }
    status.value = 'ready';
    refreshBadges();
  } catch (e) {
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  }
}

async function copyId() {
  try {
    await navigator.clipboard.writeText(order.value.order_no);
    copied.value = true;
    notify('Order ID copied', 'success');
    setTimeout(() => (copied.value = false), 2000);
  } catch {
    notify(order.value.order_no, 'info');
  }
}

onMounted(load);
onBeforeUnmount(() => { alive = false; clearTimeout(timer); });
</script>

<template>
  <EcommerceCustomerLayout title="Order placed" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" focused>
    <Head title="Order placed" />
    <div class="container py-4" style="max-width: 640px">
      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to see your order.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="status === 'loading'" class="text-center text-muted py-5">Loading your order…</div>
      <div v-else-if="status === 'verifying'" class="text-center py-5" role="status"><div class="spinner-border text-primary mb-3"></div><div>Confirming your payment…</div></div>
      <EcEmpty v-else-if="status === 'notfound'" icon="ri-file-search-line" title="Order not found" message="We couldn't find this order on your account.">
        <Link href="/ecommerce" class="btn btn-primary rounded-pill px-4">Continue shopping</Link>
      </EcEmpty>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>

      <template v-else-if="order">
        <!-- Not paid yet: the same choices the app gives. -->
        <div v-if="!paid && !gone" class="ec-card ec-done text-center">
          <div class="ec-done__icon ec-done__icon--warn"><i class="ri-error-warning-line"></i></div>
          <h1 class="h4 fw-bold">Payment not completed</h1>
          <p class="text-muted">We haven't received your payment yet. You can try again while the payment time lasts.</p>
          <Link :href="`/ecommerce/orders/${order.id}/pay`" class="btn btn-primary rounded-pill px-4">Pay now</Link>
        </div>
        <div v-else-if="gone" class="ec-card ec-done text-center">
          <div class="ec-done__icon ec-done__icon--bad"><i class="ri-time-line"></i></div>
          <h1 class="h4 fw-bold">The payment time has ended</h1>
          <p class="text-muted">The payment time for this order has ended and the items were released.</p>
          <Link href="/ecommerce/cart" class="btn btn-primary rounded-pill px-4">Back to cart</Link>
        </div>

        <div v-else class="ec-card ec-done text-center" data-test="order-placed">
          <div class="ec-done__icon"><i class="ri-check-line"></i></div>
          <span class="ec-done__pill">ORDER CONFIRMED</span>
          <h1 class="h4 fw-bold mt-2">{{ order.payment_method === 'online' ? 'Payment received' : 'Order Placed Successfully!' }}</h1>
          <p class="text-muted mb-3">Your order has been sent to the sellers. You'll be notified as it progresses.</p>

          <button type="button" class="ec-done__id" :aria-label="`Copy order ID ${order.order_no}`" @click="copyId"><span class="text-muted small">Order</span> <strong>{{ order.order_no }}</strong> <i :class="copied ? 'ri-check-line text-success' : 'ri-file-copy-line'"></i></button>

          <div class="ec-done__facts">
            <div><span>Total</span><strong>{{ m(order.grand_total) }}</strong></div>
            <div><span>Sold by</span><strong>{{ sellers === 1 ? '1 seller' : `${sellers} sellers` }}</strong></div>
            <div v-if="arrival"><span>Arriving by</span><strong>{{ arrival }}</strong></div>
          </div>

          <ul v-if="sellers > 1" class="list-unstyled text-start ec-done__pkgs">
            <li v-for="(s, i) in order.sub_orders" :key="s.id"><i class="ri-box-3-line"></i> Package {{ i + 1 }} of {{ sellers }} · {{ s.seller.name }}<span v-if="s.estimated_delivery_at" class="text-muted"> · by {{ new Date(s.estimated_delivery_at).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) }}</span></li>
          </ul>

          <div class="d-grid gap-2 mt-3">
            <Link v-if="BUILT.orders" :href="`/ecommerce/orders/${order.id}`" class="btn btn-primary rounded-pill">View Order Details</Link>
            <Link href="/ecommerce" class="btn rounded-pill" :class="BUILT.orders ? 'btn-outline-primary' : 'btn-primary'">Continue shopping</Link>
          </div>

          <ul class="ec-done__trust list-unstyled">
            <li><i class="ri-shield-check-line"></i> 100% Buyer Protection</li>
            <li><i class="ri-arrow-go-back-line"></i> Easy 7-Day Returns</li>
          </ul>
        </div>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-done { padding: 1.75rem 1.25rem; }
.ec-done__icon { width: 72px; height: 72px; border-radius: 50%; background: var(--ec-deal-soft); color: var(--ec-deal); display: inline-flex; align-items: center; justify-content: center; font-size: 2.2rem; margin-bottom: 0.7rem; box-shadow: 0 0 0 10px rgba(22, 163, 74, 0.08); }
.ec-done__icon--warn { background: var(--ec-warning-soft); color: var(--ec-warning); box-shadow: 0 0 0 10px rgba(180, 83, 9, 0.08); }
.ec-done__icon--bad { background: var(--ec-danger-soft); color: var(--ec-danger); box-shadow: 0 0 0 10px rgba(220, 38, 38, 0.08); }
.ec-done__pill { display: inline-block; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; border-radius: 999px; padding: 0.15rem 0.8rem; font-size: 0.7rem; font-weight: 700; letter-spacing: 0.3px; }
.ec-done__id { border: 1px dashed var(--ec-border); background: var(--ec-bg); border-radius: var(--ec-radius-md); padding: 0.55rem 1rem; display: inline-flex; gap: 0.5rem; align-items: center; }
.ec-done__facts { display: flex; justify-content: center; gap: 1.5rem; flex-wrap: wrap; margin-top: 1.1rem; }
.ec-done__facts div { display: grid; }
.ec-done__facts span { color: var(--ec-text-muted); font-size: 0.8rem; }
.ec-done__pkgs { margin-top: 1rem; display: grid; gap: 0.35rem; font-size: 0.9rem; }
.ec-done__trust { display: flex; justify-content: center; gap: 1.25rem; margin: 1.2rem 0 0; font-size: 0.8rem; color: var(--ec-text-muted); flex-wrap: wrap; }
.ec-done__trust i { color: var(--ec-primary); }
</style>
