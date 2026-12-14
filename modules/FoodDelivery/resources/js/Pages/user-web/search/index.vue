<script>
import { Link } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../../Components/FoodCustomerLayout.vue';
import StickyFilterBar from '@/Components/StickyFilterBar.vue';
import {c} from '../../../Components/FoodSearchBar.vue';
import StoreCard from '@/Components/StoreCard.vue';
import SectionHeader from '@/Components/SectionHeader.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import { useFoodLocation } from '../../../composables/useFoodLocation.js';

export default {
  components: {
    Link,
    FoodCustomerLayout,
    FoodSearchBar,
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
    const { location, hasLocation, saveLocation, foodGet } = useFoodLocation(props.savedLocation);

    return { location, hasLocation, saveLocation, foodGet };
  },
  data() {
    return {
      query: this.initialQuery || '',
      loading: false,
      error: '',
      browseAll: false,
      results: {
        restaurants: [],
        menu_items: [],
        cuisines: [],
      },
    };
  },
  computed: {
    hasResults() {
      return this.results.restaurants?.length
        || this.results.menu_items?.length
        || this.results.cuisines?.length;
    },
    restaurantSectionTitle() {
      return this.browseAll || !this.query.trim() ? 'All restaurants' : 'Restaurants';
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
        const response = await this.foodGet('/api/v1/food/stores', {
          page: 1,
          per_page: 12,
          sort: 'distance',
        });
        this.results = {
          restaurants: response.data.data || [],
          menu_items: [],
          cuisines: [],
        };
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load restaurants.';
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
        const response = await this.foodGet('/api/v1/food/search', {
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
  <FoodCustomerLayout
    title="Search"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="fd-page-hero">
        <h1 class="fd-page-hero__title">Search</h1>
        <p class="fd-page-hero__subtitle">Find restaurants, dishes, and cuisines</p>
      </div>

      <StickyFilterBar>
        <FoodSearchBar v-model="query" :auto-navigate="false" :loading="loading" @search="onSearch" />
      </StickyFilterBar>

      <div v-if="!hasLocation" class="alert alert-info rounded-3 border-0 shadow-sm">
        <i class="ri-map-pin-line me-2"></i>
        Set your delivery location using the pin button in the header to search near you.
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>
      <LoadingSkeleton v-if="loading" :count="3" />

      <template v-else-if="hasLocation">
        <section v-if="results.restaurants?.length" class="mb-5">
          <SectionHeader :title="restaurantSectionTitle" />
          <div class="sf-grid">
            <div v-for="store in results.restaurants" :key="store.id">
              <StoreCard :store="store" :href="`/food-delivery/restaurants/${store.slug}`" placeholder-icon="ri-restaurant-line" />
            </div>
          </div>
        </section>

        <section v-if="!browseAll && results.menu_items?.length" class="mb-5">
          <SectionHeader title="Dishes" />
          <div class="food-search-dishes">
            <Link
              v-for="item in results.menu_items"
              :key="item.id"
              :href="`/food-delivery/restaurants/${item.store?.slug}`"
              class="food-search-dish"
            >
              <div class="food-search-dish__info">
                <div class="food-search-dish__name">{{ item.name }}</div>
                <div class="food-search-dish__store">{{ item.store?.name }}</div>
              </div>
              <div class="food-search-dish__price">₹{{ Number(item.base_price || 0).toFixed(0) }}</div>
            </Link>
          </div>
        </section>

        <section v-if="!browseAll && results.cuisines?.length" class="mb-4">
          <SectionHeader title="Cuisines" />
          <div class="d-flex flex-wrap gap-2">
            <Link
              v-for="cuisine in results.cuisines"
              :key="cuisine.id"
              :href="`/food-delivery/restaurants?cuisine_id=${cuisine.id}`"
              class="food-search-cuisine-chip"
            >
              {{ cuisine.name }}
            </Link>
          </div>
        </section>

        <div v-if="!hasResults" class="fd-empty-state">
          <div class="fd-empty-state__icon"><i class="ri-search-line"></i></div>
          <div class="fd-empty-state__title">
            {{ browseAll ? 'No restaurants nearby' : 'No results found' }}
          </div>
          <p class="fd-empty-state__text">
            <template v-if="browseAll">
              We couldn't find any restaurants near your location. Try changing your delivery address.
            </template>
            <template v-else>
              We couldn't find anything for "{{ query }}". Try a different search term.
            </template>
          </p>
        </div>
      </template>
    </div>
  </FoodCustomerLayout>
</template>

<style scoped>
.food-search-dishes {
  background: var(--fd-surface, #fff);
  border-radius: var(--fd-radius-md, 14px);
  box-shadow: var(--fd-shadow-sm);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  overflow: hidden;
}

.food-search-dish {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 1rem 1.25rem;
  text-decoration: none;
  color: var(--fd-text, #1a1a2e);
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  transition: background 0.12s ease;
}

.food-search-dish:last-child {
  border-bottom: none;
}

.food-search-dish:hover {
  background: rgba(226, 55, 68, 0.03);
  color: var(--fd-text, #1a1a2e);
}

.food-search-dish__name {
  font-weight: 600;
}

.food-search-dish__store {
  font-size: 0.8rem;
  color: var(--fd-text-muted, #6b7280);
}

.food-search-dish__price {
  font-weight: 700;
  color: var(--fd-text, #1a1a2e);
  white-space: nowrap;
}

.food-search-cuisine-chip {
  padding: 0.45rem 1rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-pill);
  background: var(--fd-surface, #fff);
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--fd-text, #1a1a2e);
  text-decoration: none;
  transition: all 0.15s ease;
}

.food-search-cuisine-chip:hover {
  background: var(--fd-primary, #e23744);
  border-color: var(--fd-primary, #e23744);
  color: #fff;
}
</style>
