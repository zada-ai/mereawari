<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money } from '../../../lib/format.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({
  moduleName: String,
  googleMapKey: String,
  savedLocation: Object,
  currency: String,
  walletBalance: { type: Number, default: null },
  profile: { type: Object, default: null },
});
const { hasLocation, location, isAuthenticated, requestLogin, requestLocation, refreshCart, notify } = useEcommerceShell();

const cur = computed(() => props.currency || '₹');
const m = (v) => money(v, cur.value);

// Checkout prices the cart for the saved delivery point, collects contact + payment and places the order exactly once.
// Nothing here computes money: the totals are the server's quote, and Place order sends the token of the quote shown.
const s = reactive({
  status: 'loading', // loading | ready | error
  quote: null,
  promos: [],
  gateways: [],
  method: 'cod',
  address: '',
  contactName: props.profile?.name || '',
  contactPhone: props.profile?.phone || '',
  placing: false,
  quoteChanged: false,
  errorCode: null,
  errorMessage: '',
  actionError: '',
  fieldError: null,
  promoCode: null, // null = whatever the cart has; '' = the customer took it off; text = trying this code
  promoError: '',
  promoInput: '',
});

let seq = 0;
let clientToken = null;
let tokenQuote = null;

const gatewaysAvailable = computed(() => s.gateways.some((g) => g.enabled && g.url));
const grand = computed(() => Number(s.quote?.totals?.grand_total || 0));
const walletUsable = computed(() => props.walletBalance !== null && props.walletBalance + 0.005 >= grand.value && grand.value > 0);
const codAvailable = computed(() => s.quote?.cod?.available !== false);
const promoApplied = computed(() => Boolean(s.quote?.promo?.applied));
const canPlace = computed(() => s.status === 'ready' && s.quote?.placeable && !s.placing);

function validMethod(wanted, quote, gateways, wallet) {
  const cod = quote?.cod?.available !== false;
  const total = Number(quote?.totals?.grand_total || 0);
  const walletOk = wallet !== null && wallet + 0.005 >= total && total > 0;
  if (wanted === 'wallet') return walletOk ? 'wallet' : 'cod';
  if (wanted === 'online') return gateways ? 'online' : 'cod';
  if (cod) return 'cod';
  if (walletOk) return 'wallet';

  return gateways ? 'online' : 'cod';
}

function adoptQuote(quote, gateways = gatewaysAvailable.value) {
  s.quote = quote;
  s.status = 'ready';
  s.errorCode = null;
  s.errorMessage = '';
  s.quoteChanged = false;
  if (quote?.promo && !quote.promo.applied) {
    s.promoError = quote.promo.error || '';
    s.promoCode = null;
  } else {
    s.promoError = '';
  }
  s.method = validMethod(s.method, quote, gateways, props.walletBalance);
}

const quoteParams = () => (s.promoCode === null ? {} : { promo_code: s.promoCode });

async function load(keepActionError = false) {
  const mine = ++seq;
  s.status = 'loading';
  s.errorCode = null;
  s.errorMessage = '';
  if (!keepActionError) s.actionError = '';
  if (!s.address) s.address = location.value?.address || props.savedLocation?.address || '';
  try {
    const [quote, promos, gateways] = await Promise.all([
      ecommerceApi.get('/checkout/quote', quoteParams()),
      ecommerceApi.get('/checkout/promos').then((r) => r.data || []).catch(() => []),
      ecommerceApi.get('/payment-gateways').then((r) => r.data || []).catch(() => []),
    ]);
    if (mine !== seq) return;
    s.promos = promos;
    s.gateways = gateways;
    adoptQuote(quote.data, gateways.some((g) => g.enabled && g.url));
  } catch (e) {
    if (mine !== seq) return;
    if (e.unauthenticated) requestLogin();
    s.status = 'error';
    s.errorCode = e.code;
    s.errorMessage = e.message;
  }
}

async function refreshQuote() {
  const mine = ++seq;
  try {
    const { data } = await ecommerceApi.get('/checkout/quote', quoteParams());
    if (mine !== seq) return;
    adoptQuote(data);
  } catch (e) {
    if (mine !== seq) return;
    s.status = 'error';
    s.errorCode = e.code;
    s.errorMessage = e.message;
  }
}

async function applyPromo(code) {
  const text = String(code || '').trim();
  if (!text || s.status !== 'ready') return;
  s.promoCode = text.toUpperCase();
  s.promoError = '';
  s.promoInput = '';
  await refreshQuote();
}

