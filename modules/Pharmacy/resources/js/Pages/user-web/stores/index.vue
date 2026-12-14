<script>
import { Link } from '@inertiajs/vue3';
import PharmacyCustomerLayout from '../../../Components/PharmacyCustomerLayout.vue';
import PharmacyStoreFilters from '../../../Components/PharmacyStoreFilters.vue';
import StoreCard from '@/Components/StoreCard.vue';
import StickyFilterBar from '@/Components/StickyFilterBar.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import InfiniteScrollList from '@/Components/InfiniteScrollList.vue';
import { usePharmacyLocation } from '../../../composables/usePharmacyLocation.js';

export default {
  components: {
    Link,
    PharmacyCustomerLayout,
    PharmacyStoreFilters,
    StoreCard,
    StickyFilterBar,
    LoadingSkeleton,
    InfiniteScrollList,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    tags: { type: Array, default: () => [] },
  },
  setup(props) {
    const { location, hasLocation, saveLocation, pharmacyGet } = usePharmacyLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, pharmacyGet };
  },
  data() {
    return {
      stores: [],
      loading: false,
      loadingMore: false,
      error: '',
      filters: {
        sort: 'distance',
        min_rating: null,
        max_distance_km: null,
        tag_id: [],
      },
      meta: { has_more: false, current_page: 0 },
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
      const tagId = params.get('tag_id');
      if (tagId) {
        this.filters.tag_id = [Number(tagId)];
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
      if (this.filters.tag_id?.length) {
        params.tag_id = this.filters.tag_id;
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
        const response = await this.pharmacyGet('/api/v1/pharmacy/stores', this.buildParams(page));
        const data = response.data.data || [];
        this.meta = response.data.meta || {};
        this.stores = reset ? data : [...this.stores, ...data];
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load stores.';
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
  <PharmacyCustomerLayout
    title="Stores"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="ph-page-hero">
        <h1 class="ph-page-hero__title">Stores near you</h1>
        <p class="ph-page-hero__subtitle">Browse pharmacy stores that deliver to your address</p>
      </div>

      <StickyFilterBar v-if="hasLocation">
        <PharmacyStoreFilters :filters="filters" :tags="tags" @update:filters="onFiltersChange" />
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
            <StoreCard :store="store" :href="`/pharmacy-delivery/stores/${store.slug}`" placeholder-icon="ri-capsule-line" />
          </div>
        </div>
        <div v-if="!stores.length" class="ph-empty-state">
          <div class="ph-empty-state__icon"><i class="ri-search-line"></i></div>
          <div class="ph-empty-state__title">No stores match your filters</div>
          <p class="ph-empty-state__text">Try changing your filters or delivery location.</p>
        </div>
      </InfiniteScrollList>
    </div>
  </PharmacyCustomerLayout>
</template>
