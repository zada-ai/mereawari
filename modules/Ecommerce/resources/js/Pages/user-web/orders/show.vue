<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcStatusChip from '../../../Components/ec/EcStatusChip.vue';
import EcCancelDialog from '../../../Components/ec/EcCancelDialog.vue';
import EcDeliveryRatingDialog from '../../../Components/ec/EcDeliveryRatingDialog.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { arrivalDate, countdownText, money, shortDate } from '../../../lib/format.js';
import { buyAgain, copyText, isTrackable, openInvoice } from '../../../lib/orderActions.js';
import { usePolling } from '../../../composables/usePolling.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String, orderId: String });
const shell = useEcommerceShell();
const { isAuthenticated, requestLogin, notify, refreshOrdersInProgress } = shell;

const order = ref(null);
const status = ref('loading'); // loading | ready | error | notfound
const error = ref('');
const open = ref({});
const cancelFor = ref(null);
const rateFor = ref(null);
const cancellingUnpaid = ref(false);
const now = ref(Date.now());
let ticker = null;

const m = (v) => money(v, props.currency || '₹');
const subs = computed(() => order.value?.sub_orders || []);
const counts = computed(() => ({
  total: subs.value.length,
  delivered: subs.value.filter((s) => s.status === 'delivered').length,
  onTheWay: subs.value.filter((s) => ['courier_assigned', 'out_for_delivery', 'awaiting_courier', 'packed'].includes(s.status)).length,
}));
const left = computed(() => (order.value?.payment_expires_at ? new Date(order.value.payment_expires_at).getTime() - now.value : null));
const STEPS = ['Placed', 'Confirmed', 'Packed', 'On the way', 'Delivered'];
const STAGE = { pending_payment: 0, placed: 0, seller_confirmed: 1, packed: 2, awaiting_courier: 2, courier_unavailable: 2, courier_assigned: 2, out_for_delivery: 3, delivered: 4 };
const DEAD = ['seller_rejected', 'cancelled', 'expired', 'delivery_failed', 'returning_to_seller', 'returned_to_seller'];
const stage = (s) => STAGE[s.status];
const isDead = (s) => DEAD.includes(s.status);
const EVENTS = (t) => String(t || '').replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
const paymentLine = computed(() => {
  const p = order.value?.payment;
  if (!p) return '';
  if (p.method === 'cod') return 'Cash on delivery - pay each package\'s amount to its courier when it arrives.';
  if (p.method === 'wallet') return 'Paid with wallet';
  if (!p.is_paid) return 'Online payment - not paid yet';

  return `Paid online${p.gateway ? ` · ${p.gateway}` : ''}${p.reference ? ` · ref ${p.reference}` : ''}`;
});

async function load(silent = false) {
  if (!isAuthenticated.value) return;
  if (!silent) status.value = 'loading';
  try {
    order.value = (await ecommerceApi.get(`/orders/${props.orderId}`)).data;
    status.value = 'ready';
    if (!silent) subs.value.forEach((s, i) => (open.value[s.id] = subs.value.length === 1 || i === 0));
  } catch (e) {
    if (silent && status.value === 'ready') return;
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  }
}

function adopt(next) {
  // The cancel and rate calls return the order without its payment/timeline: keep those and re-read for the rest.
  order.value = { ...order.value, ...next, payment: order.value.payment, timeline: order.value.timeline };
  load(true);
  refreshOrdersInProgress().catch(() => {});
}

async function cancelUnpaid() {
  cancellingUnpaid.value = true;
  try {
    adopt((await ecommerceApi.post(`/orders/${props.orderId}/cancel-unpaid`, {})).data);
    notify('Order cancelled', 'success');
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    cancellingUnpaid.value = false;
  }
}

function cancelled(next) {
  cancelFor.value = null;
  notify('Package cancelled', 'success');
  adopt(next);
}
function rated(next) {
  rateFor.value = null;
  notify('Thanks for rating the delivery', 'success');
  adopt(next);
}

usePolling(() => load(true), 15);
onMounted(() => { ticker = setInterval(() => (now.value = Date.now()), 1000); load(); });
onBeforeUnmount(() => clearInterval(ticker));
</script>