async function removePromo() {
  // The coupon may have come from the cart: take it off there too, and say "none" so the quote cannot fall back to it.
  s.promoCode = '';
  s.promoError = '';
  try { await ecommerceApi.delete('/cart/promo'); } catch { /* the quote below still goes without it */ }
  await refreshQuote();
}

function invalid() {
  if (!s.address.trim()) return 'address';
  if (s.contactPhone.trim().length < 6) return 'phone';
  if (s.method === 'cod' && !codAvailable.value) return 'codUnavailable';
  if (s.method === 'wallet' && !walletUsable.value) return 'walletTooLow';
  if (s.method === 'online' && !gatewaysAvailable.value) return 'onlineUnavailable';

  return null;
}
const FIELD_MESSAGES = {
  address: 'Set a delivery address first',
  phone: 'Enter a phone number we can reach you on',
  codUnavailable: 'Cash on delivery is not available for this order.',
  walletTooLow: 'Your wallet balance is too low for this order',
  onlineUnavailable: "Online payment isn't available right now",
};

// One client token per quote: a request whose outcome is unknown is repeated under the same token and the server hands
// back the order it already made; a new quote gets a new token so an old failed attempt can never be taken for it.
function tokenFor(quoteToken) {
  if (!clientToken || tokenQuote !== quoteToken) {
    clientToken = crypto.randomUUID ? crypto.randomUUID().replace(/-/g, '') : Array.from({ length: 32 }, () => Math.floor(Math.random() * 16).toString(16)).join('');
    tokenQuote = quoteToken;
  }

  return clientToken;
}

async function place() {
  if (!canPlace.value) return;
  const bad = invalid();
  if (bad) { s.fieldError = bad; return; }
  s.placing = true;
  s.actionError = '';
  s.fieldError = null;
  s.quoteChanged = false;
  const quoteToken = s.quote.quote_token;
  try {
    const { data: order } = await ecommerceApi.post('/checkout', {
      client_token: tokenFor(quoteToken),
      quote_token: quoteToken,
      payment_method: s.method,
      address: s.address.trim(),
      contact_name: s.contactName.trim(),
      contact_phone: s.contactPhone.trim(),
      promo_code: promoApplied.value ? s.quote.promo.code : null,
    });
    clientToken = null;
    tokenQuote = null;
    refreshCart().catch(() => {});
    // Online and still unpaid goes to the gateway; everything else is placed.
    router.visit(order.payment_due ? `/ecommerce/orders/${order.id}/pay` : `/ecommerce/orders/${order.id}/placed`);
  } catch (e) {
    onRefused(e);
  } finally {
    s.placing = false;
  }
}

function onRefused(e) {
  if (e.unauthenticated) { s.actionError = e.message; requestLogin(); return; }
  switch (e.code) {
    case 'quote_changed':
      // Nothing was created. Adopt the new prices and make the customer look at them before paying.
      if (e.quote) s.quote = e.quote;
      s.quoteChanged = true;
      s.actionError = e.message;
      break;
    case 'shipping_unavailable':
    case 'minimum_order':
      if (e.quote) s.quote = e.quote;
      s.actionError = e.message;
      break;
    case 'promo_invalid':
      if (e.quote) s.quote = e.quote;
      s.actionError = e.message;
      s.promoError = e.message;
      s.promoCode = null;
      break;
    case 'cart_empty':
    case 'cart_has_issues':
    case 'insufficient_stock':
      s.actionError = e.message;
      load(true);
      break;
    default:
      // No status = the request may or may not have reached the server: the token is kept so a retry is recognised.
      s.actionError = e.message;
  }
}

function arrival(iso) {
  if (!iso) return '';

  return new Date(iso).toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' });
}

// A new delivery point changes shipping and which sellers can deliver: price again.
watch(() => [location.value?.lat, location.value?.lng], () => {
  if (location.value?.address) s.address = location.value.address;
  if (s.status !== 'loading') refreshQuote();
});
watch(isAuthenticated, (v) => v && load());
onMounted(() => {
  if (!isAuthenticated.value) return;
  if (hasLocation.value || props.savedLocation?.lat) load(); else requestLocation();
});
</script>

