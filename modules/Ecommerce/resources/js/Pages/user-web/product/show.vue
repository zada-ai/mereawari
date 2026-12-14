<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcGallery from '../../../Components/ec/EcGallery.vue';
import EcOptionSelector from '../../../Components/ec/EcOptionSelector.vue';
import EcDeliveryCard from '../../../Components/ec/EcDeliveryCard.vue';
import EcReviews from '../../../Components/ec/EcReviews.vue';
import EcPrice from '../../../Components/ec/EcPrice.vue';
import EcRating from '../../../Components/ec/EcRating.vue';
import EcWishlistHeart from '../../../Components/ec/EcWishlistHeart.vue';
import EcProductRail from '../../../Components/ec/EcProductRail.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcSkeleton from '../../../Components/ec/EcSkeleton.vue';
import { galleryImages } from '../../../lib/gallery.js';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';
import { LOW_STOCK_THRESHOLD } from '../../../lib/format.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, productId: { type: Number, required: true } });
const { hasLocation, location, addToCart, notify, requestLocation } = useEcommerceShell();

const status = ref('loading'); // loading | ready | notfound | error
const error = ref('');
const product = ref(null);
const related = ref([]);
const delivery = ref(null);
const deliveryLoading = ref(false);
const selection = reactive([]);
const quantity = ref(1);
const adding = ref(false);
let deliveryTimer = null;
let deliverySeq = 0;

// ---- variant resolution (same rules as the app's product cubit)
const variant = computed(() => {
  const p = product.value;
  if (!p || !p.variants.length) return null;
  if (!p.options.length) return p.variants[0];
  if (selection.some((s) => !s)) return null;

  return p.variants.find((v) => v.options.length === selection.length && v.options.every((o, i) => o === selection[i])) || null;
});
const allChosen = computed(() => !product.value?.options.length || selection.every(Boolean));
const unavailableCombo = computed(() => allChosen.value && product.value?.options.length && !variant.value);
const maxQuantity = computed(() => Math.min(variant.value?.available_qty ?? 0, 99));
const canAdd = computed(() => Boolean(variant.value?.in_stock) && quantity.value >= 1 && quantity.value <= maxQuantity.value);

function isAvailable(index, value) {
  return (product.value?.variants || []).some((v) => {
    if (!v.in_stock || v.options.length <= index || v.options[index] !== value) return false;

    return selection.every((chosen, i) => i === index || !chosen || (v.options.length > i && v.options[i] === chosen));
  });
}

function select(index, value) {
  selection[index] = value;
  quantity.value = 1;
}

const gallery = computed(() => {
  const p = product.value;
  if (!p) return [];
  const urls = galleryImages(p, selection, variant.value).map((i) => i.url);

  return urls.length ? urls : p.image_url ? [p.image_url] : [];
});

const shownPrice = computed(() => variant.value ?? null);
const discount = computed(() => {
  const v = variant.value;
  if (v?.compare_at_price && v.compare_at_price > v.price) return Math.round(((v.compare_at_price - v.price) / v.compare_at_price) * 100);

  return 0;
});
const stockLine = computed(() => {
  const v = variant.value;
  if (!v) return null;
  if (!v.in_stock) return { text: 'Sold out', tone: 'danger' };
  if (v.available_qty <= LOW_STOCK_THRESHOLD) return { text: `Only ${v.available_qty} left`, tone: 'warn' };

  return { text: 'In stock', tone: 'ok' };
});
const crumbs = computed(() => product.value?.category?.path || []);
const returnPolicy = computed(() => product.value?.return_policy || null);

async function load() {
  status.value = 'loading';
  try {
    const { data } = await ecommerceApi.get(`/products/${props.productId}`);
    product.value = data;
    selection.splice(0, selection.length, ...data.options.map((o) => (o.values.length === 1 ? o.values[0] : null)));
    status.value = 'ready';
    ecommerceApi.get(`/products/${props.productId}/related`, { limit: 8 }).then(({ data: rows }) => (related.value = rows || [])).catch(() => {});
    loadDelivery();
  } catch (e) {
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  }
}

function loadDelivery() {
  clearTimeout(deliveryTimer);
  if (!hasLocation.value || !product.value) return;
  deliveryTimer = setTimeout(async () => {
    const mine = ++deliverySeq;
    deliveryLoading.value = true;
    try {
      const { data } = await ecommerceApi.get(`/products/${props.productId}/delivery`, { variant_id: variant.value?.id, quantity: quantity.value });
      if (mine === deliverySeq) delivery.value = data;
    } catch {
      if (mine === deliverySeq) delivery.value = null;
    } finally {
      if (mine === deliverySeq) deliveryLoading.value = false;
    }
  }, 250);
}

async function add() {
  if (!canAdd.value || adding.value) return;
  adding.value = true;
  const cart = await addToCart(variant.value.id, quantity.value);
  adding.value = false;
  if (cart) notify('Added to cart', 'success', { href: '/ecommerce/cart', label: 'View cart' });
}

