<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../Components/EcommerceCustomerLayout.vue';
import EcHeroBanners from '../../Components/ec/EcHeroBanners.vue';
import EcProductRail from '../../Components/ec/EcProductRail.vue';
import EcSectionHeader from '../../Components/ec/EcSectionHeader.vue';
import EcImage from '../../Components/ec/EcImage.vue';
import EcCountdown from '../../Components/ec/EcCountdown.vue';
import EcEmpty from '../../Components/ec/EcEmpty.vue';
import EcSkeleton from '../../Components/ec/EcSkeleton.vue';
import { ecommerceApi } from '../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object });
const { hasLocation, requestLocation } = useEcommerceShell();

const loading = ref(false);
const error = ref('');
const home = ref(null);
const serviceable = ref(true);
const brandChip = ref(0);

const heroBanners = computed(() => (home.value?.banners || []).filter((b) => b.placement !== 'promo'));
const promoBanner = computed(() => (home.value?.banners || []).find((b) => b.placement === 'promo'));
const categories = computed(() => home.value?.categories || []);
const isEmpty = computed(() => home.value && !heroBanners.value.length && !categories.value.length && !(home.value.trending || []).length && !(home.value.new_arrivals || []).length && !(home.value.deals || []).length);

// The brand chips mirror the app: "All" plus the categories; a chip keeps the brands that sell in it.
const brandChips = computed(() => categories.value.slice(0, 6));
const brands = computed(() => {
  const all = home.value?.brands || [];
  const chip = brandChips.value[brandChip.value - 1];

  return chip ? all.filter((b) => (b.category_ids || []).includes(chip.id)) : all;
});

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const { data, meta } = await ecommerceApi.get('/home');
    home.value = data;
    serviceable.value = meta.serviceable !== false;
  } catch (e) {
    error.value = e.message;
  } finally {
    loading.value = false;
  }
}

function onLocationSet(location) {
  if (location) load();
}

function openPromo(b) {
  const target = parseInt(b.link_target, 10);
  if (!Number.isFinite(target)) return;
  if (b.link_type === 'store') router.visit(`/ecommerce/sellers/${target}`);
  if (b.link_type === 'category') router.visit(`/ecommerce/c/${target}`);
}

onMounted(() => {
  if (hasLocation.value || props.savedLocation?.lat) load();
});
</script>

