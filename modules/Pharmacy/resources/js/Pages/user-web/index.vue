<script>
import { Link } from '@inertiajs/vue3';
import PharmacyCustomerLayout from '../../Components/PharmacyCustomerLayout.vue';
import PharmacyTagScroller from '../../Components/PharmacyTagScroller.vue';
import StoreCard from '@/Components/StoreCard.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import SectionHeader from '@/Components/SectionHeader.vue';
import { usePharmacyLocation } from '../../composables/usePharmacyLocation.js';

export default {
  components: {
    Link,
    PharmacyCustomerLayout,
    PharmacyTagScroller,
    StoreCard,
    LoadingSkeleton,
    SectionHeader,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
  },
  setup(props) {
    const { location, hasLocation, saveLocation, pharmacyGet } = usePharmacyLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, pharmacyGet };
  },
  data() {
    return {
      loading: false,
      error: '',
      topStores: [],
      popularTags: [],
    };
  },
  computed: {
    greeting() {
      const hour = new Date().getHours();
      if (hour < 12) return 'Good morning';
      if (hour < 17) return 'Good afternoon';
      return 'Good evening';
    },
  },
  mounted() {
    if (this.hasLocation) {
      this.loadHome();
    }
  },
  methods: {
    async onLocationSet(payload) {
      try {
        await this.saveLocation(payload);
        await this.loadHome();
      } catch (e) {
        this.error = 'Could not save your location. Please try again.';
      }
    },
    async loadHome() {
      if (!this.hasLocation) {
        return;
      }

      this.loading = true;
      this.error = '';

      try {
        const response = await this.pharmacyGet('/api/v1/pharmacy/home');
        this.topStores = response.data?.data?.top_stores || [];
        this.popularTags = response.data?.data?.popular_tags || [];
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load homepage.';
      } finally {
        this.loading = false;
      }
    },
  },
};
</script>

<template>
  <PharmacyCustomerLayout
    :title="moduleName"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div v-if="hasLocation" class="container py-4 py-lg-5">
      <div class="ph-page-hero">
        <h1 class="ph-page-hero__title">{{ greeting }}! 🧺</h1>
        <p class="ph-page-hero__subtitle">Fresh medicines from stores near you.</p>
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <LoadingSkeleton v-if="loading" :count="3" />

      <template v-else>
        <section v-if="popularTags.length" class="mb-5">
          <SectionHeader title="Shop by category" />
          <PharmacyTagScroller :tags="popularTags" />
        </section>

        <template v-if="topStores.length">
          <SectionHeader
            title="Stores near you"
            link-text="See all"
            link-href="/pharmacy-delivery/stores"
          />
          <div class="sf-grid">
            <div v-for="store in topStores" :key="store.id">
              <StoreCard :store="store" :href="`/pharmacy-delivery/stores/${store.slug}`" placeholder-icon="ri-capsule-line" />
            </div>
          </div>
        </template>

        <div v-else class="ph-empty-state">
          <div class="ph-empty-state__icon"><i class="ri-capsule-line"></i></div>
          <div class="ph-empty-state__title">No pharmacy stores nearby yet</div>
          <p class="ph-empty-state__text">We're expanding! Try changing your delivery location or check back soon.</p>
          <Link href="/pharmacy-delivery/stores" class="btn btn-primary rounded-pill px-4">Browse all stores</Link>
        </div>
      </template>
    </div>
  </PharmacyCustomerLayout>
</template>
