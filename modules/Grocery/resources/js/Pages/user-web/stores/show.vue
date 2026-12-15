<script>
import { usePage } from '@inertiajs/vue3';
import GroceryCustomerLayout from '../../../Components/GroceryCustomerLayout.vue';
import GroceryProductModal from '../../../Components/GroceryProductModal.vue';
import { useGroceryLocation } from '../../../composables/useGroceryLocation.js';

export default {
  components: {
    GroceryCustomerLayout,
    GroceryProductModal,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    storeId: Number,
    storeSlug: String,
    storeName: String,
  },
  setup(props) {
    const page = usePage();
    const { location, hasLocation, saveLocation, groceryGet } = useGroceryLocation(props.savedLocation);

    return { page, location, hasLocation, saveLocation, groceryGet };
  },
  data() {
    return {
      loading: false,
      error: '',
      store: null,
      categories: [],
      offers: [],
      selectedProduct: null,
      addedMessage: '',
      catalogSearch: '',
      activeCategoryId: null,
      observers: [],
    };
  },
  computed: {
    filteredCategories() {
      const query = this.catalogSearch.toLowerCase().trim();

      return this.categories
        .map((category) => ({
          ...category,
          products: category.products.filter((product) => {
            if (!query) {
              return true;
            }

            return product.name.toLowerCase().includes(query)
              || (product.description || '').toLowerCase().includes(query);
          }),
        }))
        .filter((category) => category.products.length > 0);
    },
    hasNoResults() {
      return !this.loading && this.categories.length > 0 && this.filteredCategories.length === 0;
    },
  },
  watch: {
    filteredCategories() {
      this.$nextTick(() => this.setupObservers());
    },
  },
  mounted() {
    if (this.hasLocation) {
      this.loadCatalog();
    }
  },
  beforeUnmount() {
    this.destroyObservers();
  },
  methods: {
    async onLocationSet(payload) {
      await this.saveLocation(payload);
      await this.loadCatalog();
    },
    async loadCatalog() {
      this.loading = true;
      this.error = '';

      try {
        const response = await this.groceryGet(`/api/v1/grocery/stores/${this.storeId}/catalog`);
        const data = response.data?.data || {};
        this.store = data.store || null;
        this.categories = data.categories || [];
        this.offers = data.offers || [];

        if (this.categories.length) {
          this.activeCategoryId = this.categories[0].id;
        }

        this.$nextTick(() => this.setupObservers());
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load this store.';
      } finally {
        this.loading = false;
      }
    },
    setupObservers() {
      this.destroyObservers();

      // Top margin = combined height of sticky layers so activation fires when the
      // section actually enters the visible area below the toolbar.
      const header = document.querySelector('.storefront-layout__header');
      const toolbar = document.querySelector('.gc-store-detail__toolbar');
      const pills = document.querySelector('.gc-mobile-pills');
      const stickyH = (header?.offsetHeight || 62)
        + (toolbar?.offsetHeight || 56)
        + (pills?.offsetHeight || 0);
      const options = { rootMargin: `-${stickyH}px 0px -55% 0px`, threshold: 0 };

      const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            const id = Number(entry.target.dataset.catId);
            if (id) this.activeCategoryId = id;
          }
        });
      }, options);

      this.filteredCategories.forEach((category) => {
        const el = document.getElementById(`cat-${category.id}`);
        if (el) observer.observe(el);
      });

      this.observers.push(observer);
    },
    destroyObservers() {
      this.observers.forEach((o) => o.disconnect());
      this.observers = [];
    },
    scrollToCategory(id) {
      const el = document.getElementById(`cat-${id}`);
      if (!el) return;

      const header = document.querySelector('.storefront-layout__header');
      const toolbar = document.querySelector('.gc-store-detail__toolbar');
      const pills = document.querySelector('.gc-mobile-pills');
      const offset = (header?.offsetHeight || 62)
        + (toolbar?.offsetHeight || 56)
        + (pills?.offsetHeight || 0)
        + 12;
      const top = el.getBoundingClientRect().top + window.scrollY - offset;

      window.scrollTo({ top, behavior: 'smooth' });
    },
    openProduct(product) {
      this.selectedProduct = product;
    },
    closeProduct() {
      this.selectedProduct = null;
    },
    onProductAdded() {
      this.addedMessage = `${this.selectedProduct?.name || 'Item'} added to cart.`;
    },
  },
};
</script>

