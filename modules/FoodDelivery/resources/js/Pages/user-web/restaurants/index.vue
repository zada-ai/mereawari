<script>
import FoodCustomerLayout from '../../../Components/FoodCustomerLayout.vue';
import RestaurantFilters from '../../../Components/RestaurantFilters.vue';
import StoreCard from '@/Components/StoreCard.vue';
import StickyFilterBar from '@/Components/StickyFilterBar.vue';
import InfiniteScrollList from '@/Components/InfiniteScrollList.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import { useFoodLocation } from '../../../composables/useFoodLocation.js';

export default {
  components: {
    FoodCustomerLayout,
    RestaurantFilters,
    StoreCard,
    StickyFilterBar,
    InfiniteScrollList,
    LoadingSkeleton,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    cuisines: Array,
  },
  setup(props) {
    const { location, hasLocation, saveLocation, foodGet } = useFoodLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, foodGet };
  },
  data() {
    return {
      stores: [],
      loading: false,
      loadingMore: false,
      error: '',
      meta: { has_more: false, current_page: 0 },
      filters: {
        sort: 'distance',
        min_rating: null,
        max_distance_km: null,
        max_delivery_mins: null,
        has_offers: false,
        veg_only: false,
        cuisine_id: [],
      },
    };
  },
  mounted() {
    this.applyQueryFilters();
    if (this.hasLocation) {
      this.loadStores(true);
    }
  },
  methods: {
    applyQueryFilters() {
      const params = new URLSearchParams(window.location.search);
      const sort = params.get('sort');
      if (sort) {
        this.filters.sort = sort;
      }
      const cuisineId = params.get('cuisine_id');
      if (cuisineId) {
        this.filters.cuisine_id = [Number(cuisineId)];
      }
    },
    async onLocationSet(payload) {
      await this.saveLocation(payload);
      await this.loadStores(true);
    },
    onFiltersChange(filters) {
      this.filters = filters;
      this.loadStores(true);
    },
    buildParams(page) {
      const params = {
        page,
        per_page: 12,
        sort: this.filters.sort,
      };

      if (this.filters.min_rating) {
        params.min_rating = this.filters.min_rating;
      }
      if (this.filters.max_distance_km) {
        params.max_distance_km = this.filters.max_distance_km;
      }
      if (this.filters.max_delivery_mins) {
        params.max_delivery_mins = this.filters.max_delivery_mins;
      }
      if (this.filters.has_offers) {
        params.has_offers = 1;
      }
      if (this.filters.veg_only) {
        params.veg_only = 1;
      }
      if (this.filters.cuisine_id?.length) {
        params.cuisine_id = this.filters.cuisine_id;
      }

      return params;
    },
    async loadStores(reset = false) {
      if (!this.hasLocation) {
        return;
      }

      if (reset) {
        // Keep the current cards on screen while the new set loads so the page height
        // (and the user's scroll position) does not collapse.
        this.loading = true;
        this.meta = { has_more: false, current_page: 0 };
      } else {
        this.loadingMore = true;
      }

      this.error = '';
      const page = reset ? 1 : (this.meta.current_page || 0) + 1;

      try {
        const response = await this.foodGet('/api/v1/food/stores', this.buildParams(page));
        const data = response.data.data || [];
        this.meta = response.data.meta || {};
        this.stores = reset ? data : [...this.stores, ...data];
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load restaurants.';
      } finally {
        this.loading = false;
        this.loadingMore = false;
      }
      if (reset) {
        this.revealResults();
      }
    },
    // If the user filtered from deep in the list, bring the top of the new results
    // back under the sticky bars instead of leaving them mid-page.
    revealResults() {
      this.$nextTick(() => {
        const el = this.$refs.results?.$el || this.$refs.results;
        if (!el) {
          return;
        }
        const offset = (parseFloat(getComputedStyle(el).getPropertyValue('--sf-header-h')) || 68) + 72;
        const top = el.getBoundingClientRect().top;
        if (top < offset) {
          window.scrollTo({ top: window.scrollY + top - offset, behavior: 'smooth' });
        }
      });
    },
    loadMore() {
      this.loadStores(false);
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    title="Restaurants"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="fd-page-hero">
        <h1 class="fd-page-hero__title">Restaurants near you</h1>
        <p class="fd-page-hero__subtitle">Discover great food delivered to your door</p>
      </div>

      <StickyFilterBar v-if="hasLocation">
        <RestaurantFilters
          :cuisines="cuisines"
          :filters="filters"
          @update:filters="onFiltersChange"
        />
      </StickyFilterBar>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>
      <LoadingSkeleton v-if="loading && !stores.length" :count="6" />

      <InfiniteScrollList
        v-else-if="hasLocation"
        ref="results"
        :class="{ 'sf-results--refreshing': loading }"
        :has-more="meta.has_more"
        :loading="loadingMore"
        @load-more="loadMore"
      >
        <div class="sf-grid">
          <div v-for="store in stores" :key="store.id">
            <StoreCard :store="store" :href="`/food-delivery/restaurants/${store.slug}`" placeholder-icon="ri-restaurant-line" />
          </div>
        </div>
        <div v-if="!stores.length" class="fd-empty-state">
          <div class="fd-empty-state__icon"><i class="ri-search-line"></i></div>
          <div class="fd-empty-state__title">No restaurants match your filters</div>
          <p class="fd-empty-state__text">Try adjusting your filters or expanding your search area.</p>
        </div>
      </InfiniteScrollList>
    </div>
  </FoodCustomerLayout>
</template>
