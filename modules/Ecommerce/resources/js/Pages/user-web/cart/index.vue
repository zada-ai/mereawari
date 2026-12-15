<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcCartGroup from '../../../Components/ec/EcCartGroup.vue';
import EcCartCoupons from '../../../Components/ec/EcCartCoupons.vue';
import EcProductRail from '../../../Components/ec/EcProductRail.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money } from '../../../lib/format.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String });
const { hasLocation, isAuthenticated, requestLogin, cartItemCount, notify } = useEcommerceShell();

const cart = ref(null);
const offers = ref({ offers: [], applied: null });
const related = ref([]);
const wished = ref([]);
const wishTotal = ref(0);
const status = ref('loading'); // loading | ready | error
const error = ref('');
const busyIds = ref([]);
const working = ref(false);
const promoBusy = ref(false);
const promoError = ref('');
const confirmClear = ref(false);

const groups = computed(() => cart.value?.groups || []);
const isEmpty = computed(() => !groups.value.length);
const hasPriceChanges = computed(() => groups.value.some((g) => g.items.some((l) => l.price_changed)));
const discount = computed(() => Number(offers.value?.applied?.discount || 0));
const total = computed(() => Math.max(0, Number(cart.value?.payable_items_total || 0) - discount.value));
const savings = computed(() => cart.value?.savings || { mrp_total: 0, discount_total: 0 });
const saved = computed(() => Number(savings.value.discount_total || 0) + discount.value);
const free = computed(() => cart.value?.free_delivery || null);
const ready = computed(() => Boolean(cart.value?.checkout_ready));

function adopt(data) {
  cart.value = data;
  cartItemCount.value = Number(data?.item_count || 0);
}

async function load(silent = false) {
  if (!isAuthenticated.value) return;
  if (!silent) status.value = 'loading';
  try {
    const { data } = await ecommerceApi.get('/cart');
    adopt(data);
    status.value = 'ready';
    error.value = '';
    loadExtras();
  } catch (e) {
    if (silent && status.value === 'ready') return;
    error.value = e.message;
    status.value = 'error';
  }
}

// Coupons, "related" and the wishlist rail are extras: the cart works without them, so a failure leaves them empty.
async function loadExtras() {
  await Promise.allSettled([
    ecommerceApi.get('/cart/offers').then(({ data }) => (offers.value = data || { offers: [], applied: null })).catch(() => (offers.value = { offers: [], applied: null })),
    ecommerceApi.get('/cart/related').then(({ data }) => (related.value = data || [])).catch(() => (related.value = [])),
    ecommerceApi.get('/wishlist', { page: 1 }).then(({ data, meta }) => { wished.value = (data || []).slice(0, 8); wishTotal.value = Number(meta?.total || 0); }).catch(() => (wished.value = [])),
  ]);
}

async function reloadOffers() {
  try {
    offers.value = (await ecommerceApi.get('/cart/offers')).data || { offers: [], applied: null };
  } catch {
    offers.value = { offers: [], applied: null };
  }
}

async function change(line, call) {
  if (busyIds.value.includes(line.id)) return;
  busyIds.value = [...busyIds.value, line.id];
  try {
    adopt((await call()).data);
    reloadOffers();
  } catch (e) {
    if (e.unauthenticated) requestLogin(); else notify(e.message, 'error');
    // A refusal usually means the cart moved on (stock changed): show the real state.
    await load(true);
  } finally {
    busyIds.value = busyIds.value.filter((id) => id !== line.id);
  }
}
const setQuantity = (line, quantity) => change(line, () => ecommerceApi.patch(`/cart/items/${line.id}`, { quantity }));
const removeLine = (line) => change(line, () => ecommerceApi.delete(`/cart/items/${line.id}`));

async function acceptPrices() {
  working.value = true;
  try {
    adopt((await ecommerceApi.post('/cart/refresh-prices', {})).data);
    reloadOffers();
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    working.value = false;
  }
}

async function clearCart() {
  confirmClear.value = false;
  working.value = true;
  try {
    adopt((await ecommerceApi.post('/cart/clear', {})).data);
    offers.value = { offers: [], applied: null };
    related.value = [];
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    working.value = false;
  }
}

async function applyPromo(code) {
  promoBusy.value = true;
  promoError.value = '';
  try {
    offers.value = (await ecommerceApi.post('/cart/promo', { code })).data;
    notify(`${offers.value.applied?.code || code} applied`, 'success');
  } catch (e) {
    promoError.value = e.message;
  } finally {
    promoBusy.value = false;
  }
}

async function removePromo() {
  promoBusy.value = true;
  promoError.value = '';
  try {
    offers.value = (await ecommerceApi.delete('/cart/promo')).data;
  } catch (e) {
    promoError.value = e.message;
  } finally {
    promoBusy.value = false;
  }
}

// Something added from a rail below (quick add) changes the cart: show it.
watch(cartItemCount, (n) => { if (status.value === 'ready' && n !== Number(cart.value?.item_count || 0)) load(true); });
watch([hasLocation, isAuthenticated], () => load());
onMounted(() => load());

