<script>
import { usePage } from '@inertiajs/vue3';
import PharmacyCustomerLayout from '../../../Components/PharmacyCustomerLayout.vue';
import PharmacyProductModal from '../../../Components/PharmacyProductModal.vue';
import { usePharmacyLocation } from '../../../composables/usePharmacyLocation.js';

export default {
  components: {
    PharmacyCustomerLayout,
    PharmacyProductModal,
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
    const { location, hasLocation, saveLocation, pharmacyGet } = usePharmacyLocation(props.savedLocation);

    return { page, location, hasLocation, saveLocation, pharmacyGet };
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
        const response = await this.pharmacyGet(`/api/v1/pharmacy/stores/${this.storeId}/catalog`);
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
      const toolbar = document.querySelector('.ph-store-detail__toolbar');
      const pills = document.querySelector('.ph-mobile-pills');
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
      const toolbar = document.querySelector('.ph-store-detail__toolbar');
      const pills = document.querySelector('.ph-mobile-pills');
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
  <PharmacyCustomerLayout
    :title="store?.name || storeName"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div v-if="hasLocation" class="ph-store-detail">
      <!-- Hero banner -->
      <div class="ph-store-detail__hero">
        <img v-if="store?.banner_url" :src="store.banner_url" :alt="store.name" class="ph-store-detail__banner" />
        <div v-else class="ph-store-detail__banner ph-store-detail__banner--placeholder"></div>

        <div class="container position-relative">
          <div class="ph-store-detail__summary">
            <div class="ph-store-detail__logo-wrap">
              <img v-if="store?.logo_url" :src="store.logo_url" :alt="store.name" class="ph-store-detail__logo" />
              <div v-else class="ph-store-detail__logo ph-store-detail__logo--placeholder">
                <i class="ri-capsule-fill"></i>
              </div>
              <span v-if="store?.is_open_now !== false" class="ph-store-detail__open-badge">Open</span>
              <span v-else class="ph-store-detail__open-badge ph-store-detail__open-badge--closed">Closed</span>
            </div>

            <div class="ph-store-detail__info">
              <h1 class="ph-store-detail__name">{{ store?.name || storeName }}</h1>
              <p v-if="store?.description" class="ph-store-detail__description">{{ store.description }}</p>
              <div class="ph-store-detail__meta">
                <span v-if="store?.rating != null" class="ph-chip ph-chip--star">
                  <i class="ri-star-fill"></i>{{ Number(store.rating).toFixed(1) }}
                </span>
                <span v-if="store?.estimated_delivery_mins" class="ph-chip">
                  <i class="ri-e-bike-line"></i>{{ store.estimated_delivery_mins }} min
                </span>
                <span v-if="store?.distance_km != null" class="ph-chip">
                  <i class="ri-map-pin-2-line"></i>{{ store.distance_km }} km
                </span>
                <span v-if="store?.min_order_value" class="ph-chip">
                  <i class="ri-price-tag-3-line"></i>Min ₹{{ Number(store.min_order_value).toFixed(0) }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Offer strips -->
      <div v-if="offers.length" class="ph-store-detail__offers-strip">
        <div class="container">
          <div class="ph-store-detail__offers">
            <span v-for="offer in offers" :key="offer.id" class="ph-store-detail__offer">
              <i class="ri-coupon-3-fill"></i>
              {{ offer.title }}
              <template v-if="offer.promo_code"> · Use code {{ offer.promo_code }}</template>
            </span>
          </div>
        </div>
      </div>

      <!-- Sticky search toolbar -->
      <div class="ph-store-detail__toolbar">
        <div class="container">
          <div class="ph-store-detail__search-wrap">
            <i class="ri-search-line ph-store-detail__search-icon"></i>
            <input v-model="catalogSearch" type="search" class="ph-store-detail__search" placeholder="Search products…" />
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
          <div class="ph-empty-state">
            <div class="ph-empty-state__icon"><i class="ri-search-line"></i></div>
            <div class="ph-empty-state__title">No products found</div>
            <p class="ph-empty-state__text">Try a different keyword.</p>
            <button type="button" class="btn btn-outline-primary rounded-pill px-4" @click="catalogSearch = ''">
              Clear search
            </button>
          </div>
        </div>

        <!-- Mobile sticky category pills -->
        <div v-if="filteredCategories.length > 1" class="ph-mobile-pills d-lg-none">
          <div class="ph-mobile-pills__inner">
            <button
              v-for="category in filteredCategories"
              :key="category.id"
              type="button"
              class="ph-category-tab"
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
              <nav class="ph-sidebar">
                <div class="ph-sidebar__title">Categories</div>
                <button
                  v-for="category in filteredCategories"
                  :key="category.id"
                  type="button"
                  class="ph-sidebar__item"
                  :class="{ 'is-active': activeCategoryId === category.id }"
                  @click="scrollToCategory(category.id)"
                >
                  <span>{{ category.name }}</span>
                  <span class="ph-sidebar__item-count">{{ category.products.length }}</span>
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
                class="ph-catalog-section"
              >
                <h2 class="ph-catalog-section__title">{{ category.name }}</h2>

                <div class="sf-grid">
                  <div v-for="product in category.products" :key="product.id">
                    <div class="ph-product-card" :class="{ 'is-out-of-stock': !product.in_stock }" @click="openProduct(product)">
                      <img v-if="product.image_url" :src="product.image_url" :alt="product.name" class="ph-product-card__image" />
                      <div v-else class="ph-product-card__image ph-product-card__image--placeholder">
                        <i class="ri-capsule-line"></i>
                      </div>
                      <div class="ph-product-card__body">
                        <h4 class="ph-product-card__name">{{ product.name }}</h4>
                        <p class="ph-product-card__unit">{{ product.unit_value }} {{ product.unit_of_measure }}</p>
                        <span v-if="product.requires_prescription" class="ph-rx-badge">
                          <i class="ri-file-list-3-line"></i> Rx
                        </span>
                        <div class="ph-product-card__price-row">
                          <div>
                            <span class="ph-product-card__price">₹{{ product.effective_price }}</span>
                            <span v-if="product.discount_price" class="ph-product-card__strike">₹{{ product.price }}</span>
                          </div>
                          <button type="button" class="ph-product-card__add-btn" :disabled="!product.in_stock" @click.stop="openProduct(product)">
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

    <PharmacyProductModal :product="selectedProduct" @close="closeProduct" @added="onProductAdded" />
  </PharmacyCustomerLayout>
</template>

<style scoped>
.ph-store-detail__hero {
  position: relative;
}

.ph-store-detail__banner {
  width: 100%;
  height: 200px;
  object-fit: cover;
  display: block;
}

.ph-store-detail__banner--placeholder {
  background: linear-gradient(135deg, var(--ph-primary-soft), var(--ph-bg));
}

.ph-store-detail__summary {
  display: flex;
  align-items: flex-end;
  gap: 1.25rem;
  margin-top: -40px;
  padding-bottom: 1.25rem;
  flex-wrap: wrap;
}

.ph-store-detail__logo-wrap {
  position: relative;
  flex-shrink: 0;
}

.ph-store-detail__logo {
  width: 88px;
  height: 88px;
  border-radius: var(--ph-radius-md);
  object-fit: cover;
  border: 4px solid var(--ph-surface);
  background: var(--ph-surface);
}

.ph-store-detail__logo--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--ph-primary);
  font-size: 2rem;
}

.ph-store-detail__open-badge {
  position: absolute;
  bottom: -6px;
  right: -6px;
  padding: 0.15rem 0.5rem;
  border-radius: var(--ph-radius-pill);
  background: var(--ph-primary);
  color: #fff;
  font-size: 0.65rem;
  font-weight: 700;
  text-transform: uppercase;
  border: 2px solid var(--ph-surface);
}

.ph-store-detail__open-badge--closed {
  background: #6b7280;
}

.ph-store-detail__info {
  padding-top: 2.5rem;
  flex: 1;
  min-width: 200px;
}

.ph-store-detail__name {
  font-size: 1.5rem;
  font-weight: 800;
  margin: 0 0 0.25rem;
}

.ph-store-detail__description {
  color: var(--ph-text-muted);
  margin: 0 0 0.6rem;
  max-width: 480px;
}

.ph-store-detail__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.ph-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.25rem 0.65rem;
  font-size: 0.75rem;
  font-weight: 600;
  border-radius: var(--ph-radius-pill);
  background: var(--ph-bg);
  color: var(--ph-text-muted);
}

