<script>
import { Link } from '@inertiajs/vue3';
import GroceryCustomerLayout from '../../../Components/GroceryCustomerLayout.vue';
import StickyFilterBar from '@/Components/StickyFilterBar.vue';
import {c} from '../../../Components/GrocerySearchBar.vue';
import StoreCard from '@/Components/StoreCard.vue';
import SectionHeader from '@/Components/SectionHeader.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import { useGroceryLocation } from '../../../composables/useGroceryLocation.js';

export default {
  components: {
    Link,
    GroceryCustomerLayout,
    GrocerySearchBar,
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
    const { location, hasLocation, saveLocation, groceryGet } = useGroceryLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, groceryGet };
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
        const response = await this.groceryGet('/api/v1/grocery/stores', {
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
        const response = await this.groceryGet('/api/v1/grocery/search', {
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
  <GroceryCustomerLayout
    title="Search"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="gc-page-hero">
        <h1 class="gc-page-hero__title">Search</h1>
        <p class="gc-page-hero__subtitle">Find stores and groceries near you</p>
      </div>

      <StickyFilterBar>
        <GrocerySearchBar v-model="query" :auto-navigate="false" :loading="loading" @search="onSearch" />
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
              <StoreCard :store="store" :href="`/grocery-delivery/stores/${store.slug}`" placeholder-icon="ri-shopping-basket-2-line" />
            </div>
          </div>
        </section>

        <section v-if="!browseAll && results.products?.length" class="mb-5">
          <SectionHeader title="Groceries" />
          <div class="gc-search-products">
            <Link
              v-for="product in results.products"
              :key="product.id"
              :href="`/grocery-delivery/stores/${product.store?.slug}`"
              class="gc-search-product"
            >
              <div class="gc-search-product__info">
                <div class="gc-search-product__name">{{ product.name }}</div>
                <div class="gc-search-product__store">{{ product.store?.name }}</div>
              </div>
              <div class="gc-search-product__price">₹{{ Number(product.effective_price || 0).toFixed(0) }}</div>
            </Link>
          </div>
        </section>

        <section v-if="!browseAll && results.tags?.length" class="mb-4">
          <SectionHeader title="Tags" />
          <div class="d-flex flex-wrap gap-2">
            <Link
              v-for="tag in results.tags"
              :key="tag.id"
              :href="`/grocery-delivery/stores?tag_id=${tag.id}`"
              class="gc-search-tag-chip"
            >
              {{ tag.name }}
            </Link>
          </div>
        </section>

        <div v-if="!hasResults" class="gc-empty-state">
          <div class="gc-empty-state__icon"><i class="ri-search-line"></i></div>
          <div class="gc-empty-state__title">
            {{ browseAll ? 'No stores nearby' : 'No results found' }}
          </div>
          <p class="gc-empty-state__text">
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
  </GroceryCustomerLayout>
</template>

<style scoped>
.gc-search-products {
  background: var(--gc-surface);
  border-radius: var(--gc-radius-md);
  box-shadow: var(--gc-shadow-sm);
  border: 1px solid var(--gc-border);
  overflow: hidden;
}

.gc-search-product {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 1rem 1.25rem;
  text-decoration: none;
  color: var(--gc-text);
  border-bottom: 1px solid var(--gc-border);
  transition: background 0.12s ease;
}

.gc-search-product:last-child {
  border-bottom: none;
}

.gc-search-product:hover {
  background: var(--gc-primary-soft);
  color: var(--gc-text);
}

.gc-search-product__name {
  font-weight: 600;
}

.gc-search-product__store {
  font-size: 0.8rem;
  color: var(--gc-text-muted);
}

.gc-search-product__price {
  font-weight: 700;
  color: var(--gc-text);
  white-space: nowrap;
}

.gc-search-tag-chip {
  padding: 0.45rem 1rem;
  border: 1px solid var(--gc-border);
  border-radius: var(--gc-radius-pill);
  background: var(--gc-surface);
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--gc-text);
  text-decoration: none;
  transition: all 0.15s ease;
}

.gc-search-tag-chip:hover {
  background: var(--gc-primary);
  border-color: var(--gc-primary);
  color: #fff;
}
</style>