function viewBill() {
  document.getElementById('ec-cart-bill')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
}
</script>

<template>
  <EcommerceCustomerLayout title="Your Cart" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" require-location focused>
    <Head title="Your Cart" />
    <div class="container py-3 py-lg-4 ec-cart">
      <div class="ec-page-hero d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h1 class="ec-page-hero__title mb-0">Your Cart <small v-if="cart?.item_count" class="text-muted fs-6">({{ cart.item_count }} {{ cart.item_count === 1 ? 'item' : 'items' }}, {{ groups.length }} {{ groups.length === 1 ? 'seller' : 'sellers' }})</small></h1>
        <template v-if="!isEmpty && isAuthenticated">
          <button v-if="!confirmClear" type="button" class="btn btn-outline-danger rounded-pill px-3" :disabled="working" @click="confirmClear = true"><i class="ri-delete-bin-line"></i> Clear cart</button>
          <span v-else class="d-inline-flex align-items-center gap-2">
            <span class="small fw-semibold">Remove everything from your cart?</span>
            <button type="button" class="btn btn-sm btn-danger rounded-pill" @click="clearCart">Clear cart</button>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="confirmClear = false">Cancel</button>
          </span>
        </template>
      </div>

      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to see your cart and check out.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="status === 'error' && isEmpty" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button></div>
      <div v-else-if="status === 'loading' && isEmpty" class="text-center text-muted py-5">Loading your cart…</div>
      <EcEmpty v-else-if="isEmpty" icon="ri-shopping-bag-line" title="Your cart is empty" message="Browse the marketplace and add something you like.">
        <Link href="/ecommerce" class="btn btn-primary rounded-pill px-4">Start shopping</Link>
      </EcEmpty>

      <template v-else>
        <div v-if="free" class="ec-free" :class="{ 'ec-free--done': free.reached }" role="status">
          <i class="ri-truck-line"></i>
          <div class="flex-grow-1">
            <div class="fw-bold">{{ free.reached ? "You've unlocked Free Delivery" : `Add ${money(free.remaining, currency || '₹')} more from ${free.seller_name} for Free Delivery` }}</div>
            <div class="ec-free__bar"><span :style="{ width: `${Math.round((free.progress || 0) * 100)}%` }"></span></div>
          </div>
        </div>

        <div class="row g-4">
          <div class="col-lg-8">
            <div v-if="hasPriceChanges" class="ec-note ec-note--warn">
              <i class="ri-information-line"></i>
              <div class="flex-grow-1">Some prices changed since you added these items
                <div><button type="button" class="btn btn-sm btn-link p-0 fw-bold text-decoration-none" :disabled="working" @click="acceptPrices">Accept new prices</button></div>
              </div>
            </div>

            <EcCartGroup v-for="g in groups" :key="g.seller.id" :group="g" :busy-ids="busyIds" @quantity="setQuantity" @remove="removeLine" />

            <div v-if="groups.length > 1" class="ec-note ec-note--info" data-test="packages-notice">
              <i class="ri-truck-line"></i>
              <div><div class="fw-bold">Ships in {{ groups.length }} packages</div>
                <div class="small text-muted">Each seller sends its own package, so they may arrive on different days. You will see when each one arrives at checkout.</div></div>
            </div>

            <EcProductRail v-if="related.length" title="Related to Your Cart" :products="related">
              <template #extra><span class="small text-muted d-none d-md-inline">Frequently bought with items in your bag</span></template>
            </EcProductRail>
            <EcProductRail v-if="wished.length" :products="wished" href="/ecommerce/wishlist">
              <template #title>From Your Wishlist <small class="text-muted fw-normal">({{ wishTotal }} {{ wishTotal === 1 ? 'item' : 'items' }})</small></template>
            </EcProductRail>
          </div>

          <aside class="col-lg-4">
            <div class="ec-cart__side">
              <EcCartCoupons :offers="offers" :busy="promoBusy" :error="promoError" @apply="applyPromo" @remove="removePromo" />

              <div id="ec-cart-bill" class="ec-card ec-bill">
                <div class="d-flex justify-content-between mb-2"><h2 class="h6 fw-bold mb-0">Order Details</h2><span class="small text-muted">{{ cart.item_count }} Total {{ cart.item_count === 1 ? 'Item' : 'Items' }}</span></div>
                <div class="ec-bill__row"><span>Bag Total (MRP)</span><span>{{ money(savings.mrp_total, currency || '₹') }}</span></div>
                <div v-if="savings.discount_total > 0" class="ec-bill__row ec-bill__row--good"><span>Store Discount</span><span>-{{ money(savings.discount_total, currency || '₹') }}</span></div>
                <div v-if="discount > 0" class="ec-bill__row ec-bill__row--good"><span>Coupon ({{ offers.applied.code }})</span><span>-{{ money(discount, currency || '₹') }}</span></div>
                <div class="ec-bill__row"><span>Estimated Delivery</span><span :class="{ 'text-success fw-bold': free?.reached }">{{ free?.reached ? 'FREE' : 'At checkout' }}</span></div>
                <div class="ec-bill__row"><span>Taxes &amp; Fees</span><span>At checkout</span></div>
                <div class="ec-bill__total"><div><div class="fw-bold">Total Amount</div><div class="small text-muted">Delivery and taxes at checkout</div></div><strong>{{ money(total, currency || '₹') }}</strong></div>
                <div v-if="saved > 0" class="ec-bill__save"><i class="ri-sparkling-2-line"></i> Yay! You're saving {{ money(saved, currency || '₹') }} on this order</div>
              </div>

              <div class="d-none d-lg-block">
                <p v-if="!ready" class="small text-danger fw-semibold mb-2">Fix the items marked below to continue</p>
                <component :is="ready ? Link : 'button'" v-bind="ready ? { href: '/ecommerce/checkout' } : { type: 'button', disabled: true }" class="btn btn-primary btn-lg rounded-pill w-100">Checkout <i class="ri-arrow-right-line"></i></component>
              </div>

              <ul class="ec-trust list-unstyled">
                <li><i class="ri-shield-check-line"></i><strong>100% Genuine</strong><span>Products</span></li>
                <li><i class="ri-arrow-go-back-line"></i><strong>7 Days Easy</strong><span>Return Policy</span></li>
                <li><i class="ri-lock-line"></i><strong>Secure</strong><span>256-Bit SSL</span></li>
              </ul>
            </div>
          </aside>
        </div>

        <!-- Phones: sticky bar with the total, a way to the bill, and Checkout. -->
        <div class="ec-sticky d-lg-none">
          <p v-if="!ready" class="small text-danger fw-semibold mb-1">Fix the items marked below to continue</p>
          <div class="d-flex align-items-center gap-3">
            <div class="flex-grow-1"><div class="small text-muted text-uppercase">Total payable</div><strong class="fs-5">{{ money(total, currency || '₹') }}</strong>
              <button type="button" class="btn btn-link btn-sm p-0 ms-2 text-decoration-none" @click="viewBill">View bill details</button></div>
            <component :is="ready ? Link : 'button'" v-bind="ready ? { href: '/ecommerce/checkout' } : { type: 'button', disabled: true }" class="btn btn-primary rounded-pill px-4">Checkout</component>
          </div>
        </div>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-cart { padding-bottom: 6.5rem; }