<template>
  <EcommerceCustomerLayout title="Checkout" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" require-location focused>
    <Head title="Checkout" />
    <div class="container py-3 py-lg-4 ec-co">
      <div class="ec-page-hero"><h1 class="ec-page-hero__title">Checkout</h1></div>

      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to check out.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="s.status === 'loading' && !s.quote" class="text-center text-muted py-5">Pricing your cart…</div>
      <EcEmpty v-else-if="s.status === 'error' && ['cart_empty', 'cart_has_issues'].includes(s.errorCode)" icon="ri-shopping-bag-line" :title="s.errorCode === 'cart_empty' ? 'Your cart is empty' : 'Fix the items marked below to continue'" :message="s.errorCode === 'cart_has_issues' ? s.errorMessage : ''">
        <Link href="/ecommerce/cart" class="btn btn-primary rounded-pill px-4">Back to cart</Link>
      </EcEmpty>
      <div v-else-if="s.status === 'error' && !s.quote" class="alert alert-danger rounded-3 border-0 shadow-sm">
        {{ s.errorMessage }}
        <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button>
        <button type="button" class="btn btn-sm btn-outline-secondary ms-1" @click="requestLocation">Change location</button>
      </div>

      <div v-else-if="s.quote" class="row g-4">
        <div class="col-lg-7">
          <div v-if="s.actionError" class="alert alert-warning rounded-3 border-0 shadow-sm" role="alert">{{ s.actionError }}</div>
          <div v-if="s.quoteChanged" class="alert alert-info rounded-3 border-0 shadow-sm" role="alert" data-test="quote-changed">
            <strong>Prices changed</strong><br />Some prices or delivery costs changed. Your new total is {{ m(grand) }}. Check it, then place the order again.
            <button type="button" class="btn btn-sm btn-primary ms-2" @click="s.quoteChanged = false">Review</button>
          </div>

          <section class="ec-card ec-step">
            <h2 class="ec-step__title"><span>1</span> Deliver to</h2>
            <label class="form-label small text-muted" for="co-address">Delivery address</label>
            <textarea id="co-address" v-model="s.address" class="form-control" rows="2" maxlength="500" :class="{ 'is-invalid': s.fieldError === 'address' }" placeholder="House / flat, street, landmark"></textarea>
            <div v-if="s.fieldError === 'address'" class="invalid-feedback d-block">{{ FIELD_MESSAGES.address }}</div>
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill mt-2" @click="requestLocation"><i class="ri-map-pin-line"></i> Change location</button>
          </section>

          <section class="ec-card ec-step">
            <h2 class="ec-step__title"><span>2</span> Contact details</h2>
            <div class="row g-2">
              <div class="col-sm-6"><label class="form-label small text-muted" for="co-name">Name</label><input id="co-name" v-model="s.contactName" type="text" class="form-control" maxlength="120" autocomplete="name" /></div>
              <div class="col-sm-6"><label class="form-label small text-muted" for="co-phone">Phone number</label><input id="co-phone" v-model="s.contactPhone" type="tel" class="form-control" maxlength="32" autocomplete="tel" :class="{ 'is-invalid': s.fieldError === 'phone' }" /><div v-if="s.fieldError === 'phone'" class="invalid-feedback">{{ FIELD_MESSAGES.phone }}</div></div>
            </div>
          </section>

          <section class="ec-card ec-step">
            <h2 class="ec-step__title"><span>3</span> Payment method</h2>
            <div class="ec-pay" role="radiogroup" aria-label="Payment method">
              <label class="ec-pay__opt" :class="{ 'is-on': s.method === 'cod', 'is-off': !codAvailable }">
                <input v-model="s.method" type="radio" value="cod" :disabled="!codAvailable" @change="s.fieldError = null" />
                <i class="ri-hand-coin-line"></i>
                <span><strong>Cash on delivery</strong><small>{{ codAvailable ? 'Pay when your order arrives' : (s.quote.cod?.reason || 'Cash on delivery is not available for this order.') }}</small></span>
              </label>
              <label class="ec-pay__opt" :class="{ 'is-on': s.method === 'wallet', 'is-off': !walletUsable }">
                <input v-model="s.method" type="radio" value="wallet" :disabled="!walletUsable" @change="s.fieldError = null" />
                <i class="ri-wallet-3-line"></i>
                <span><strong>Wallet</strong><small>{{ walletBalance !== null ? `Balance ${m(walletBalance)}` : '' }}<template v-if="walletBalance !== null && !walletUsable"> · Your wallet balance is too low for this order</template></small></span>
              </label>
              <label class="ec-pay__opt" :class="{ 'is-on': s.method === 'online', 'is-off': !gatewaysAvailable }">
                <input v-model="s.method" type="radio" value="online" :disabled="!gatewaysAvailable" @change="s.fieldError = null" />
                <i class="ri-bank-card-line"></i>
                <span><strong>Pay online</strong><small>{{ gatewaysAvailable ? 'Card, UPI and more' : "Online payment isn't available right now" }}</small></span>
              </label>
            </div>
            <div v-if="s.fieldError && ['codUnavailable', 'walletTooLow', 'onlineUnavailable'].includes(s.fieldError)" class="text-danger small mt-2">{{ FIELD_MESSAGES[s.fieldError] }}</div>
          </section>

          <section class="ec-card ec-step">
            <h2 class="ec-step__title"><span>4</span> Promo code</h2>
            <div v-if="promoApplied" class="d-flex align-items-center justify-content-between ec-promo-ok">
              <span><i class="ri-checkbox-circle-fill"></i> {{ s.quote.promo.code }} applied - you save {{ m(s.quote.promo.discount) }}</span>
              <button type="button" class="btn btn-sm btn-outline-danger rounded-pill" @click="removePromo">Remove</button>
            </div>
            <form v-else class="d-flex gap-2" @submit.prevent="applyPromo(s.promoInput)">
              <input v-model="s.promoInput" type="text" class="form-control text-uppercase" placeholder="Enter a code" maxlength="50" autocomplete="off" aria-label="Promo code" />
              <button type="submit" class="btn btn-primary" :disabled="!s.promoInput.trim()">Apply</button>
            </form>
            <div v-if="s.promoError" class="text-danger small mt-2">{{ s.promoError }}</div>
            <div v-if="!promoApplied && s.promos.length" class="mt-3">
              <div class="small text-muted mb-1">Available codes</div>
              <ul class="list-unstyled d-grid gap-2 mb-0">
                <li v-for="p in s.promos" :key="p.code" class="ec-promo" :class="{ 'is-off': !p.eligible }">
                  <div class="flex-grow-1"><strong>{{ p.code }}</strong><span v-if="p.eligible && p.estimated_discount"> · Save {{ m(p.estimated_discount) }}</span><div class="small text-muted">{{ p.title || p.description }}</div><div v-if="!p.eligible && p.reason" class="small text-danger">{{ p.reason }}</div></div>
                  <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" :disabled="!p.eligible" @click="applyPromo(p.code)">Apply</button>
                </li>
              </ul>
            </div>
          </section>
        </div>

        <aside class="col-lg-5">
          <div class="ec-co__side">
            <section class="ec-card ec-step">
              <h2 class="ec-step__title"><span>5</span> Order summary</h2>
              <div v-if="s.quote.groups.length > 1" class="small text-muted mb-2">Ships in {{ s.quote.groups.length }} packages. Each seller sends its own package, so they may arrive on different days.</div>
              <div v-for="(g, i) in s.quote.groups" :key="g.seller.id" class="ec-pkg">
                <div class="d-flex justify-content-between align-items-baseline">
                  <strong>{{ s.quote.groups.length > 1 ? `Package ${i + 1} of ${s.quote.groups.length} · ` : '' }}{{ g.seller.name }}</strong>
                  <span v-if="g.estimated_delivery_at && !g.shipping_error" class="small text-success fw-semibold">Arriving by {{ arrival(g.estimated_delivery_at) }}</span>
                </div>
                <ul class="ec-pkg__items list-unstyled">
                  <li v-for="it in g.items" :key="it.line_id"><span class="ec-pkg__img"><EcImage :src="it.image_url" :alt="it.name" /></span><span class="flex-grow-1 text-truncate">{{ it.name }}<small v-if="it.label" class="text-muted"> · {{ it.label }}</small> × {{ it.quantity }}</span><span>{{ m(it.line_total) }}</span></li>
                </ul>
                <div v-if="g.shipping_error" class="text-danger small mb-1">{{ g.shipping_error.message }}</div>
                <div v-if="g.minimum_order_error" class="text-danger small mb-1">{{ g.minimum_order_error.message }}</div>
                <div class="ec-row"><span>Items</span><span>{{ m(g.items_total) }}</span></div>
                <div class="ec-row"><span>Delivery</span><span :class="{ 'text-success fw-bold': g.free_shipping_applied }">{{ g.shipping_error ? '-' : (g.free_shipping_applied || Number(g.shipping_fee) === 0 ? 'Free' : m(g.shipping_fee)) }}</span></div>
                <div v-if="Number(g.handling_fee) > 0" class="ec-row"><span>Handling</span><span>{{ m(g.handling_fee) }}</span></div>
                <div v-if="Number(g.platform_fee) > 0" class="ec-row"><span>Convenience fee</span><span>{{ m(g.platform_fee) }}</span></div>
                <div v-if="Number(g.tax_total) > 0" class="ec-row"><span>Taxes</span><span>{{ m(g.tax_total) }}</span></div>
                <div v-if="Number(g.discount_total) > 0" class="ec-row ec-row--good"><span>Promo discount</span><span>-{{ m(g.discount_total) }}</span></div>
              </div>
              <div class="ec-grand"><span>Total payable</span><strong>{{ m(grand) }}</strong></div>
              <p v-if="!s.quote.placeable" class="text-danger small mt-2 mb-0">One of the packages can't be delivered or is below the seller's minimum order. Fix it in your cart to continue.</p>
              <button type="button" class="btn btn-primary btn-lg rounded-pill w-100 mt-3 d-none d-lg-block" :disabled="!canPlace" @click="place">{{ s.placing ? 'Placing your order…' : 'Place order' }}</button>
            </section>
          </div>
        </aside>

        <div class="ec-sticky d-lg-none">
          <div class="d-flex align-items-center gap-3">
            <div class="flex-grow-1"><div class="small text-muted text-uppercase">Total payable</div><strong class="fs-5">{{ m(grand) }}</strong></div>
            <button type="button" class="btn btn-primary rounded-pill px-4" :disabled="!canPlace" @click="place">{{ s.placing ? 'Placing…' : 'Place order' }}</button>
          </div>
        </div>
      </div>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-co { padding-bottom: 6rem; }