.ph-chip--star {
  background: rgba(245, 158, 11, 0.12);
  color: #b45309;
}

.ph-store-detail__offers-strip {
  background: var(--ph-surface);
  border-bottom: 1px solid var(--ph-border);
  padding: 0.6rem 0;
}

.ph-store-detail__offers {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.ph-store-detail__offer {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.85rem;
  background: var(--ph-primary-soft);
  color: var(--ph-primary-dark);
  font-size: 0.78rem;
  font-weight: 600;
  border-radius: 999px;
  border: 1px dashed var(--ph-primary);
}

.ph-store-detail__toolbar {
  position: sticky;
  top: var(--sf-header-h, 62px);
  z-index: 1010;
  background: var(--ph-surface);
  border-bottom: 1px solid var(--ph-border);
  padding: 0.75rem 0;
}

.ph-store-detail__search-wrap {
  position: relative;
}

.ph-store-detail__search-icon {
  position: absolute;
  left: 0.9rem;
  top: 50%;
  transform: translateY(-50%);
  color: var(--ph-text-muted);
}

.ph-store-detail__search {
  width: 100%;
  padding: 0.6rem 1rem 0.6rem 2.25rem;
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-pill);
  background: var(--ph-bg);
  font-size: 0.9rem;
}

.ph-store-detail__search:focus {
  outline: none;
  border-color: var(--ph-primary);
}

