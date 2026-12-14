<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcStatusChip from '../../../Components/ec/EcStatusChip.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money, shortDate } from '../../../lib/format.js';
import { usePolling } from '../../../composables/usePolling.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String, returnId: Number });
const { isAuthenticated, requestLogin, notify } = useEcommerceShell();
const m = (v) => money(v, props.currency || '₹');
const ret = ref(null);
const status = ref('loading');
const error = ref('');
const busy = ref(false);
const confirmCancel = ref(false);
const appealing = ref(false);
const appealNote = ref('');

const STEPS = [['requested', 'Requested'], ['approved', 'Approved'], ['pickup_scheduled', 'Pickup scheduled'], ['picked_up', 'Picked up'], ['received', 'Received'], ['refunded', 'Refunded']];
const index = computed(() => STEPS.findIndex(([k]) => k === ret.value?.status));
const ended = computed(() => ['rejected', 'disputed', 'admin_rejected', 'cancelled', 'lapsed'].includes(ret.value?.status));
const REASONS = { defective: 'Defective or not working', damaged: 'Arrived damaged', wrong_item: 'Wrong item sent', not_as_described: 'Not as described', changed_mind: 'Changed my mind' };

async function load(silent = false) {
  if (!isAuthenticated.value) return;
  try {
    ret.value = (await ecommerceApi.get(`/returns/${props.returnId}`)).data;
    status.value = 'ready';
  } catch (e) {
    if (silent && status.value === 'ready') return;
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  }
}
async function act(path, body = {}, done = '') {
  busy.value = true;
  try {
    ret.value = (await ecommerceApi.post(`/returns/${props.returnId}/${path}`, body)).data;
    confirmCancel.value = false;
    appealing.value = false;
    if (done) notify(done, 'success');
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    busy.value = false;
  }
}
usePolling(() => load(true), 30);
onMounted(() => load());
</script>

