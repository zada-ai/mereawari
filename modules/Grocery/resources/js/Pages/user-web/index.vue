<script>
import { Link } from '@inertiajs/vue3';
import GroceryCustomerLayout from '../../Components/GroceryCustomerLayout.vue';
import GroceryTagScroller from '../../Components/GroceryTagScroller.vue';
import StoreCard from '@/Components/StoreCard.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import SectionHeader from '@/Components/SectionHeader.vue';
import { useGroceryLocation } from '../../composables/useGroceryLocation.js';

export default {
  components: {
    Link,
    GroceryCustomerLayout,
    GroceryTagScroller,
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
    const { location, hasLocation, saveLocation, groceryGet } = useGroceryLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, groceryGet };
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
        const response = await this.groceryGet('/api/v1/grocery/home');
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
  <GroceryCustomerLayout
    :title="moduleName"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div v-if="hasLocation" class="container py-4 py-lg-5">
      <div class="gc-page-hero">
        <h1 class="gc-page-hero__title">{{ greeting }}! 🧺</h1>
        <p class="gc-page-hero__subtitle">Fresh groceries from stores near you.</p>
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <LoadingSkeleton v-if="loading" :count="3" />

      <template v-else>
        <section v-if="popularTags.length" class="mb-5">
          <SectionHeader title="Shop by category" />
          <GroceryTagScroller :tags="popularTags" />
        </section>

        <template v-if="topStores.length">
          <SectionHeader
            title="Stores near you"
            link-text="See all"
            link-href="/grocery-delivery/stores"
          />
          <div class="sf-grid">
            <div v-for="store in topStores" :key="store.id">
              <StoreCard :store="store" :href="`/grocery-delivery/stores/${store.slug}`" placeholder-icon="ri-shopping-basket-2-line" />
            </div>
          </div>
        </template>

        <div v-else class="gc-empty-state">
          <div class="gc-empty-state__icon"><i class="ri-shopping-basket-2-line"></i></div>
          <div class="gc-empty-state__title">No grocery stores nearby yet</div>
          <p class="gc-empty-state__text">We're expanding! Try changing your delivery location or check back soon.</p>
          <Link href="/grocery-delivery/stores" class="btn btn-primary rounded-pill px-4">Browse all stores</Link>
        </div>
      </template>
    </div>
  </GroceryCustomerLayout>
</template>
