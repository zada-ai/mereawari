<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcPhotoPicker from '../../../Components/ec/EcPhotoPicker.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money, shortDate } from '../../../lib/format.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String, subOrderId: Number });
const { isAuthenticated, requestLogin, notify } = useEcommerceShell();
const m = (v) => money(v, props.currency || '₹');

// Ask to return items from one delivered package. Which items qualify, the refund and who decides are all the server's:
// the page lists what the server says can be returned and previews the refund before anything is sent.
const options = ref(null);
const status = ref('loading'); // loading | ready | error | notfound
const error = ref('');
const picked = reactive({}); // item id -> quantity (0 = not returning)
const reason = ref('');
const note = ref('');
const photos = ref([]);
const quote = ref(null);
const quoteError = ref('');
const sending = ref(false);
const formError = ref('');
let clientToken = null;
let stale = 0;

const selected = computed(() => Object.entries(picked).filter(([, q]) => q > 0).map(([id, q]) => ({ item_id: Number(id), quantity: q })));
const reasonInfo = computed(() => options.value?.reasons.find((r) => r.code === reason.value));
const needsPhoto = computed(() => Boolean(reasonInfo.value?.needs_photo));
const anyReturnable = computed(() => options.value?.items.some((i) => i.returnable));

async function load() {
  if (!isAuthenticated.value) return;
  try {
    options.value = (await ecommerceApi.get(`/sub-orders/${props.subOrderId}/return-options`)).data;
    status.value = 'ready';
  } catch (e) {
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  }
}

async function refreshQuote() {
  quote.value = null;
  quoteError.value = '';
  if (!reason.value || !selected.value.length) return;
  const mine = ++stale;
  try {
    const { data } = await ecommerceApi.post(`/sub-orders/${props.subOrderId}/returns/quote`, { reason: reason.value, items: selected.value });
    if (mine === stale) quote.value = data;
  } catch (e) {
    if (mine === stale) quoteError.value = e.message;
  }
}
watch([reason, selected], refreshQuote, { deep: true });

function toggle(item) { picked[item.id] = picked[item.id] ? 0 : 1; }
function setQty(item, q) { picked[item.id] = Math.min(item.remaining, Math.max(1, q)); }

async function submit() {
  formError.value = '';
  if (!selected.value.length) { formError.value = 'Choose at least one item to return.'; return; }
  if (!reason.value) { formError.value = 'Choose a reason for the return.'; return; }
  if (needsPhoto.value && !photos.value.length) { formError.value = 'Add at least one photo of the problem.'; return; }
  sending.value = true;
  // One token per attempt: a repeat of the same request returns the same return instead of a second one.
  clientToken ||= (crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : String(Date.now()) + Math.random().toString(16).slice(2));
  const body = new FormData();
  body.append('reason', reason.value);
  selected.value.forEach((it, i) => { body.append(`items[${i}][item_id]`, it.item_id); body.append(`items[${i}][quantity]`, it.quantity); });
  if (note.value.trim()) body.append('note', note.value.trim());
  body.append('client_token', clientToken);
  photos.value.forEach((f) => body.append('photos[]', f, f.name));
  try {
    const { data } = await ecommerceApi.post(`/sub-orders/${props.subOrderId}/returns`, body);
    notify('Return requested', 'success');
    router.visit(`/ecommerce/returns/${data.id}`);
  } catch (e) {
    formError.value = e.message;
    sending.value = false;
  }
}

watch(isAuthenticated, (v) => v && load());
onMounted(load);
</script>