<template>
  <GroceryCustomerLayout
    :title="store?.name || storeName"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div v-if="hasLocation" class="gc-store-detail">
      <!-- Hero banner -->
      <div class="gc-store-detail__hero">
        <img v-if="store?.banner_url" :src="store.banner_url" :alt="store.name" class="gc-store-detail__banner" />
        <div v-else class="gc-store-detail__banner gc-store-detail__banner--placeholder"></div>

        <div class="container position-relative">
          <div class="gc-store-detail__summary">
            <div class="gc-store-detail__logo-wrap">
              <img v-if="store?.logo_url" :src="store.logo_url" :alt="store.name" class="gc-store-detail__logo" />
              <div v-else class="gc-store-detail__logo gc-store-detail__logo--placeholder">
                <i class="ri-shopping-basket-2-fill"></i>
              </div>
              <span v-if="store?.is_open_now !== false" class="gc-store-detail__open-badge">Open</span>
              <span v-else class="gc-store-detail__open-badge gc-store-detail__open-badge--closed">Closed</span>
            </div>

            <div class="gc-store-detail__info">
              <h1 class="gc-store-detail__name">{{ store?.name || storeName }}</h1>
              <p v-if="store?.description" class="gc-store-detail__description">{{ store.description }}</p>
              <div class="gc-store-detail__meta">
                <span v-if="store?.rating != null" class="gc-chip gc-chip--star">
                  <i class="ri-star-fill"></i>{{ Number(store.rating).toFixed(1) }}
                </span>
                <span v-if="store?.estimated_delivery_mins" class="gc-chip">
                  <i class="ri-e-bike-line"></i>{{ store.estimated_delivery_mins }} min
                </span>
                <span v-if="store?.distance_km != null" class="gc-chip">
                  <i class="ri-map-pin-2-line"></i>{{ store.distance_km }} km
                </span>
                <span v-if="store?.min_order_value" class="gc-chip">
                  <i class="ri-price-tag-3-line"></i>Min ₹{{ Number(store.min_order_value).toFixed(0) }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Offer strips -->
      <div v-if="offers.length" class="gc-store-detail__offers-strip">
        <div class="container">
          <div class="gc-store-detail__offers">
            <span v-for="offer in offers" :key="offer.id" class="gc-store-detail__offer">
              <i class="ri-coupon-3-fill"></i>
              {{ offer.title }}
              <template v-if="offer.promo_code"> · Use code {{ offer.promo_code }}</template>
            </span>
          </div>
        </div>
      </div>

      <!-- Sticky search toolbar -->
      <div class="gc-store-detail__toolbar">
        <div class="container">
          <div class="gc-store-detail__search-wrap">
            <i class="ri-search-line gc-store-detail__search-icon"></i>
            <input v-model="catalogSearch" type="search" class="gc-store-detail__search" placeholder="Search products…" />
          </div>
        </div>
      </div>

      <div class="container mt-3">
        <div v-if="addedMessage" class="alert alert-success rounded-3 border-0 shadow-sm">{{ addedMessage }}</div>
        <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>
      </div>

      <div v-if="loading" class="container py-4 text-center text-muted">Loading store…</div>

      <template v-else>
        <div v-if="hasNoResults" class="container py-5">
          <div class="gc-empty-state">
            <div class="gc-empty-state__icon"><i class="ri-search-line"></i></div>
            <div class="gc-empty-state__title">No products found</div>
            <p class="gc-empty-state__text">Try a different keyword.</p>
            <button type="button" class="btn btn-outline-primary rounded-pill px-4" @click="catalogSearch = ''">
              Clear search
            </button>
          </div>
        </div>

        <!-- Mobile sticky category pills -->
        <div v-if="filteredCategories.length > 1" class="gc-mobile-pills d-lg-none">
          <div class="gc-mobile-pills__inner">
            <button
              v-for="category in filteredCategories"
              :key="category.id"
              type="button"
              class="gc-category-tab"
              :class="{ 'is-active': activeCategoryId === category.id }"
              @click="scrollToCategory(category.id)"
            >
              {{ category.name }}
            </button>
          </div>
        </div>

        <div class="container py-4 py-lg-5">
          <div class="sf-split sf-split--sidebar">
            <!-- Desktop sidebar -->
            <div v-if="filteredCategories.length > 1" class="sf-split__aside">
              <nav class="gc-sidebar">
                <div class="gc-sidebar__title">Categories</div>
                <button
                  v-for="category in filteredCategories"
                  :key="category.id"
                  type="button"
                  class="gc-sidebar__item"
                  :class="{ 'is-active': activeCategoryId === category.id }"
                  @click="scrollToCategory(category.id)"
                >
                  <span>{{ category.name }}</span>
                  <span class="gc-sidebar__item-count">{{ category.products.length }}</span>
                </button>
              </nav>
            </div>

            <!-- Products -->
            <div class="sf-split__main">
              <section
                v-for="category in filteredCategories"
                :id="`cat-${category.id}`"
                :key="category.id"
                :data-cat-id="category.id"
                class="gc-catalog-section"
              >
                <h2 class="gc-catalog-section__title">{{ category.name }}</h2>

                <div class="sf-grid">
                  <div v-for="product in category.products" :key="product.id">
                    <div class="gc-product-card" :class="{ 'is-out-of-stock': !product.in_stock }" @click="openProduct(product)">
                      <img v-if="product.image_url" :src="product.image_url" :alt="product.name" class="gc-product-card__image" />
                      <div v-else class="gc-product-card__image gc-product-card__image--placeholder">
                        <i class="ri-shopping-basket-2-line"></i>
                      </div>
                      <div class="gc-product-card__body">
                        <h4 class="gc-product-card__name">{{ product.name }}</h4>
                        <p class="gc-product-card__unit">{{ product.unit_value }} {{ product.unit_of_measure }}</p>
                        <div class="gc-product-card__price-row">
                          <div>
                            <span class="gc-product-card__price">₹{{ product.effective_price }}</span>
                            <span v-if="product.discount_price" class="gc-product-card__strike">₹{{ product.price }}</span>
                          </div>
                          <button type="button" class="gc-product-card__add-btn" :disabled="!product.in_stock" @click.stop="openProduct(product)">
                            <span v-if="!product.in_stock">Out of stock</span>
                            <span v-else><i class="ri-add-line"></i> Add</span>
                          </button>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </section>
            </div>
          </div>
        </div>
      </template>
    </div>

    <GroceryProductModal :product="selectedProduct" @close="closeProduct" @added="onProductAdded" />
  </GroceryCustomerLayout>
</template>

<style scoped>
.gc-store-detail__hero {
  position: relative;
}

.gc-store-detail__banner {
  width: 100%;
  height: 200px;
  object-fit: cover;
  display: block;
}

.gc-store-detail__banner--placeholder {
  background: linear-gradient(135deg, var(--gc-primary-soft), var(--gc-bg));
}

.gc-store-detail__summary {
  display: flex;
  align-items: flex-end;
  gap: 1.25rem;
  margin-top: -40px;
  padding-bottom: 1.25rem;
  flex-wrap: wrap;
}

.gc-store-detail__logo-wrap {
  position: relative;
  flex-shrink: 0;
}

.gc-store-detail__logo {
  width: 88px;
  height: 88px;
  border-radius: var(--gc-radius-md);
  object-fit: cover;
  border: 4px solid var(--gc-surface);
  background: var(--gc-surface);
}

.gc-store-detail__logo--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--gc-primary);
  font-size: 2rem;
}