<template>
  <EcommerceCustomerLayout title="Order" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders">
    <Head title="Order details" />
    <div class="container py-3 py-lg-4" style="max-width: 900px">
      <nav class="small mb-2"><Link href="/ecommerce/orders" class="text-decoration-none"><i class="ri-arrow-left-s-line"></i> My orders</Link></nav>

      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to see your order.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="status === 'loading'" class="text-center text-muted py-5">Loading your order…</div>
      <EcEmpty v-else-if="status === 'notfound'" icon="ri-file-search-line" title="Order not found" message="We couldn't find this order on your account.">
        <Link href="/ecommerce/orders" class="btn btn-primary rounded-pill px-4">My orders</Link>
      </EcEmpty>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button></div>

      <template v-else-if="order">
        <section class="ec-card ec-sum">
          <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
            <div>
              <div class="text-muted small">Order</div>
              <h1 class="h5 fw-bold mb-0">{{ order.order_no }} <button type="button" class="btn btn-sm btn-link p-0 text-muted" aria-label="Copy order ID" @click="copyText(shell, order.order_no)"><i class="ri-file-copy-line"></i></button></h1>
              <div class="small text-muted">Placed {{ shortDate(order.placed_at, true) }}</div>
            </div>
            <EcStatusChip :status="order.status" :label="order.status_label" />
          </div>
          <div class="ec-sum__facts">
            <div><span>Total</span><strong>{{ m(order.grand_total) }}</strong></div>
            <div v-if="counts.total > 1"><span>Packages</span><strong>{{ counts.total }} · {{ counts.delivered }} delivered · {{ counts.onTheWay }} on the way</strong></div>
            <div v-if="order.estimated_delivery_at && !['delivered', 'cancelled'].includes(order.status)"><span>Arriving by</span><strong>{{ arrivalDate(order.estimated_delivery_at) }}</strong></div>
            <div v-if="Number(order.refunded_total) > 0"><span>Refunded</span><strong class="text-success">{{ m(order.refunded_total) }}</strong></div>
          </div>
          <div class="d-flex flex-wrap gap-2 mt-3">
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" @click="buyAgain(shell, order.id)">Buy again</button>
            <button v-if="counts.delivered" type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="openInvoice(shell, order.id)"><i class="ri-download-2-line"></i> Invoice</button>
            <Link v-if="counts.delivered" href="/ecommerce/reviews" class="btn btn-sm btn-outline-secondary rounded-pill">Rate items</Link>
          </div>
        </section>

        <section v-if="order.payment_due" class="ec-pay-banner" data-test="pay-banner">
          <div class="flex-grow-1"><strong>Payment pending: {{ m(order.amount_due) }}</strong>
            <div class="small">{{ left !== null && left > 0 ? `Pay within ${countdownText(left)}` : 'The payment time has ended' }}</div></div>
          <Link v-if="left === null || left > 0" :href="`/ecommerce/orders/${order.id}/pay`" class="btn btn-primary rounded-pill">Pay now</Link>
          <button type="button" class="btn btn-outline-danger rounded-pill" :disabled="cancellingUnpaid" @click="cancelUnpaid">Cancel order</button>
        </section>

        <section v-for="(s, i) in subs" :key="s.id" class="ec-card ec-pkg">
          <button type="button" class="ec-pkg__head" :aria-expanded="Boolean(open[s.id])" @click="open[s.id] = !open[s.id]">
            <span class="text-start flex-grow-1">
              <strong>{{ subs.length > 1 ? `Package ${i + 1} of ${subs.length} · ` : '' }}{{ s.seller.name }}</strong>
              <span class="d-block small text-muted">{{ s.sub_order_no }} · {{ s.items.length }} {{ s.items.length === 1 ? 'item' : 'items' }} · {{ m(s.total) }}</span>
            </span>
            <EcStatusChip :status="s.status" :label="s.status_label" />
            <i :class="open[s.id] ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i>
          </button>

          <div v-show="open[s.id]" class="ec-pkg__body">
            <ol v-if="!isDead(s) && stage(s) !== undefined" class="ec-steps" aria-label="Progress">
              <li v-for="(label, idx) in STEPS" :key="label" :class="{ done: idx <= stage(s), now: idx === stage(s) }"><span></span>{{ label }}</li>
            </ol>
            <p v-if="s.status === 'delivery_failed'" class="small text-danger">The delivery could not be completed.</p>
            <p v-if="s.status === 'courier_unavailable'" class="small text-warning-emphasis">We're still finding a courier for this package.</p>

            <div class="ec-pkg__facts small">
              <div v-if="s.status === 'delivered' && s.courier?.delivered_at"><i class="ri-checkbox-circle-line text-success"></i> Delivered {{ shortDate(s.courier.delivered_at, true) }}<span v-if="s.otp_verified"> · verified with your delivery code</span></div>
              <div v-else-if="s.estimated_delivery_at && !isDead(s)"><i class="ri-time-line"></i> Arriving by {{ arrivalDate(s.estimated_delivery_at) }}<span v-if="s.running_late" class="text-danger"> · running late<span v-if="s.original_estimate_at"> (was {{ arrivalDate(s.original_estimate_at) }})</span></span></div>
              <div v-if="s.courier?.driver_name && !isDead(s) && s.status !== 'delivered'"><i class="ri-riding-line"></i> {{ s.courier.driver_name }} is bringing this package</div>
              <div v-if="s.delivery_code && !isDead(s) && !['delivered', 'pending_payment'].includes(s.status)" class="ec-code"><span>Delivery code</span><strong>{{ s.delivery_code }}</strong><small>Give this code to the courier when your order arrives</small></div>
            </div>

            <ul class="ec-items list-unstyled">
              <li v-for="it in s.items" :key="it.id"><span class="ec-items__img"><EcImage :src="it.image_url" :alt="it.name" /></span><span class="flex-grow-1"><strong class="d-block">{{ it.name }}</strong><small class="text-muted">{{ it.label }} <template v-if="it.label">· </template>{{ m(it.unit_price) }} × {{ it.quantity }}</small></span><strong>{{ m(it.line_total) }}</strong></li>
            </ul>

            <div class="ec-bill">
              <div><span>Items</span><span>{{ m(s.items_total) }}</span></div>
              <div><span>Delivery</span><span>{{ s.free_shipping_applied || Number(s.shipping_fee) === 0 ? 'Free' : m(s.shipping_fee) }}</span></div>
              <div v-if="Number(s.handling_fee) > 0"><span>Handling</span><span>{{ m(s.handling_fee) }}</span></div>
              <div v-if="Number(s.platform_fee) > 0"><span>Convenience fee</span><span>{{ m(s.platform_fee) }}</span></div>
              <div v-if="Number(s.discount_total) > 0" class="good"><span>Promo{{ order.promo_code ? ` (${order.promo_code})` : '' }}</span><span>-{{ m(s.discount_total) }}</span></div>
              <div v-if="Number(s.tax_total) > 0"><span>Taxes</span><span>{{ m(s.tax_total) }}</span></div>
              <div v-if="Number(s.cancellation_fee) > 0" class="bad"><span>Cancellation fee</span><span>{{ m(s.cancellation_fee) }}</span></div>
              <div v-if="s.refund" class="good"><span>Refund {{ s.refund.status === 'requested' ? '(pending)' : s.refund.status === 'declined' ? '(declined)' : '' }}</span><span>{{ m(s.refund.amount) }}</span></div>
              <div class="tot"><span>Package total</span><strong>{{ m(s.total) }}</strong></div>
            </div>

            <div class="d-flex flex-wrap gap-2 mt-3">
              <Link v-if="isTrackable(s)" :href="`/ecommerce/orders/${order.id}/packages/${s.id}/track`" class="btn btn-sm btn-primary rounded-pill">Track package</Link>
              <button v-if="s.can_cancel" type="button" class="btn btn-sm btn-outline-danger rounded-pill" @click="cancelFor = s">Cancel package</button>
              <Link v-if="s.return?.can_return" :href="`/ecommerce/packages/${s.id}/returns/new`" class="btn btn-sm btn-outline-primary rounded-pill">Return items<span v-if="s.return.deadline"> (until {{ shortDate(s.return.deadline) }})</span></Link>
              <Link v-if="s.return?.latest" :href="`/ecommerce/returns/${s.return.latest.id}`" class="btn btn-sm btn-outline-secondary rounded-pill">View return {{ s.return.latest.return_no }} · {{ s.return.latest.status_label }}</Link>
              <button v-if="s.can_rate_delivery" type="button" class="btn btn-sm btn-outline-primary rounded-pill" @click="rateFor = s">Rate delivery</button>
              <button v-if="!['pending_payment'].includes(s.status)" type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="buyAgain(shell, order.id, s.id)">Buy this again</button>
            </div>
            <p v-if="s.delivery_rating" class="small text-muted mt-2 mb-0"><i class="ri-star-fill text-warning"></i> You rated this delivery {{ s.delivery_rating.rating }} of 5<span v-if="s.delivery_rating.comment"> · “{{ s.delivery_rating.comment }}”</span></p>
          </div>
        </section>

        <section class="row g-3 mb-3">
          <div class="col-md-6"><div class="ec-card p-3 h-100"><h2 class="h6 fw-bold">Delivery address</h2><div>{{ order.contact_name }}<span v-if="order.contact_phone" class="text-muted"> · {{ order.contact_phone }}</span></div><div class="text-muted">{{ order.delivery_address }}</div></div></div>
          <div class="col-md-6"><div class="ec-card p-3 h-100"><h2 class="h6 fw-bold">Payment</h2><div>{{ paymentLine }}</div><div v-if="order.payment?.paid_at" class="small text-muted">Paid {{ shortDate(order.payment.paid_at, true) }}</div></div></div>
        </section>

        <section class="ec-card ec-bill ec-bill--order">
          <h2 class="h6 fw-bold">Bill summary</h2>
          <div><span>Items</span><span>{{ m(order.items_total) }}</span></div>
          <div><span>Delivery</span><span>{{ Number(order.shipping_total) === 0 ? 'Free' : m(order.shipping_total) }}</span></div>
          <div v-if="Number(order.handling_total) > 0"><span>Handling</span><span>{{ m(order.handling_total) }}</span></div>
          <div v-if="Number(order.platform_fee_total) > 0"><span>Convenience fee</span><span>{{ m(order.platform_fee_total) }}</span></div>
          <div v-if="Number(order.discount_total) > 0" class="good"><span>Promo discount</span><span>-{{ m(order.discount_total) }}</span></div>
          <div v-if="Number(order.tax_total) > 0"><span>Taxes</span><span>{{ m(order.tax_total) }}</span></div>
          <div class="tot"><span>Total</span><strong>{{ m(order.grand_total) }}</strong></div>
        </section>

        <details v-if="order.timeline?.length" class="ec-card p-3 mt-3">
          <summary class="fw-bold">Order history</summary>
          <ul class="list-unstyled mt-2 mb-0 small">
            <li v-for="(e, i) in order.timeline" :key="i" class="py-1 border-bottom"><strong>{{ EVENTS(e.type) }}</strong> <span class="text-muted">· {{ shortDate(e.at, true) }}</span><div v-if="e.note" class="text-muted">{{ e.note }}</div></li>
          </ul>
        </details>
      </template>
    </div>

    <EcCancelDialog v-if="cancelFor" :order-id="order.id" :sub="cancelFor" :payment-method="order.payment_method" @close="cancelFor = null" @done="cancelled" />
    <EcDeliveryRatingDialog v-if="rateFor" :order-id="order.id" :sub="rateFor" @close="rateFor = null" @done="rated" />
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-sum { padding: 1.1rem 1.2rem; margin-bottom: 1rem; }
.ec-sum__facts { display: flex; flex-wrap: wrap; gap: 0.5rem 2rem; margin-top: 0.9rem; }
.ec-sum__facts div { display: grid; }
.ec-sum__facts span { font-size: 0.8rem; color: var(--ec-text-muted); }
.ec-pay-banner { display: flex; align-items: center; flex-wrap: wrap; gap: 0.75rem; background: var(--ec-warning-soft); color: #4a3200; border-radius: var(--ec-radius-md); padding: 0.9rem 1.1rem; margin-bottom: 1rem; }
.ec-pkg { margin-bottom: 1rem; overflow: hidden; }
.ec-pkg__head { display: flex; align-items: center; gap: 0.7rem; width: 100%; border: 0; background: transparent; padding: 1rem 1.1rem; }
.ec-pkg__body { padding: 0 1.1rem 1.1rem; border-top: 1px solid var(--ec-border); }
.ec-steps { list-style: none; display: flex; padding: 1rem 0 0.6rem; margin: 0; }
.ec-steps li { flex: 1; text-align: center; font-size: 0.74rem; color: var(--ec-text-muted); position: relative; }
.ec-steps li span { display: block; width: 14px; height: 14px; border-radius: 50%; margin: 0 auto 0.3rem; background: #d6d9e3; position: relative; z-index: 1; }
.ec-steps li::before { content: ''; position: absolute; top: 6px; inset-inline-start: -50%; width: 100%; height: 2px; background: #d6d9e3; }
.ec-steps li:first-child::before { display: none; }
.ec-steps li.done span, .ec-steps li.done::before { background: var(--ec-primary); }
.ec-steps li.now { color: var(--ec-text); font-weight: 700; }
.ec-pkg__facts { display: grid; gap: 0.3rem; margin: 0.6rem 0; }
.ec-code { background: var(--ec-primary-soft); border-radius: var(--ec-radius-sm); padding: 0.6rem 0.9rem; display: grid; }
.ec-code strong { font-size: 1.5rem; letter-spacing: 6px; color: var(--ec-primary-dark); }
.ec-items { display: grid; gap: 0.7rem; margin: 0.8rem 0; }
.ec-items li { display: flex; align-items: center; gap: 0.7rem; }
.ec-items__img { flex: 0 0 52px; height: 52px; border-radius: 10px; overflow: hidden; }
.ec-bill { display: grid; gap: 0.2rem; font-size: 0.9rem; color: var(--ec-text-muted); }
.ec-bill > div { display: flex; justify-content: space-between; }
.ec-bill .good span:last-child { color: var(--ec-deal); font-weight: 700; }
.ec-bill .bad span:last-child { color: var(--ec-danger); font-weight: 700; }
.ec-bill .tot { border-top: 1px dashed var(--ec-border); padding-top: 0.4rem; margin-top: 0.3rem; color: var(--ec-text); font-size: 1rem; }
.ec-bill--order { padding: 1rem 1.1rem; }
</style>