@media (min-width: 992px) { .ec-cart { padding-bottom: 2rem; } .ec-cart__side { position: sticky; top: calc(var(--sf-header-h, 70px) + 1rem); } }
.ec-cart__side { display: grid; gap: 1rem; }
.ec-free { display: flex; gap: 0.8rem; align-items: center; background: var(--ec-primary-soft); border-radius: var(--ec-radius-md); padding: 0.8rem 1rem; margin-bottom: 1rem; color: var(--ec-primary-dark); font-size: 1.4rem; }
.ec-free > div { font-size: 0.95rem; }
.ec-free--done { background: var(--ec-deal-soft); color: var(--ec-deal); }
.ec-free__bar { height: 6px; background: rgba(80, 56, 237, 0.15); border-radius: 99px; margin-top: 0.4rem; overflow: hidden; }
.ec-free__bar span { display: block; height: 100%; background: currentColor; border-radius: 99px; transition: width 0.3s; }
.ec-note { display: flex; gap: 0.7rem; padding: 0.85rem 1rem; border-radius: var(--ec-radius-md); margin-bottom: 1rem; }
.ec-note--warn { background: var(--ec-warning-soft); color: #4a3200; }
.ec-note--warn > i { color: var(--ec-warning); font-size: 1.3rem; }
.ec-note--info { background: rgba(80, 56, 237, 0.08); }
.ec-note--info > i { color: var(--ec-primary); font-size: 1.3rem; }
.ec-bill { padding: 1rem 1.1rem; }
.ec-bill__row { display: flex; justify-content: space-between; padding: 0.3rem 0; color: var(--ec-text-muted); }
.ec-bill__row--good span:last-child { color: var(--ec-deal); font-weight: 700; }
.ec-bill__total { display: flex; justify-content: space-between; align-items: center; border-top: 1px dashed var(--ec-border); margin-top: 0.5rem; padding-top: 0.7rem; font-size: 1.15rem; }
.ec-bill__save { margin-top: 0.7rem; background: var(--ec-deal-soft); color: var(--ec-deal); font-weight: 700; font-size: 0.88rem; padding: 0.55rem 0.8rem; border-radius: var(--ec-radius-sm); }
.ec-trust { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem; margin: 0; text-align: center; font-size: 0.78rem; color: var(--ec-text-muted); }
.ec-trust li { display: grid; gap: 0.1rem; justify-items: center; }
.ec-trust i { font-size: 1.4rem; color: var(--ec-primary); }
.ec-trust strong { color: var(--ec-text); }
.ec-sticky { position: fixed; left: 0; right: 0; bottom: 0; z-index: 1040; background: var(--ec-surface); border-top: 1px solid var(--ec-border); box-shadow: 0 -6px 20px rgba(15, 23, 42, 0.08); padding: 0.7rem 1rem calc(0.7rem + env(safe-area-inset-bottom)); }
</style>