.gc-store-detail__open-badge {
  position: absolute;
  bottom: -6px;
  right: -6px;
  padding: 0.15rem 0.5rem;
  border-radius: var(--gc-radius-pill);
  background: var(--gc-primary);
  color: #fff;
  font-size: 0.65rem;
  font-weight: 700;
  text-transform: uppercase;
  border: 2px solid var(--gc-surface);
}

.gc-store-detail__open-badge--closed {
  background: #6b7280;
}

.gc-store-detail__info {
  padding-top: 2.5rem;
  flex: 1;
  min-width: 200px;
}

.gc-store-detail__name {
  font-size: 1.5rem;
  font-weight: 800;
  margin: 0 0 0.25rem;
}

.gc-store-detail__description {
  color: var(--gc-text-muted);
  margin: 0 0 0.6rem;
  max-width: 480px;
}

.gc-store-detail__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.gc-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.25rem 0.65rem;
  font-size: 0.75rem;
  font-weight: 600;
  border-radius: var(--gc-radius-pill);
  background: var(--gc-bg);
  color: var(--gc-text-muted);
}

.gc-chip--star {
  background: rgba(245, 158, 11, 0.12);
  color: #b45309;
}

.gc-store-detail__offers-strip {
  background: var(--gc-surface);
  border-bottom: 1px solid var(--gc-border);
  padding: 0.6rem 0;
}