<template>
  <EcommerceCustomerLayout title="Return" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders">
    <Head title="Return" />
    <div class="container py-3 py-lg-4" style="max-width: 760px">
      <nav class="small mb-2"><Link href="/ecommerce/returns" class="text-decoration-none"><i class="ri-arrow-left-s-line"></i> My returns</Link></nav>
      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to see this return."><button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button></EcEmpty>
      <div v-else-if="status === 'loading'" class="text-center text-muted py-5">Loading…</div>
      <EcEmpty v-else-if="status === 'notfound'" icon="ri-file-search-line" title="Return not found" message="We couldn't find this return on your account."><Link href="/ecommerce/returns" class="btn btn-primary rounded-pill px-4">My returns</Link></EcEmpty>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button></div>

      <template v-else-if="ret">
        <section class="ec-card p-3 mb-3">
          <div class="d-flex justify-content-between align-items-start gap-2"><div><h1 class="h5 fw-bold mb-0">{{ ret.return_no }}</h1><div class="small text-muted">Package {{ ret.sub_order_no }} · requested {{ shortDate(ret.created_at, true) }}</div></div><EcStatusChip :status="ret.status" :label="ret.status_label" /></div>
          <ol v-if="!ended" class="ec-steps" aria-label="Progress"><li v-for="([k, label], i) in STEPS" :key="k" :class="{ done: i <= index, now: i === index }"><span></span>{{ label }}</li></ol>
          <div v-if="ret.status === 'requested' && ret.answer_by" class="small text-muted mt-2">The seller answers by {{ shortDate(ret.answer_by, true) }}.</div>
          <div v-if="ret.status === 'rejected'" class="alert alert-warning mt-3 mb-0">The seller declined this return<span v-if="ret.reject_reason">: {{ ret.reject_reason }}</span><div v-if="ret.can_appeal" class="small mt-1">You can ask us to look again until {{ shortDate(ret.appeal_until) }}.</div></div>
          <div v-if="ret.status === 'disputed'" class="alert alert-info mt-3 mb-0">Our support team is looking at this return.</div>
          <div v-if="ret.status === 'admin_rejected'" class="alert alert-warning mt-3 mb-0">After review, this return was not approved<span v-if="ret.reject_reason">: {{ ret.reject_reason }}</span></div>
          <div v-if="ret.waiting_since && ['approved', 'pickup_scheduled'].includes(ret.status)" class="small text-warning-emphasis mt-2">We're still finding a courier for the pickup.</div>
          <div v-if="ret.pickup_code" class="ec-code"><span>Pickup code</span><strong>{{ ret.pickup_code }}</strong><small>Give this code to the courier who collects the items<span v-if="ret.driver_name"> ({{ ret.driver_name }})</span></small></div>
        </section>

        <section class="ec-card p-3 mb-3">
          <h2 class="h6 fw-bold">Items</h2>
          <div v-for="l in ret.items" :key="l.item_id" class="d-flex align-items-center gap-2 py-2 border-top"><span class="ec-ri__img"><EcImage :src="l.image_url" :alt="l.name" /></span><span class="flex-grow-1"><strong class="d-block">{{ l.name }}</strong><small class="text-muted">{{ l.label }} <template v-if="l.label">· </template>Qty {{ l.quantity }}</small></span><strong>{{ m(l.line_amount) }}</strong></div>
          <div class="small mt-2"><strong>Reason:</strong> {{ REASONS[ret.reason_code] || ret.reason_code }}<span v-if="ret.reason_note"> · {{ ret.reason_note }}</span></div>
          <div v-if="ret.photos?.length" class="d-flex gap-2 flex-wrap mt-2"><a v-for="(p, i) in ret.photos" :key="i" :href="p" target="_blank" rel="noopener" class="ec-ri__img"><EcImage :src="p" alt="Photo you sent" /></a></div>
        </section>

        <section class="ec-card p-3 mb-3">
          <h2 class="h6 fw-bold">Refund</h2>
          <dl class="ec-q">
            <dt>Items</dt><dd>{{ m(ret.refund.items) }}</dd>
            <template v-if="Number(ret.refund.tax) > 0"><dt>Taxes</dt><dd>{{ m(ret.refund.tax) }}</dd></template>
            <template v-if="Number(ret.refund.handling) > 0"><dt>Handling</dt><dd>{{ m(ret.refund.handling) }}</dd></template>
            <template v-if="Number(ret.refund.shipping) > 0"><dt>Delivery</dt><dd>{{ m(ret.refund.shipping) }}</dd></template>
            <template v-if="Number(ret.refund.return_shipping_charge) > 0"><dt>Pickup charge</dt><dd class="text-danger">-{{ m(ret.refund.return_shipping_charge) }}</dd></template>
            <dt class="fw-bold">{{ ret.refund.paid ? 'Refunded to your wallet' : 'You get back' }}</dt><dd class="fw-bold text-success">{{ m(ret.refund.total) }}</dd>
          </dl>
          <div v-if="ret.refunded_at" class="small text-muted">Refunded {{ shortDate(ret.refunded_at, true) }}</div>
        </section>

        <div class="d-flex flex-wrap gap-2">
          <template v-if="ret.can_cancel">
            <button v-if="!confirmCancel" type="button" class="btn btn-outline-danger rounded-pill" @click="confirmCancel = true">Cancel return</button>
            <span v-else class="d-inline-flex gap-2 align-items-center"><span class="small fw-semibold">Cancel this return?</span><button type="button" class="btn btn-sm btn-danger rounded-pill" :disabled="busy" @click="act('cancel', {}, 'Return cancelled')">Yes, cancel</button><button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="confirmCancel = false">Keep it</button></span>
          </template>
          <button v-if="ret.can_appeal && !appealing" type="button" class="btn btn-outline-primary rounded-pill" @click="appealing = true">Ask for a review</button>
          <Link :href="`/ecommerce/orders/${ret.order_id}`" class="btn btn-outline-secondary rounded-pill">View order</Link>
        </div>
        <div v-if="appealing" class="ec-card p-3 mt-3">
          <label class="form-label small" for="appeal">Why should we look again?</label>
          <textarea id="appeal" v-model="appealNote" class="form-control mb-2" rows="3" maxlength="1000"></textarea>
          <div class="d-flex gap-2"><button type="button" class="btn btn-primary rounded-pill" :disabled="busy" @click="act('appeal', { note: appealNote || null }, 'Sent to our support team')">Send</button><button type="button" class="btn btn-outline-secondary rounded-pill" @click="appealing = false">Cancel</button></div>
        </div>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-steps { list-style: none; display: flex; padding: 1rem 0 0; margin: 0; }
.ec-steps li { flex: 1; text-align: center; font-size: 0.7rem; color: var(--ec-text-muted); position: relative; }
.ec-steps li span { display: block; width: 14px; height: 14px; border-radius: 50%; margin: 0 auto 0.3rem; background: #d6d9e3; position: relative; z-index: 1; }
.ec-steps li::before { content: ''; position: absolute; top: 6px; inset-inline-start: -50%; width: 100%; height: 2px; background: #d6d9e3; }
.ec-steps li:first-child::before { display: none; }
.ec-steps li.done span, .ec-steps li.done::before { background: var(--ec-primary); }
.ec-steps li.now { color: var(--ec-text); font-weight: 700; }
.ec-code { background: var(--ec-primary-soft); border-radius: var(--ec-radius-sm); padding: 0.6rem 0.9rem; display: grid; margin-top: 1rem; }
.ec-code strong { font-size: 1.5rem; letter-spacing: 6px; color: var(--ec-primary-dark); }
.ec-ri__img { display: block; flex: 0 0 52px; width: 52px; height: 52px; border-radius: 10px; overflow: hidden; }
.ec-q { display: grid; grid-template-columns: 1fr auto; gap: 0.3rem 1rem; margin-bottom: 0.4rem; }
.ec-q dt { font-weight: 500; color: var(--ec-text-muted); } .ec-q dd { margin: 0; text-align: end; }
</style>
