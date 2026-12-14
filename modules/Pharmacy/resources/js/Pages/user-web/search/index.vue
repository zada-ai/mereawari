<script>
import { Link } from '@inertiajs/vue3';
import PharmacyCustomerLayout from '../../../Components/PharmacyCustomerLayout.vue';
import StickyFilterBar from '@/Components/StickyFilterBar.vue';
import {c} from '../../../Components/PharmacySearchBar.vue';
import StoreCard from '@/Components/StoreCard.vue';
import SectionHeader from '@/Components/SectionHeader.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import { usePharmacyLocation } from '../../../composables/usePharmacyLocation.js';

export default {
  components: {
    Link,
    PharmacyCustomerLayout,
    PharmacySearchBar,
    StickyFilterBar,
    StoreCard,
    SectionHeader,
    LoadingSkeleton,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    initialQuery: String,
  },
  setup(props) {
    const { location, hasLocation, saveLocation, pharmacyGet } = usePharmacyLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, pharmacyGet };
  },
  data() {
    return {
      query: this.initialQuery || '',
      loading: false,
      error: '',
      browseAll: false,
      results: {
        stores: [],
        products: [],
        tags: [],
      },
    };
  },
  computed: {
    hasResults() {
      return this.results.stores?.length
        || this.results.products?.length
        || this.results.tags?.length;
    },
    storeSectionTitle() {
      return this.browseAll || !this.query.trim() ? 'All stores' : 'Stores';
    },
  },
  mounted() {
    if (!this.hasLocation) {
      return;
    }
    if (this.query.trim()) {
      this.runSearch();
    } else {
      this.loadAllStores();
    }
  },
  methods: {
    async onLocationSet(payload) {
      await this.saveLocation(payload);
      if (this.query.trim()) {
        await this.runSearch();
      } else {
        await this.loadAllStores();
      }
    },
    async loadAllStores() {
      if (!this.hasLocation) {
        return;
      }

      this.loading = true;
      this.error = '';
      this.browseAll = true;

      try {
        const response = await this.pharmacyGet('/api/v1/pharmacy/stores', {
          page: 1,
          per_page: 12,
          sort: 'distance',
        });
        this.results = {
          stores: response.data.data || [],
          products: [],
          tags: [],
        };
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load stores.';
      } finally {
        this.loading = false;
      }
    },
    async runSearch() {
      if (!this.query.trim()) {
        return;
      }

      if (!this.hasLocation) {
        this.error = 'Set your delivery location to search.';
        return;
      }

      this.loading = true;
      this.error = '';
      this.browseAll = false;

      try {
        const response = await this.pharmacyGet('/api/v1/pharmacy/search', {
          q: this.query.trim(),
          type: 'all',
        });
        this.results = response.data.data || this.results;
      } catch (e) {
        this.error = e.response?.data?.message || 'Search failed.';
      } finally {
        this.loading = false;
      }
    },
    onSearch(value) {
      this.query = value;
      if (!value.trim()) {
        this.loadAllStores();
        return;
      }
      this.runSearch();
    },
  },
};
</script>

<template>
  <PharmacyCustomerLayout
    title="Search"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="ph-page-hero">
        <h1 class="ph-page-hero__title">Search</h1>
        <p class="ph-page-hero__subtitle">Find stores and medicines near you</p>
      </div>

      <StickyFilterBar>
        <PharmacySearchBar v-model="query" :auto-navigate="false" :loading="loading" @search="onSearch" />
      </StickyFilterBar>

      <div v-if="!hasLocation" class="alert alert-info rounded-3 border-0 shadow-sm">
        <i class="ri-map-pin-line me-2"></i>
        Set your delivery location using the pin button in the header to search near you.
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>
      <LoadingSkeleton v-if="loading" :count="3" />

      <template v-else-if="hasLocation">
        <section v-if="results.stores?.length" class="mb-5">
          <SectionHeader :title="storeSectionTitle" />
          <div class="sf-grid">
            <div v-for="store in results.stores" :key="store.id">
              <StoreCard :store="store" :href="`/pharmacy-delivery/stores/${store.slug}`" placeholder-icon="ri-capsule-line" />
            </div>
          </div>
        </section>

        <section v-if="!browseAll && results.products?.length" class="mb-5">
          <SectionHeader title="Medicines" />
          <div class="ph-search-products">
            <Link
              v-for="product in results.products"
              :key="product.id"
              :href="`/pharmacy-delivery/stores/${product.store?.slug}`"
              class="ph-search-product"
            >
              <div class="ph-search-product__info">
                <div class="ph-search-product__name">{{ product.name }}</div>
                <div class="ph-search-product__store">{{ product.store?.name }}</div>
              </div>
              <div class="ph-search-product__price">₹{{ Number(product.effective_price || 0).toFixed(0) }}</div>
            </Link>
          </div>
        </section>

        <section v-if="!browseAll && results.tags?.length" class="mb-4">
          <SectionHeader title="Tags" />
          <div class="d-flex flex-wrap gap-2">
            <Link
              v-for="tag in results.tags"
              :key="tag.id"
              :href="`/pharmacy-delivery/stores?tag_id=${tag.id}`"
              class="ph-search-tag-chip"
            >
              {{ tag.name }}
            </Link>
          </div>
        </section>

        <div v-if="!hasResults" class="ph-empty-state">
          <div class="ph-empty-state__icon"><i class="ri-search-line"></i></div>
          <div class="ph-empty-state__title">
            {{ browseAll ? 'No stores nearby' : 'No results found' }}
          </div>
          <p class="ph-empty-state__text">
            <template v-if="browseAll">
              We couldn't find any stores near your location. Try changing your delivery address.
            </template>
            <template v-else>
              We couldn't find anything for "{{ query }}". Try a different search term.
            </template>
          </p>
        </div>
      </template>
    </div>
  </PharmacyCustomerLayout>
</template>

<style scoped>
.ph-search-products {
  background: var(--ph-surface);
  border-radius: var(--ph-radius-md);
  box-shadow: var(--ph-shadow-sm);
  border: 1px solid var(--ph-border);
  overflow: hidden;
}

.ph-search-product {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 1rem 1.25rem;
  text-decoration: none;
  color: var(--ph-text);
  border-bottom: 1px solid var(--ph-border);
  transition: background 0.12s ease;
}

.ph-search-product:last-child {
  border-bottom: none;
}

.ph-search-product:hover {
  background: var(--ph-primary-soft);
  color: var(--ph-text);
}

.ph-search-product__name {
  font-weight: 600;
}

.ph-search-product__store {
  font-size: 0.8rem;
  color: var(--ph-text-muted);
}

.ph-search-product__price {
  font-weight: 700;
  color: var(--ph-text);
  white-space: nowrap;
}

.ph-search-tag-chip {
  padding: 0.45rem 1rem;
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-pill);
  background: var(--ph-surface);
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--ph-text);
  text-decoration: none;
  transition: all 0.15s ease;
}

.ph-search-tag-chip:hover {
  background: var(--ph-primary);
  border-color: var(--ph-primary);
  color: #fff;
}
</style>
