<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcListing from '../../../Components/ec/EcListing.vue';
import EcRating from '../../../Components/ec/EcRating.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcSkeleton from '../../../Components/ec/EcSkeleton.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';
import { money } from '../../../lib/format.js';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, sellerId: { type: Number, required: true } });
const { hasLocation, requestLocation } = useEcommerceShell();
const page = usePage();

const status = ref('loading');
const error = ref('');
const seller = ref(null);
const fixed = computed(() => ({ store_id: props.sellerId }));
const cur = computed(() => page.props.currency || '₹');

async function load() {
  status.value = 'loading';
  try {
    const { data } = await ecommerceApi.get(`/sellers/${props.sellerId}`);
    seller.value = data;
    status.value = 'ready';
  } catch (e) {
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  }
}

watch(hasLocation, (has) => has && status.value !== 'ready' && load());
onMounted(() => (hasLocation.value || props.savedLocation?.lat) && load());
</script>

<template>
  <EcommerceCustomerLayout :title="seller?.name || 'Seller'" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" require-location>
    <Head :title="seller?.name || 'Seller'" />
    <div class="container py-3 py-lg-4">
      <EcSkeleton v-if="status === 'loading'" variant="block" />
      <EcEmpty v-else-if="status === 'notfound'" icon="ri-store-2-line" title="Seller not available here" message="This seller doesn't deliver to your location, or is no longer listed.">
        <div class="d-flex gap-2 justify-content-center"><button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLocation">Change location</button><Link href="/ecommerce" class="btn btn-outline-primary rounded-pill px-4">Keep shopping</Link></div>
      </EcEmpty>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>

      <template v-else-if="seller">
        <header class="ec-card ec-sell">
          <div class="ec-sell__banner"><img v-if="seller.banner_url" :src="seller.banner_url" alt="" /></div>
          <div class="ec-sell__row">
            <span class="ec-sell__logo"><img v-if="seller.logo_url" :src="seller.logo_url" :alt="seller.name" /><i v-else class="ri-store-2-line"></i></span>
            <div class="flex-grow-1">
              <h1 class="h4 fw-bold mb-1">{{ seller.name }} <span v-if="!seller.is_open" class="badge text-bg-secondary align-middle">Closed now</span></h1>
              <div class="text-muted small">{{ seller.city }} · {{ seller.product_count }} products</div>
              <div class="d-flex flex-wrap gap-3 mt-2 small">
                <EcRating :rating="seller.rating" :count="seller.rating_count" />
                <span v-if="seller.free_shipping_threshold"><i class="ri-truck-line text-primary"></i> Free delivery above {{ money(seller.free_shipping_threshold, cur) }}</span>
                <span><i class="ri-box-3-line text-primary"></i> Packed in about {{ seller.packing_time_mins }} mins</span>
                <span><i class="ri-arrow-go-back-line text-primary"></i> {{ seller.return_policy?.default_window_days }}-day returns</span>
              </div>
              <p v-if="seller.offer" class="ec-sell__offer"><i class="ri-coupon-3-line"></i> {{ seller.offer.text }} <small>· code {{ seller.offer.code }}</small></p>
            </div>
          </div>
        </header>
        <p v-if="!seller.is_open" class="alert alert-warning rounded-3 border-0">This seller is closed right now, so its products are hidden until it reopens.</p>
        <EcListing :fixed="fixed" :sync-url="false" :show-category-filter="true" empty-title="No products to show" />
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-sell { padding: 0; overflow: hidden; margin-bottom: 1rem; }
.ec-sell__banner { height: 120px; background: linear-gradient(135deg, var(--ec-primary), #8b7bff); }
.ec-sell__banner img { width: 100%; height: 100%; object-fit: cover; }
.ec-sell__row { display: flex; gap: 1rem; padding: 0 1.25rem 1.25rem; margin-top: -32px; }
.ec-sell__logo { flex: none; width: 76px; height: 76px; border-radius: 18px; background: #fff; border: 3px solid #fff; box-shadow: var(--ec-shadow-md); overflow: hidden; display: inline-flex; align-items: center; justify-content: center; color: var(--ec-primary); font-size: 1.8rem; }
.ec-sell__logo img { width: 100%; height: 100%; object-fit: cover; }
.ec-sell__row > div { padding-top: 36px; }
.ec-sell__offer { margin: 0.75rem 0 0; background: var(--ec-deal-soft); color: var(--ec-deal); font-weight: 700; padding: 0.4rem 0.7rem; border-radius: 10px; font-size: 0.86rem; display: inline-block; }
</style>