<template>
  <EcommerceCustomerLayout title="Return items" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders" focused>
    <Head title="Return items" />
    <div class="container py-3 py-lg-4" style="max-width: 760px">
      <nav class="small mb-2"><Link href="/ecommerce/orders" class="text-decoration-none"><i class="ri-arrow-left-s-line"></i> My orders</Link></nav>
      <div class="ec-page-hero"><h1 class="ec-page-hero__title">Return items</h1></div>

      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to request a return.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="status === 'loading'" class="text-center text-muted py-5">Loading…</div>
      <EcEmpty v-else-if="status === 'notfound'" icon="ri-file-search-line" title="Package not found" message="We couldn't find this package on your account."><Link href="/ecommerce/orders" class="btn btn-primary rounded-pill px-4">My orders</Link></EcEmpty>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>

      <template v-else-if="options">
        <EcEmpty v-if="!anyReturnable" icon="ri-arrow-go-back-line" title="Nothing can be returned" message="None of the items in this package can be returned right now.">
          <ul class="list-unstyled small text-muted"><li v-for="i in options.items" :key="i.id">{{ i.name }}: {{ i.not_returnable_reason }}</li></ul>
        </EcEmpty>
        <template v-else>
          <section class="ec-card p-3 mb-3">
            <h2 class="h6 fw-bold">1. Items from package {{ options.sub_order_no }}</h2>
            <div v-for="i in options.items" :key="i.id" class="ec-ri" :class="{ 'is-off': !i.returnable }">
              <input :id="`ri-${i.id}`" type="checkbox" class="form-check-input" :disabled="!i.returnable" :checked="picked[i.id] > 0" @change="toggle(i)" />
              <label :for="`ri-${i.id}`" class="ec-ri__img"><EcImage :src="i.image_url" :alt="i.name" /></label>
              <label :for="`ri-${i.id}`" class="flex-grow-1"><strong class="d-block">{{ i.name }}</strong><small class="text-muted">{{ i.label }} <template v-if="i.label">· </template>{{ m(i.unit_price) }}</small>
                <small v-if="i.returnable && i.deadline" class="d-block text-muted">Return until {{ shortDate(i.deadline) }}</small>
                <small v-if="!i.returnable" class="d-block text-danger">{{ i.not_returnable_reason }}</small></label>
              <div v-if="i.returnable && picked[i.id] > 0 && i.remaining > 1" class="ec-qty" role="group" aria-label="Quantity to return">
                <button type="button" aria-label="Fewer" :disabled="picked[i.id] <= 1" @click="setQty(i, picked[i.id] - 1)"><i class="ri-subtract-line"></i></button><span>{{ picked[i.id] }}</span><button type="button" aria-label="More" :disabled="picked[i.id] >= i.remaining" @click="setQty(i, picked[i.id] + 1)"><i class="ri-add-line"></i></button>
              </div>
            </div>
          </section>

          <section class="ec-card p-3 mb-3">
            <h2 class="h6 fw-bold">2. Why are you returning?</h2>
            <div class="d-grid gap-2">
              <label v-for="r in options.reasons" :key="r.code" class="ec-reason" :class="{ on: reason === r.code }"><input v-model="reason" type="radio" :value="r.code" class="form-check-input" /> {{ r.label }}</label>
            </div>
            <textarea v-model="note" class="form-control mt-3" rows="2" maxlength="1000" placeholder="Tell us more (optional)" aria-label="Note"></textarea>
            <div class="mt-3"><div class="small fw-semibold mb-1">Photos <span v-if="needsPhoto" class="text-danger">(required for this reason)</span><span v-else class="text-muted">(optional)</span></div><EcPhotoPicker v-model="photos" :max="4" /></div>
          </section>

          <section v-if="quote || quoteError" class="ec-card p-3 mb-3" data-test="return-quote">
            <h2 class="h6 fw-bold">3. Your refund</h2>
            <p v-if="quoteError" class="text-danger mb-0">{{ quoteError }}</p>
            <template v-else>
              <dl class="ec-q">
                <dt>Items</dt><dd>{{ m(quote.items_refund) }}</dd>
                <template v-if="Number(quote.tax_refund) > 0"><dt>Taxes</dt><dd>{{ m(quote.tax_refund) }}</dd></template>
                <template v-if="Number(quote.handling_refund) > 0"><dt>Handling</dt><dd>{{ m(quote.handling_refund) }}</dd></template>
                <template v-if="Number(quote.shipping_refund) > 0"><dt>Delivery</dt><dd>{{ m(quote.shipping_refund) }}</dd></template>
                <template v-if="Number(quote.return_shipping_charge) > 0"><dt>Pickup charge</dt><dd class="text-danger">-{{ m(quote.return_shipping_charge) }}</dd></template>
                <dt class="fw-bold">You get back</dt><dd class="fw-bold text-success">{{ m(quote.refund_amount) }}</dd>
              </dl>
              <p class="small text-muted mb-0">Refunds go to your wallet.
                <template v-if="quote.needs_support_review">Our support team will review this request.</template>
                <template v-else-if="quote.needs_seller_approval">The seller needs to approve this return first.</template></p>
            </template>
          </section>

          <div v-if="formError" class="alert alert-danger rounded-3 border-0" role="alert">{{ formError }}</div>
          <button type="button" class="btn btn-primary btn-lg rounded-pill w-100" :disabled="sending" @click="submit">{{ sending ? 'Sending…' : 'Request return' }}</button>
        </template>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-ri { display: flex; align-items: center; gap: 0.7rem; padding: 0.7rem 0; border-top: 1px solid var(--ec-border); }
.ec-ri.is-off { opacity: 0.65; }
.ec-ri__img { flex: 0 0 56px; height: 56px; border-radius: 10px; overflow: hidden; }
.ec-reason { display: flex; align-items: center; gap: 0.6rem; border: 1.5px solid var(--ec-border); border-radius: var(--ec-radius-md); padding: 0.6rem 0.85rem; cursor: pointer; }
.ec-reason.on { border-color: var(--ec-primary); background: var(--ec-primary-soft); }
.ec-q { display: grid; grid-template-columns: 1fr auto; gap: 0.3rem 1rem; margin-bottom: 0.7rem; }
.ec-q dt { font-weight: 500; color: var(--ec-text-muted); } .ec-q dd { margin: 0; text-align: end; }
.ec-qty { display: inline-flex; align-items: center; border: 1px solid var(--ec-border); border-radius: 999px; }
.ec-qty button { border: 0; background: transparent; width: 32px; height: 32px; color: var(--ec-primary); }
.ec-qty span { min-width: 26px; text-align: center; font-weight: 700; }
</style>