watch([() => variant.value?.id, quantity], loadDelivery);
// A new location can change what is sold here, so the whole product is read again.
watch(() => location.value?.lat, () => hasLocation.value && load());
onMounted(() => { if (hasLocation.value || props.savedLocation?.lat) load(); });
onBeforeUnmount(() => clearTimeout(deliveryTimer));
</script>

<template>
  <EcommerceCustomerLayout :title="product?.name || 'Product'" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="" require-location>
    <Head :title="product?.name || 'Product'" />

    <div class="container py-3 py-lg-4 ec-pdp">
      <EcSkeleton v-if="status === 'loading'" variant="block" />

      <EcEmpty v-else-if="status === 'notfound'" icon="ri-map-pin-line" title="Not available at your location" message="This product isn't sold to your delivery area, or it is no longer listed.">
        <div class="d-flex gap-2 justify-content-center"><button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLocation">Change location</button><Link href="/ecommerce" class="btn btn-outline-primary rounded-pill px-4">Keep shopping</Link></div>
      </EcEmpty>

      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>

      <template v-else-if="product">
        <nav v-if="crumbs.length" class="ec-pdp__crumbs" aria-label="Breadcrumb"><Link href="/ecommerce">Home</Link><template v-for="(c, i) in crumbs" :key="c"> <i class="ri-arrow-right-s-line"></i> <span :class="{ 'fw-bold': i === crumbs.length - 1 }">{{ c }}</span></template></nav>

        <div class="ec-pdp__grid">
          <div>
            <EcGallery :urls="gallery" :alt="product.name">
              <template #overlay>
                <span v-if="discount > 0" class="ec-pdp__badge">{{ discount }}% OFF</span>
                <span class="ec-pdp__heart"><EcWishlistHeart :product-id="product.id" :size="40" /></span>
              </template>
            </EcGallery>
          </div>

          <div class="ec-pdp__info">
            <div v-if="product.brand" class="ec-pdp__brand">{{ product.brand.name }}</div>
            <h1 class="ec-pdp__title">{{ product.name }}</h1>
            <EcRating :rating="product.rating" :count="product.rating_count" />

            <div class="ec-pdp__price">
              <EcPrice v-if="shownPrice" :price="shownPrice.price" :compare-at="shownPrice.compare_at_price" :discount-percent="discount" large />
              <EcPrice v-else :price="product.price_min ?? 0" :max-price="product.price_max" large />
            </div>
            <div v-if="stockLine" class="ec-pdp__stock" :class="`is-${stockLine.tone}`">{{ stockLine.text }}</div>

            <EcOptionSelector v-if="product.options.length" :options="product.options" :selection="selection" :is-available="isAvailable" class="my-3" @select="select" />
            <p v-if="unavailableCombo" class="text-danger small fw-bold">That combination isn't available. Pick another option.</p>
            <p v-else-if="!allChosen" class="text-muted small">Choose {{ product.options.filter((o, i) => !selection[i]).map((o) => o.name).join(', ') }} to continue.</p>

            <div class="ec-pdp__buy">
              <div class="ec-qty" role="group" aria-label="Quantity">
                <button type="button" :disabled="quantity <= 1" aria-label="Decrease quantity" @click="quantity--"><i class="ri-subtract-line"></i></button>
                <span aria-live="polite">{{ quantity }}</span>
                <button type="button" :disabled="!variant || quantity >= maxQuantity" aria-label="Increase quantity" @click="quantity++"><i class="ri-add-line"></i></button>
              </div>
              <button type="button" class="btn btn-primary btn-lg flex-grow-1 rounded-pill" :disabled="!canAdd || adding" @click="add"><i class="ri-shopping-cart-2-line me-1"></i>{{ variant && !variant.in_stock ? 'Sold out' : adding ? 'Adding…' : 'Add to cart' }}</button>
            </div>
            <p v-if="variant && quantity >= maxQuantity && maxQuantity > 0" class="text-muted small mt-1 mb-0">That's all we have in stock.</p>

            <ul class="ec-pdp__trust"><li><i class="ri-shield-check-line"></i> Genuine products</li><li><i class="ri-arrow-go-back-line"></i> {{ returnPolicy?.returnable ? `${returnPolicy.window_days}-day returns` : 'No returns' }}</li><li><i class="ri-lock-2-line"></i> Secure payments</li></ul>

            <p v-if="product.seller.offer" class="ec-pdp__offer"><i class="ri-coupon-3-line"></i> {{ product.seller.offer.text }} <small class="text-muted">· code {{ product.seller.offer.code }}</small></p>

            <EcDeliveryCard class="mt-3" :delivery="delivery" :loading="deliveryLoading" :has-location="hasLocation" :address="location?.address" :seller="product.seller" :return-policy="returnPolicy" @change-location="requestLocation" />
          </div>
        </div>

        <div class="ec-pdp__lower">
          <section v-if="product.description || product.specs.length" class="ec-card">
            <h2 class="h6 fw-bold">About this product</h2>
            <p v-if="product.description" class="ec-pdp__desc">{{ product.description }}</p>
            <dl v-if="product.specs.length" class="ec-pdp__specs"><template v-for="s in product.specs" :key="s.name"><dt>{{ s.name }}</dt><dd>{{ s.value }}</dd></template></dl>
          </section>

          <Link :href="`/ecommerce/sellers/${product.seller.id}`" class="ec-card ec-pdp__seller">
            <span class="ec-pdp__seller-logo"><img v-if="product.seller.logo_url" :src="product.seller.logo_url" alt="" /><i v-else class="ri-store-2-line"></i></span>
            <span class="flex-grow-1"><strong>{{ product.seller.name }}</strong><br /><small class="text-muted">{{ product.seller.city }}</small></span>
            <EcRating :rating="product.seller.rating" :count="product.seller.rating_count" />
            <i class="ri-arrow-right-s-line"></i>
          </Link>

          <EcReviews :product-id="product.id" />
        </div>

        <EcProductRail class="mt-4" title="You may also like" :products="related" />
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-pdp__crumbs { font-size: 0.82rem; color: var(--ec-text-muted); margin-bottom: 0.75rem; }
.ec-pdp__crumbs a { text-decoration: none; }
.ec-pdp__grid { display: grid; gap: 1.5rem; }
@media (min-width: 992px) { .ec-pdp__grid { grid-template-columns: minmax(0, 5fr) minmax(0, 6fr); gap: 2.5rem; } }
.ec-pdp__badge { position: absolute; inset-inline-start: 0.75rem; top: 0.75rem; background: var(--ec-sale); color: #fff; font-weight: 800; font-size: 0.78rem; padding: 0.2rem 0.6rem; border-radius: 999px; }
.ec-pdp__heart { position: absolute; inset-inline-end: 0.75rem; top: 0.75rem; }
.ec-pdp__brand { color: var(--ec-text-muted); font-weight: 800; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.4px; }
.ec-pdp__title { font-size: 1.45rem; font-weight: 800; margin: 0.2rem 0 0.5rem; }
.ec-pdp__price { margin: 0.75rem 0 0.25rem; }
.ec-pdp__stock { font-weight: 700; font-size: 0.88rem; }
.is-ok { color: var(--ec-success); } .is-warn { color: var(--ec-warning); } .is-danger { color: var(--ec-danger); }
.ec-pdp__buy { display: flex; gap: 0.75rem; align-items: center; margin-top: 1rem; }
.ec-qty { display: inline-flex; align-items: center; border: 1.5px solid var(--ec-border); border-radius: 999px; background: #fff; }
.ec-qty button { width: 40px; height: 44px; border: 0; background: none; font-size: 1.1rem; cursor: pointer; }
.ec-qty button:disabled { opacity: 0.35; cursor: default; }
.ec-qty span { min-width: 2rem; text-align: center; font-weight: 800; }
.ec-pdp__trust { display: flex; flex-wrap: wrap; gap: 1rem; list-style: none; padding: 0; margin: 1rem 0 0; font-size: 0.82rem; font-weight: 600; color: var(--ec-text-muted); }
.ec-pdp__trust i { color: var(--ec-primary); }
.ec-pdp__offer { margin: 0.9rem 0 0; background: var(--ec-deal-soft); color: var(--ec-deal); font-weight: 700; padding: 0.5rem 0.8rem; border-radius: 10px; font-size: 0.88rem; }
.ec-pdp__lower { display: grid; gap: 1rem; margin-top: 1.5rem; }
.ec-pdp__desc { white-space: pre-line; }
.ec-pdp__specs { display: grid; grid-template-columns: minmax(110px, 1fr) 2fr; gap: 0.35rem 1rem; margin: 0; font-size: 0.9rem; }
.ec-pdp__specs dt { color: var(--ec-text-muted); font-weight: 600; } .ec-pdp__specs dd { margin: 0; }
.ec-pdp__seller { display: flex; align-items: center; gap: 0.9rem; text-decoration: none; color: var(--ec-text); }
.ec-pdp__seller-logo { width: 48px; height: 48px; border-radius: 12px; overflow: hidden; background: var(--ec-primary-soft); display: inline-flex; align-items: center; justify-content: center; color: var(--ec-primary); font-size: 1.4rem; }
.ec-pdp__seller-logo img { width: 100%; height: 100%; object-fit: cover; }
@media (max-width: 767.98px) { .ec-pdp__buy { position: sticky; bottom: 4.4rem; background: var(--ec-surface); padding: 0.6rem; border-radius: 999px; box-shadow: var(--ec-shadow-lg); z-index: 15; } }
</style>