<template>
  <EcommerceCustomerLayout :title="moduleName" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="home" require-location @location-set="onLocationSet">
    <Head :title="moduleName" />

    <div class="container py-3 py-lg-4">
      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm d-flex align-items-center justify-content-between">
        <span>{{ error }}</span><button type="button" class="btn btn-sm btn-outline-primary" @click="load">Try again</button>
      </div>

      <template v-else-if="loading && !home"><EcSkeleton variant="block" class="mb-3" /><EcSkeleton :count="8" /></template>

      <EcEmpty v-else-if="!serviceable && isEmpty" icon="ri-map-pin-line" title="We don't deliver here yet" message="Try a different delivery location.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLocation">Change location</button>
      </EcEmpty>

      <EcEmpty v-else-if="isEmpty" title="Nothing here yet" message="Sellers near you haven't listed anything. Check back soon." />

      <template v-else-if="home">
        <EcHeroBanners v-if="heroBanners.length" :banners="heroBanners" />

        <section v-if="categories.length" class="mb-4">
          <EcSectionHeader title="Categories" href="/ecommerce/categories" />
          <div class="ec-cats">
            <Link v-for="c in categories" :key="c.id" :href="`/ecommerce/c/${c.id}`" class="ec-cats__item">
              <span class="ec-cats__img"><EcImage :src="c.image_url" :alt="c.name" /></span>
              <span class="ec-cats__name">{{ c.name }}</span>
            </Link>
          </div>
        </section>

        <EcProductRail v-if="(home.trending || []).length >= 2" title="Trending now" :products="home.trending" href="/ecommerce/products?sort=newest" />

        <EcProductRail v-if="(home.deals || []).length" title="Deals of the Day" :products="home.deals" href="/ecommerce/products?on_sale=1&sort=discount">
          <template #extra><EcCountdown /></template>
        </EcProductRail>

        <EcProductRail v-if="(home.picked_for_you || []).length" :title="home.picked_personalised ? 'Picked for you' : 'Popular picks'" :products="home.picked_for_you" />

        <section v-if="(home.brands || []).length" class="mb-4">
          <EcSectionHeader title="Top brands" href="/ecommerce/products" action-label="All brands" />
          <div v-if="brandChips.length" class="ec-chips">
            <button type="button" :class="{ 'is-on': brandChip === 0 }" @click="brandChip = 0">All brands</button>
            <button v-for="(c, i) in brandChips" :key="c.id" type="button" :class="{ 'is-on': brandChip === i + 1 }" @click="brandChip = i + 1">{{ c.name }}</button>
          </div>
          <div class="ec-brands">
            <Link v-for="b in brands" :key="b.id" :href="`/ecommerce/products?brand_id=${b.id}`" class="ec-brands__item">
              <span class="ec-brands__logo"><EcImage :src="b.logo_url" :alt="b.name" contain /></span>
              <span class="ec-brands__name">{{ b.name }}</span>
              <span v-if="b.max_discount_percent > 0" class="ec-brands__off">Up to {{ b.max_discount_percent }}% off</span>
            </Link>
            <p v-if="!brands.length" class="text-muted small mb-0">No brands in this category yet.</p>
          </div>
        </section>

        <button v-if="promoBanner" type="button" class="ec-promo" :aria-label="promoBanner.title || 'Offer'" @click="openPromo(promoBanner)"><EcImage :src="promoBanner.image_url" :alt="promoBanner.title || ''" /></button>

        <EcProductRail v-if="(home.new_arrivals || []).length" title="New arrivals" :products="home.new_arrivals" href="/ecommerce/products?sort=newest" />
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-cats { display: flex; gap: 1rem; overflow-x: auto; padding-bottom: 0.4rem; scrollbar-width: thin; }
.ec-cats__item { flex: 0 0 84px; display: flex; flex-direction: column; align-items: center; gap: 0.4rem; text-decoration: none; color: var(--ec-text); }
.ec-cats__img { width: 72px; height: 72px; border-radius: 50%; overflow: hidden; background: var(--ec-primary-soft); display: block; }
.ec-cats__name { font-size: 0.78rem; font-weight: 600; text-align: center; line-height: 1.2; }
.ec-chips { display: flex; gap: 0.5rem; overflow-x: auto; margin-bottom: 0.75rem; padding-bottom: 0.25rem; }
.ec-chips button { border: 1px solid var(--ec-border); background: var(--ec-surface); border-radius: 999px; padding: 0.3rem 0.85rem; font-weight: 600; font-size: 0.82rem; white-space: nowrap; cursor: pointer; }
.ec-chips button.is-on { background: var(--ec-primary); color: #fff; border-color: var(--ec-primary); }
.ec-brands { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
@media (min-width: 640px) { .ec-brands { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
@media (min-width: 992px) { .ec-brands { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
.ec-brands__item { display: flex; flex-direction: column; align-items: center; gap: 0.3rem; padding: 0.8rem; background: var(--ec-surface); border: 1px solid var(--ec-border); border-radius: var(--ec-radius-md); text-decoration: none; color: var(--ec-text); }
.ec-brands__logo { width: 64px; height: 64px; display: block; }
.ec-brands__name { font-weight: 700; font-size: 0.85rem; text-align: center; }
.ec-brands__off { color: var(--ec-deal); font-weight: 700; font-size: 0.74rem; background: var(--ec-deal-soft); padding: 0.05rem 0.45rem; border-radius: 999px; }
.ec-promo { display: block; width: 100%; aspect-ratio: 21 / 5; border: 0; padding: 0; border-radius: var(--ec-radius-lg); overflow: hidden; margin-bottom: 2rem; cursor: pointer; background: var(--ec-primary-soft); }
</style>