.ph-mobile-pills {
  position: sticky;
  top: calc(var(--sf-header-h, 62px) + 56px);
  z-index: 1005;
  background: var(--ph-surface);
  border-bottom: 1px solid var(--ph-border);
  padding: 0.6rem 0;
}

.ph-mobile-pills__inner {
  display: flex;
  gap: 0.5rem;
  overflow-x: auto;
  padding: 0 1rem;
}

.ph-sidebar {
  position: sticky;
  top: calc(var(--sf-header-h, 62px) + 56px + 1rem);
}

.ph-sidebar__title {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--ph-text-muted);
  margin-bottom: 0.75rem;
}

.ph-sidebar__item {
  display: flex;
  justify-content: space-between;
  align-items: center;
  width: 100%;
  padding: 0.6rem 0.75rem;
  border: none;
  border-radius: var(--ph-radius-sm);
  background: none;
  color: var(--ph-text);
  font-size: 0.9rem;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
  transition: background 0.12s ease;
}

.ph-sidebar__item:hover {
  background: var(--ph-bg);
}

.ph-sidebar__item.is-active {
  background: var(--ph-primary-soft);
  color: var(--ph-primary);
}

.ph-sidebar__item-count {
  color: var(--ph-text-muted);
  font-size: 0.8rem;
  font-weight: 500;
}

.ph-catalog-section {
  scroll-margin-top: calc(var(--sf-header-h, 62px) + 56px + 46px + 8px);
  margin-bottom: 2.5rem;
}

.ph-catalog-section__title {
  font-size: 1.15rem;
  font-weight: 700;
  margin-bottom: 1.25rem;
}

.ph-product-card {
  cursor: pointer;
}

.ph-product-card__add-btn {
  border: 1px solid var(--ph-primary);
  border-radius: var(--ph-radius-pill);
  background: var(--ph-primary-soft);
  color: var(--ph-primary);
  font-size: 0.8rem;
  font-weight: 700;
  padding: 0.3rem 0.75rem;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease;
}

.ph-product-card__add-btn:hover:not(:disabled) {
  background: var(--ph-primary);
  color: #fff;
}

.ph-product-card__add-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
  border-color: var(--ph-border);
  background: var(--ph-bg);
  color: var(--ph-text-muted);
}
</style>