.gc-store-detail__offers {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.gc-store-detail__offer {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.85rem;
  background: var(--gc-primary-soft);
  color: var(--gc-primary-dark);
  font-size: 0.78rem;
  font-weight: 600;
  border-radius: 999px;
  border: 1px dashed var(--gc-primary);
}

.gc-store-detail__toolbar {
  position: sticky;
  top: var(--sf-header-h, 62px);
  z-index: 1010;
  background: var(--gc-surface);
  border-bottom: 1px solid var(--gc-border);
  padding: 0.75rem 0;
}

.gc-store-detail__search-wrap {
  position: relative;
}

.gc-store-detail__search-icon {
  position: absolute;
  left: 0.9rem;
  top: 50%;
  transform: translateY(-50%);
  color: var(--gc-text-muted);
}

.gc-store-detail__search {
  width: 100%;
  padding: 0.6rem 1rem 0.6rem 2.25rem;
  border: 1px solid var(--gc-border);
  border-radius: var(--gc-radius-pill);
  background: var(--gc-bg);
  font-size: 0.9rem;
}

.gc-store-detail__search:focus {
  outline: none;
  border-color: var(--gc-primary);
}

.gc-mobile-pills {
  position: sticky;
  top: calc(var(--sf-header-h, 62px) + 56px);
  z-index: 1005;
  background: var(--gc-surface);
  border-bottom: 1px solid var(--gc-border);
  padding: 0.6rem 0;
}

.gc-mobile-pills__inner {
  display: flex;
  gap: 0.5rem;
  overflow-x: auto;
  padding: 0 1rem;
}

.gc-sidebar {
  position: sticky;
  top: calc(var(--sf-header-h, 62px) + 56px + 1rem);
}

.gc-sidebar__title {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--gc-text-muted);
  margin-bottom: 0.75rem;
}

.gc-sidebar__item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  width: 100%;
  padding: 0.6rem 0.75rem;
  border: none;
  border-radius: var(--gc-radius-sm);
  background: none;
  color: var(--gc-text);
  font-size: 0.9rem;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
  transition: background 0.12s ease;
}

.gc-sidebar__item:hover {
  background: var(--gc-bg);
}

.gc-sidebar__item.is-active {
  background: var(--gc-primary-soft);
  color: var(--gc-primary);
}

.gc-sidebar__item-count {
  color: var(--gc-text-muted);
  font-size: 0.8rem;
  font-weight: 500;
}

.gc-catalog-section {
  scroll-margin-top: calc(var(--sf-header-h, 62px) + 56px + 46px + 8px);
  margin-bottom: 2.5rem;
}

.gc-catalog-section__title {
  font-size: 1.15rem;
  font-weight: 700;
  margin-bottom: 1.25rem;
}

.gc-product-card {
  cursor: pointer;
}

.gc-product-card__add-btn {
  border: 1px solid var(--gc-primary);
  border-radius: var(--gc-radius-pill);
  background: var(--gc-primary-soft);
  color: var(--gc-primary);
  font-size: 0.8rem;
  font-weight: 700;
  padding: 0.3rem 0.75rem;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease;
}

.gc-product-card__add-btn:hover:not(:disabled) {
  background: var(--gc-primary);
  color: #fff;
}

.gc-product-card__add-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  border-color: var(--gc-border);
  background: var(--gc-bg);
  color: var(--gc-text-muted);
}
</style>