@media (min-width: 992px) { .ec-co { padding-bottom: 2rem; } .ec-co__side { position: sticky; top: calc(var(--sf-header-h, 70px) + 1rem); } }
.ec-step { padding: 1rem 1.1rem; margin-bottom: 1rem; }
.ec-step__title { font-size: 1rem; font-weight: 800; display: flex; align-items: center; gap: 0.6rem; margin-bottom: 0.8rem; }
.ec-step__title span { width: 26px; height: 26px; border-radius: 50%; background: var(--ec-primary); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 0.8rem; }
.ec-pay { display: grid; gap: 0.6rem; }
.ec-pay__opt { display: flex; align-items: center; gap: 0.75rem; border: 1.5px solid var(--ec-border); border-radius: var(--ec-radius-md); padding: 0.75rem 0.9rem; cursor: pointer; }
.ec-pay__opt.is-on { border-color: var(--ec-primary); background: var(--ec-primary-soft); }
.ec-pay__opt.is-off { opacity: 0.6; cursor: not-allowed; }
.ec-pay__opt > i { font-size: 1.5rem; color: var(--ec-primary); }
.ec-pay__opt span { display: grid; }
.ec-pay__opt small { color: var(--ec-text-muted); }
.ec-promo-ok { background: var(--ec-deal-soft); color: var(--ec-deal); border-radius: var(--ec-radius-sm); padding: 0.55rem 0.8rem; font-weight: 700; }
.ec-promo { display: flex; align-items: center; gap: 0.6rem; border: 1px dashed var(--ec-primary); border-radius: var(--ec-radius-sm); padding: 0.6rem 0.8rem; }
.ec-promo.is-off { border-color: var(--ec-border); opacity: 0.8; }
.ec-pkg { border-top: 1px solid var(--ec-border); padding: 0.8rem 0; }
.ec-pkg:first-of-type { border-top: 0; }
.ec-pkg__items { margin: 0.5rem 0; display: grid; gap: 0.4rem; font-size: 0.88rem; }
.ec-pkg__items li { display: flex; align-items: center; gap: 0.5rem; }
.ec-pkg__img { flex: 0 0 34px; height: 34px; border-radius: 8px; overflow: hidden; }
.ec-row { display: flex; justify-content: space-between; color: var(--ec-text-muted); font-size: 0.9rem; padding: 0.1rem 0; }
.ec-row--good span:last-child { color: var(--ec-deal); font-weight: 700; }
.ec-grand { display: flex; justify-content: space-between; align-items: center; border-top: 1px dashed var(--ec-border); padding-top: 0.8rem; margin-top: 0.4rem; font-size: 1.2rem; }
.ec-sticky { position: fixed; left: 0; right: 0; bottom: 0; z-index: 1040; background: var(--ec-surface); border-top: 1px solid var(--ec-border); box-shadow: 0 -6px 20px rgba(15, 23, 42, 0.08); padding: 0.7rem 1rem calc(0.7rem + env(safe-area-inset-bottom)); }
</style>
