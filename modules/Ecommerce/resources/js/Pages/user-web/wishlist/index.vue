<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcProductGrid from '../../../Components/ec/EcProductGrid.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcSkeleton from '../../../Components/ec/EcSkeleton.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object });
const { hasLocation, isAuthenticated, requestLogin, wishlistIds, notify, refreshCart, refreshWishlist } = useEcommerceShell();

const items = ref([]);
const total = ref(0);
const page = ref(1);
const hasMore = ref(false);
const loading = ref(false);
const error = ref('');
const moving = ref(false);
const skipped = ref([]);

const REASONS = {
  needs_choice: 'Pick a size or colour first',
  sold_out: 'Sold out',
  unavailable: 'No longer available here',
  refused: 'Could not be added',
};

// A heart tapped on a card removes the product from this list at once.
const visible = computed(() => items.value.filter((p) => wishlistIds.value.includes(p.id)));
const skippedById = computed(() => Object.fromEntries(skipped.value.map((s) => [s.product_id, s])));

async function load(more = false) {
  if (!isAuthenticated.value) return;
  loading.value = true;
  error.value = '';
  try {
    const { data, meta } = await ecommerceApi.get('/wishlist', { page: page.value });
    items.value = more ? [...items.value, ...data] : data;
    total.value = Number(meta.total || 0);
    hasMore.value = Boolean(meta.has_more);
  } catch (e) {
    error.value = e.message;
  } finally {
    loading.value = false;
  }
}

async function moveAll() {
  moving.value = true;
  try {
    const { data } = await ecommerceApi.post('/wishlist/move-to-cart', {});
    skipped.value = data?.skipped || [];
    await Promise.allSettled([refreshWishlist(), refreshCart()]);
    const n = (data?.moved || []).length;
    notify(n ? `${n} item${n === 1 ? '' : 's'} moved to your cart` : 'Nothing could be moved', n ? 'success' : 'error');
    page.value = 1;
    await load();
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    moving.value = false;
  }
}

watch([hasLocation, isAuthenticated], () => { page.value = 1; load(); });
onMounted(() => load());
</script>

<template>
  <EcommerceCustomerLayout title="Wishlist" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="wishlist" require-location>
    <Head title="Wishlist" />
    <div class="container py-3 py-lg-4">
      <div class="ec-page-hero d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h1 class="ec-page-hero__title mb-0">Wishlist <small v-if="visible.length" class="text-muted fs-6">({{ visible.length }})</small></h1>
        <button v-if="visible.length" type="button" class="btn btn-primary rounded-pill px-4" :disabled="moving" @click="moveAll">{{ moving ? 'Moving…' : 'Move all to cart' }}</button>
      </div>

      <EcEmpty v-if="!isAuthenticated" icon="ri-heart-line" title="Sign in to see your wishlist" message="Save products you like and find them here on any device.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button></div>
      <EcSkeleton v-else-if="loading && !items.length" :count="8" />
      <EcEmpty v-else-if="!visible.length" icon="ri-heart-line" title="Nothing saved yet" message="Tap the heart on any product to save it here.">
        <Link href="/ecommerce" class="btn btn-primary rounded-pill px-4">Start shopping</Link>
      </EcEmpty>
      <template v-else>
        <ul v-if="skipped.length" class="ec-skip list-unstyled">
          <li v-for="s in skipped" :key="s.product_id"><i class="ri-information-line"></i> {{ items.find((p) => p.id === s.product_id)?.name || 'An item' }}: {{ s.message || REASONS[s.reason] }}</li>
        </ul>
        <EcProductGrid :products="visible" />
        <div v-if="hasMore" class="text-center py-3"><button type="button" class="btn btn-outline-primary rounded-pill px-4" :disabled="loading" @click="page++; load(true)">Load more</button></div>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-skip { background: var(--ec-warning-soft); color: var(--ec-warning); border-radius: 12px; padding: 0.7rem 1rem; font-weight: 600; font-size: 0.88rem; margin-bottom: 1rem; display: grid; gap: 0.25rem; }
</style>
