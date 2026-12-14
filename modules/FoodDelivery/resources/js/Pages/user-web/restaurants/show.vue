<script>
import { usePage } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../../Components/FoodCustomerLayout.vue';
import MenuItemModal from '../../../Components/MenuItemModal.vue';
import { useFoodCart } from '../../../composables/useFoodCart.js';
import { useFoodLocation } from '../../../composables/useFoodLocation.js';

const PENDING_CART_KEY = 'food_pending_cart_action';

export default {
  components: {
    FoodCustomerLayout,
    MenuItemModal,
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
    const { location, hasLocation, saveLocation, foodGet } = useFoodLocation(props.savedLocation);
    const { addCartItem } = useFoodCart();

    return { page, location, hasLocation, saveLocation, foodGet, addCartItem };
  },
  data() {
    return {
      loading: false,
      error: '',
      store: null,
      categories: [],
      offers: [],
      selectedItem: null,
      cartMessage: '',
      vegOnly: false,
      menuSearch: '',
      activeCategoryId: null,
      observers: [],
    };
  },
  computed: {
    isAuthenticated() {
      return Boolean(this.page.props.auth?.user);
    },
    filteredCategories() {
      const query = this.menuSearch.toLowerCase().trim();
      return this.categories
        .map((cat) => ({
          ...cat,
          items: cat.items.filter((item) => {
            const matchesVeg = !this.vegOnly || item.food_type === 'veg';
            const matchesSearch =
              !query ||
              item.name.toLowerCase().includes(query) ||
              (item.description || '').toLowerCase().includes(query);
            return matchesVeg && matchesSearch;
          }),
        }))
        .filter((cat) => cat.items.length > 0);
    },
    hasNoResults() {
      return !this.loading && this.categories.length > 0 && this.filteredCategories.length === 0;
    },
  },
  watch: {
    // Re-setup observers when filters change
    filteredCategories() {
      this.$nextTick(() => this.setupObservers());
    },
  },
  mounted() {
    if (this.hasLocation) {
      this.loadMenu();
    }
    this.resumePendingCartAction();
  },
  beforeUnmount() {
    this.destroyObservers();
  },
  methods: {
    async onLocationSet(payload) {
      await this.saveLocation(payload);
      await this.loadMenu();
    },
    async loadMenu() {
      this.loading = true;
      this.error = '';

      try {
        const response = await this.foodGet(`/api/v1/food/stores/${this.storeId}/menu`);
        const data = response.data.data || {};
        this.store = data.store;
        this.categories = (data.categories || []).map((category) => ({
          ...category,
          items: category.items?.data || category.items || [],
        }));
        this.offers = data.offers || [];
        // Set default active category
        if (this.categories.length) {
          this.activeCategoryId = this.categories[0].id;
        }
        this.$nextTick(() => this.setupObservers());
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load menu.';
      } finally {
        this.loading = false;
      }
    },
    setupObservers() {
      this.destroyObservers();
      // Top margin = combined height of sticky layers so activation fires when the
      // section actually enters the visible area below the toolbars.
      const header  = document.querySelector('.storefront-layout__header');
      const toolbar = document.querySelector('.food-store-detail__toolbar');
      const pills   = document.querySelector('.fsd-mobile-pills');
      const stickyH = (header?.offsetHeight  || 62)
                    + (toolbar?.offsetHeight || 56)
                    + (pills?.offsetHeight   || 0);
      const options = { rootMargin: `-${stickyH}px 0px -55% 0px`, threshold: 0 };
      const observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            const id = Number(entry.target.dataset.catId);
            if (id) this.activeCategoryId = id;
          }
        });
      }, options);
      this.filteredCategories.forEach((cat) => {
        const el = document.getElementById(`cat-${cat.id}`);
        if (el) observer.observe(el);
      });
      this.observers.push(observer);
    },
    destroyObservers() {
      this.observers.forEach((o) => o.disconnect());
      this.observers = [];
    },
    openItem(item) {
      this.selectedItem = item;
    },
    closeItem() {
      this.selectedItem = null;
    },
    async resumePendingCartAction() {
      if (!this.isAuthenticated) return;
      const raw = sessionStorage.getItem(PENDING_CART_KEY);
      if (!raw) return;
      sessionStorage.removeItem(PENDING_CART_KEY);
      try {
        await this.addCartItem(JSON.parse(raw));
        this.cartMessage = 'Item added to your cart.';
      } catch (e) {
        this.error =
          e.response?.data?.errors?.cart?.[0] ||
          e.response?.data?.message ||
          'Unable to add item to cart after sign in.';
      }
    },
    onItemAdded() {
      this.cartMessage = 'Item added to your cart.';
    },
    scrollToCategory(id) {
      const el = document.getElementById(`cat-${id}`);
      if (!el) return;
      // Sum up heights of all sticky layers sitting above the content
      const header  = document.querySelector('.storefront-layout__header');
      const toolbar = document.querySelector('.food-store-detail__toolbar');
      const pills   = document.querySelector('.fsd-mobile-pills');
      const offset  = (header?.offsetHeight  || 62)
                    + (toolbar?.offsetHeight || 56)
                    + (pills?.offsetHeight   || 0)
                    + 12; // breathing room
      const top = el.getBoundingClientRect().top + window.scrollY - offset;
      window.scrollTo({ top, behavior: 'smooth' });
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    :title="store?.name || storeName"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div v-if="hasLocation" class="food-store-detail">
      <!--
        Layout z-index / top layering:
          main header  → sticky-top, z-index 1020, height ~62px   (--fsd-header-h)
          toolbar      → sticky,     z-index 1010, top = header h (--fsd-toolbar-h accounts for its own height after render)
          mobile pills → sticky,     z-index 1005, top = header + toolbar
          sidebar      → sticky,     z-index 1,    top = header + toolbar + gap
      -->

      <!-- ── Hero banner ── -->
      <div class="food-store-detail__hero">
        <img
          v-if="store?.banner_url"
          :src="store.banner_url"
          :alt="store.name"
          class="food-store-detail__banner"
        />
        <div v-else class="food-store-detail__banner food-store-detail__banner--placeholder"></div>

        <div class="container position-relative">
          <div class="food-store-detail__summary">
            <div class="food-store-detail__logo-wrap">
              <img
                v-if="store?.logo_url"
                :src="store.logo_url"
                :alt="store.name"
                class="food-store-detail__logo"
              />
              <div v-else class="food-store-detail__logo food-store-detail__logo--placeholder">
                <i class="ri-store-2-fill"></i>
              </div>
              <span
                v-if="store?.is_open !== false"
                class="food-store-detail__open-badge"
              >Open</span>
              <span v-else class="food-store-detail__open-badge food-store-detail__open-badge--closed">Closed</span>
            </div>

            <div class="food-store-detail__info">
              <h1 class="food-store-detail__name">{{ store?.name || storeName }}</h1>
              <p v-if="store?.cuisines?.length" class="food-store-detail__cuisines">
                {{ store.cuisines.map((c) => c.name).join(' · ') }}
              </p>
              <div class="food-store-detail__meta">
                <span v-if="store?.rating != null" class="fsd-chip fsd-chip--star">
                  <i class="ri-star-fill"></i>{{ Number(store.rating).toFixed(1) }}
                  <span v-if="store?.rating_count" class="fsd-chip__sub">({{ store.rating_count }})</span>
                </span>
                <span v-if="store?.estimated_delivery_mins" class="fsd-chip">
                  <i class="ri-e-bike-line"></i>{{ store.estimated_delivery_mins }}–{{ store.estimated_delivery_mins + 10 }} min
                </span>
                <span v-if="store?.distance_km != null" class="fsd-chip">
                  <i class="ri-map-pin-2-line"></i>{{ store.distance_km }} km
                </span>
                <span v-if="store?.min_order_price" class="fsd-chip">
                  <i class="ri-price-tag-3-line"></i>Min ₹{{ Number(store.min_order_price).toFixed(0) }}
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- ── Offer strips ── -->
      <div v-if="offers.length" class="food-store-detail__offers-strip">
        <div class="container">
          <div class="food-store-detail__offers">
            <span v-for="offer in offers" :key="offer.id" class="food-store-detail__offer">
              <i class="ri-coupon-3-fill"></i>
              {{ offer.title }}
              <template v-if="offer.promo_code"> · Use code {{ offer.promo_code }}</template>
            </span>
          </div>
        </div>
      </div>

      <!-- ── Sticky toolbar: search + veg toggle ── -->
      <div class="food-store-detail__toolbar">
        <div class="container">
          <div class="food-store-detail__toolbar-inner">
            <div class="food-store-detail__search-wrap">
              <i class="ri-search-line food-store-detail__search-icon"></i>
              <input
                v-model="menuSearch"
                type="search"
                class="food-store-detail__search"
                placeholder="Search dishes…"
              />
            </div>
            <button
              type="button"
              class="food-store-detail__veg-toggle"
              :class="{ 'is-active': vegOnly }"
              @click="vegOnly = !vegOnly"
            >
              <span class="fsd-veg-square"></span>
              Veg only
            </button>
          </div>
        </div>
      </div>

      <!-- ── Alerts ── -->
      <div class="container mt-3">
        <div v-if="cartMessage" class="fsd-alert fsd-alert--success">
          <i class="ri-checkbox-circle-fill"></i> {{ cartMessage }}
        </div>
        <div v-if="error" class="fsd-alert fsd-alert--danger">
          <i class="ri-error-warning-fill"></i> {{ error }}
        </div>
      </div>

      <!-- ── Loading skeleton ── -->
      <div v-if="loading" class="container py-4">
        <div class="row g-4">
          <div class="col-lg-3 d-none d-lg-block">
            <div class="fsd-sidebar-skeleton">
              <div v-for="n in 6" :key="n" class="fsd-shimmer fsd-sidebar-skeleton__item"></div>
            </div>
          </div>
          <div class="col-lg-9">
            <div v-for="g in 2" :key="g" class="mb-4">
              <div class="fsd-shimmer fsd-skeleton__heading mb-3"></div>
              <div v-for="n in 3" :key="n" class="fsd-skeleton__card fsd-shimmer mb-3"></div>
            </div>
          </div>
        </div>
      </div>

      <!-- ── Main content ── -->
      <template v-else>
        <!-- No results empty state -->
        <div v-if="hasNoResults" class="container py-5">
          <div class="fd-empty-state">
            <div class="fd-empty-state__icon">
              <i class="ri-restaurant-2-line"></i>
            </div>
            <div class="fd-empty-state__title">No dishes found</div>
            <p class="fd-empty-state__text">
              {{ vegOnly ? 'No veg items match your search. Try turning off the veg filter.' : 'Try a different keyword.' }}
            </p>
            <button
              v-if="vegOnly || menuSearch"
              type="button"
              class="btn btn-outline-danger rounded-pill px-4"
              @click="vegOnly = false; menuSearch = ''"
            >
              Clear filters
            </button>
          </div>
        </div>

        <!-- ── Mobile sticky category pills (outside container so sticky works) ── -->
        <div v-if="filteredCategories.length" class="fsd-mobile-pills d-lg-none">
          <div class="fsd-mobile-pills__inner">
            <button
              v-for="cat in filteredCategories"
              :key="cat.id"
              type="button"
              class="fsd-cat-pill"
              :class="{ 'is-active': activeCategoryId === cat.id }"
              @click="scrollToCategory(cat.id)"
            >
              {{ cat.name }}
            </button>
          </div>
        </div>

        <div class="container py-4 py-lg-5">
          <div class="sf-split sf-split--sidebar">

            <!-- ── Left sidebar: category nav (desktop only) ── -->
            <div v-if="filteredCategories.length > 1" class="sf-split__aside">
              <nav class="fsd-sidebar">
                <div class="fsd-sidebar__title">Menu</div>
                <button
                  v-for="cat in filteredCategories"
                  :key="cat.id"
                  type="button"
                  class="fsd-sidebar__item"
                  :class="{ 'is-active': activeCategoryId === cat.id }"
                  @click="scrollToCategory(cat.id)"
                >
                  <span class="fsd-sidebar__item-name">{{ cat.name }}</span>
                  <span class="fsd-sidebar__item-count">{{ cat.items.length }}</span>
                </button>
              </nav>
            </div>

            <!-- ── Right: menu items ── -->
            <div class="sf-split__main">
              <section
                v-for="category in filteredCategories"
                :id="`cat-${category.id}`"
                :key="category.id"
                :data-cat-id="category.id"
                class="fsd-category"
              >
                <div class="fsd-category__header">
                  <h2 class="fsd-category__title">{{ category.name }}</h2>
                  <span class="fsd-category__count">{{ category.items.length }} items</span>
                </div>

                <div class="fsd-menu-list">
                  <div
                    v-for="item in category.items"
                    :key="item.id"
                    class="fsd-item"
                    @click="openItem(item)"
                  >
                    <!-- Badges row -->
                    <div class="fsd-item__badges">
                      <span
                        class="fsd-item__type-badge"
                        :class="item.food_type === 'veg' ? 'is-veg' : 'is-nonveg'"
                        :title="item.food_type === 'veg' ? 'Veg' : 'Non-veg'"
                      ></span>
                      <span v-if="item.is_best_seller" class="fsd-item__tag fsd-item__tag--best">
                        <i class="ri-fire-fill"></i> Bestseller
                      </span>
                      <span v-if="item.is_new" class="fsd-item__tag fsd-item__tag--new">New</span>
                    </div>

                    <div class="fsd-item__body">
                      <!-- Text content -->
                      <div class="fsd-item__content">
                        <div class="fsd-item__name">{{ item.name }}</div>
                        <p v-if="item.description" class="fsd-item__desc">{{ item.description }}</p>
                        <div class="fsd-item__footer">
                          <div class="fsd-item__price">
                            <span v-if="item.has_variants" class="fsd-item__price-from">from </span>
                            ₹{{ Number(item.base_price || 0).toFixed(0) }}
                          </div>
                          <button type="button" class="fsd-item__add-btn" @click.stop="openItem(item)">
                            <i class="ri-add-line"></i> Add
                          </button>
                        </div>
                      </div>

                      <!-- Item image -->
                      <div v-if="item.image_url" class="fsd-item__img-wrap">
                        <img :src="item.image_url" :alt="item.name" class="fsd-item__img" />
                      </div>
                      <div v-else class="fsd-item__img-wrap fsd-item__img-wrap--empty">
                        <i class="ri-restaurant-2-line"></i>
                      </div>
                    </div>
                  </div>
                </div>
              </section>
            </div><!-- /col-lg-9 -->

          </div><!-- /row -->
        </div><!-- /container -->
      </template>
    </div>

    <MenuItemModal :item="selectedItem" @close="closeItem" @added="onItemAdded" />
  </FoodCustomerLayout>
</template>

<style scoped>
/*
  Layout tokens — tweak if the outer header changes.
  --fsd-header-h  = FoodCustomerLayout sticky header height
  --fsd-toolbar-h = our search / veg toolbar height
  --fsd-pills-h   = mobile category pills bar height
*/
.food-store-detail {
  --fsd-header-h:  var(--sf-header-h, 62px);
  --fsd-toolbar-h: 56px;
  --fsd-pills-h:   46px;
}

/* ══════════════════════════════════════════════
   Hero
══════════════════════════════════════════════ */
.food-store-detail__hero {
  position: relative;
  padding-bottom: 3.5rem;
  background: var(--fd-bg, #f8f9fc);
}

.food-store-detail__banner {
  width: 100%;
  height: 240px;
  object-fit: cover;
  display: block;
}

.food-store-detail__banner--placeholder {
  height: 240px;
  background: linear-gradient(135deg, #fff5f5 0%, #fff9f0 50%, #f0f4ff 100%);
}

.food-store-detail__summary {
  display: flex;
  gap: 1.25rem;
  align-items: flex-end;
  margin-top: -52px;
  padding: 1.25rem 1.5rem;
  background: var(--fd-surface, #fff);
  border-radius: 20px;
  box-shadow: 0 4px 24px rgba(0, 0, 0, 0.1);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.07));
}

.food-store-detail__logo-wrap {
  position: relative;
  flex-shrink: 0;
}

.food-store-detail__logo {
  width: 84px;
  height: 84px;
  border-radius: 16px;
  object-fit: cover;
  border: 3px solid #fff;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.12);
  margin-top: -44px;
  display: block;
  background: #fff;
}

.food-store-detail__logo--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--fd-primary-soft, rgba(226, 55, 68, 0.08));
  color: var(--fd-primary, #e23744);
  font-size: 2rem;
}

.food-store-detail__open-badge {
  position: absolute;
  bottom: -8px;
  left: 50%;
  transform: translateX(-50%);
  padding: 2px 8px;
  border-radius: 20px;
  background: #16a34a;
  color: #fff;
  font-size: 0.65rem;
  font-weight: 700;
  letter-spacing: 0.03em;
  white-space: nowrap;
}

.food-store-detail__open-badge--closed {
  background: #dc2626;
}

.food-store-detail__info {
  flex: 1;
  min-width: 0;
  padding-bottom: 0.25rem;
}

.food-store-detail__name {
  font-size: 1.45rem;
  font-weight: 800;
  letter-spacing: -0.025em;
  margin: 0 0 0.2rem;
  color: var(--fd-text, #1a1a2e);
}

.food-store-detail__cuisines {
  font-size: 0.825rem;
  color: var(--fd-text-muted, #6b7280);
  margin: 0 0 0.6rem;
}

.food-store-detail__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}

/* chips in the hero */
.fsd-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.3rem 0.75rem;
  background: var(--fd-bg, #f3f4f6);
  border-radius: 999px;
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--fd-text, #1a1a2e);
  border: 1px solid var(--fd-border, rgba(15,23,42,0.08));
}

.fsd-chip i {
  font-size: 0.85rem;
  color: var(--fd-text-muted, #6b7280);
}

.fsd-chip--star {
  background: #fffbeb;
  border-color: #fbbf24;
  color: #92400e;
}

.fsd-chip--star i {
  color: #f59e0b;
}

.fsd-chip__sub {
  font-weight: 400;
  font-size: 0.72rem;
  color: var(--fd-text-muted, #6b7280);
}

/* ══════════════════════════════════════════════
   Offer strip
══════════════════════════════════════════════ */
.food-store-detail__offers-strip {
  background: var(--fd-surface, #fff);
  border-bottom: 1px solid var(--fd-border, rgba(15,23,42,0.06));
  padding: 0.6rem 0;
}

.food-store-detail__offers {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.food-store-detail__offer {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.35rem 0.85rem;
  background: rgba(226, 55, 68, 0.07);
  color: var(--fd-primary, #e23744);
  font-size: 0.78rem;
  font-weight: 600;
  border-radius: 999px;
  border: 1px dashed rgba(226, 55, 68, 0.3);
}

/* ══════════════════════════════════════════════
   Sticky toolbar
   Sits just below the main layout header (z-index 1010 < header z-index 1020).
   top = header height so it sticks right below it.
══════════════════════════════════════════════ */
.food-store-detail__toolbar {
  position: sticky;
  top: var(--fsd-header-h, 62px);
  z-index: 1010;
  background: rgba(255, 255, 255, 0.95);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  padding: 0.6rem 0;
}

.food-store-detail__toolbar-inner {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.food-store-detail__search-wrap {
  position: relative;
  flex: 1;
}

.food-store-detail__search-icon {
  position: absolute;
  left: 0.85rem;
  top: 50%;
  transform: translateY(-50%);
  color: var(--fd-text-muted, #9ca3af);
  font-size: 1rem;
  pointer-events: none;
}

.food-store-detail__search {
  width: 100%;
  padding: 0.6rem 1rem 0.6rem 2.5rem;
  border: 1.5px solid var(--fd-border, rgba(15, 23, 42, 0.1));
  border-radius: 999px;
  background: var(--fd-bg, #f3f4f6);
  font-size: 0.875rem;
  outline: none;
  transition: all 0.15s ease;
}

.food-store-detail__search:focus {
  border-color: rgba(226, 55, 68, 0.45);
  background: #fff;
  box-shadow: 0 0 0 3px rgba(226, 55, 68, 0.08);
}

.food-store-detail__veg-toggle {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.6rem 1rem;
  border: 1.5px solid var(--fd-border, rgba(15, 23, 42, 0.1));
  border-radius: 999px;
  background: var(--fd-bg, #f3f4f6);
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
  color: var(--fd-text-muted, #374151);
  transition: all 0.18s ease;
}

.food-store-detail__veg-toggle.is-active {
  background: rgba(22, 163, 74, 0.08);
  border-color: #16a34a;
  color: #15803d;
}

.fsd-veg-square {
  display: inline-block;
  width: 13px;
  height: 13px;
  border-radius: 3px;
  border: 2px solid #16a34a;
  background: transparent;
  position: relative;
  flex-shrink: 0;
}

.food-store-detail__veg-toggle.is-active .fsd-veg-square {
  background: #16a34a;
}

/* ══════════════════════════════════════════════
   Alerts
══════════════════════════════════════════════ */
.fsd-alert {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  font-size: 0.875rem;
  font-weight: 500;
  margin-bottom: 0.75rem;
}

.fsd-alert--success {
  background: rgba(22, 163, 74, 0.08);
  border: 1px solid rgba(22, 163, 74, 0.25);
  color: #15803d;
}

.fsd-alert--danger {
  background: rgba(226, 55, 68, 0.08);
  border: 1px solid rgba(226, 55, 68, 0.25);
  color: var(--fd-primary, #e23744);
}

/* ══════════════════════════════════════════════
   Loading skeletons
══════════════════════════════════════════════ */
@keyframes shimmer {
  0% { background-position: -600px 0; }
  100% { background-position: 600px 0; }
}

.fsd-shimmer {
  background: linear-gradient(90deg, #f0f0f0 25%, #e8e8e8 50%, #f0f0f0 75%);
  background-size: 600px 100%;
  animation: shimmer 1.4s infinite linear;
  border-radius: 10px;
}

.fsd-sidebar-skeleton {
  padding: 1rem;
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
}

.fsd-sidebar-skeleton__item {
  height: 38px;
  border-radius: 10px;
}

.fsd-skeleton__heading {
  height: 22px;
  width: 40%;
  border-radius: 8px;
}

.fsd-skeleton__card {
  height: 100px;
  border-radius: 14px;
}

/* ══════════════════════════════════════════════
   Mobile sticky category pills bar
   Sits just below the toolbar (top = header + toolbar).
══════════════════════════════════════════════ */
.fsd-mobile-pills {
  position: sticky;
  top: calc(var(--fsd-header-h, 62px) + var(--fsd-toolbar-h, 56px));
  z-index: 1005;
  background: rgba(255, 255, 255, 0.96);
  backdrop-filter: blur(10px);
  -webkit-backdrop-filter: blur(10px);
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.07));
}

.fsd-mobile-pills__inner {
  display: flex;
  gap: 0.5rem;
  overflow-x: auto;
  padding: 0.55rem 1rem;
  scrollbar-width: none;
}

.fsd-mobile-pills__inner::-webkit-scrollbar { display: none; }

/* ══════════════════════════════════════════════
   Sticky left sidebar (desktop)
   top = header + toolbar + a small gap
══════════════════════════════════════════════ */
.fsd-sidebar {
  position: sticky;
  top: calc(var(--fsd-header-h, 62px) + var(--fsd-toolbar-h, 56px) + 1rem);
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: 18px;
  overflow: hidden;
  max-height: calc(100vh - 100px);
  overflow-y: auto;
  scrollbar-width: thin;
  scrollbar-color: rgba(15,23,42,0.08) transparent;
}

.fsd-sidebar::-webkit-scrollbar {
  width: 4px;
}

.fsd-sidebar::-webkit-scrollbar-thumb {
  background: rgba(15, 23, 42, 0.12);
  border-radius: 4px;
}

.fsd-sidebar__title {
  padding: 0.85rem 1.1rem 0.65rem;
  font-size: 0.7rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--fd-text-muted, #6b7280);
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.07));
}

.fsd-sidebar__item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  padding: 0.75rem 1.1rem;
  border: none;
  background: none;
  text-align: left;
  font-size: 0.85rem;
  font-weight: 500;
  color: var(--fd-text, #374151);
  cursor: pointer;
  border-left: 3px solid transparent;
  transition: all 0.15s ease;
  gap: 0.5rem;
}

.fsd-sidebar__item:hover {
  background: rgba(226, 55, 68, 0.04);
  color: var(--fd-primary, #e23744);
}

.fsd-sidebar__item.is-active {
  background: rgba(226, 55, 68, 0.06);
  border-left-color: var(--fd-primary, #e23744);
  color: var(--fd-primary, #e23744);
  font-weight: 700;
}

.fsd-sidebar__item-name {
  flex: 1;
  line-height: 1.3;
}

.fsd-sidebar__item-count {
  flex-shrink: 0;
  font-size: 0.7rem;
  font-weight: 600;
  background: var(--fd-bg, #f3f4f6);
  border-radius: 999px;
  padding: 1px 7px;
  color: var(--fd-text-muted, #6b7280);
}

.fsd-sidebar__item.is-active .fsd-sidebar__item-count {
  background: rgba(226, 55, 68, 0.12);
  color: var(--fd-primary, #e23744);
}

/* ══════════════════════════════════════════════
   Category pill chip (used in mobile pills bar)
══════════════════════════════════════════════ */
.fsd-cat-pill {
  display: inline-flex;
  align-items: center;
  padding: 0.4rem 1rem;
  border: 1.5px solid var(--fd-border, rgba(15, 23, 42, 0.1));
  border-radius: 999px;
  background: var(--fd-bg, #f3f4f6);
  font-size: 0.8rem;
  font-weight: 500;
  white-space: nowrap;
  cursor: pointer;
  color: var(--fd-text, #374151);
  transition: all 0.15s ease;
}

.fsd-cat-pill.is-active,
.fsd-cat-pill:hover {
  background: var(--fd-primary, #e23744);
  border-color: var(--fd-primary, #e23744);
  color: #fff;
}

/* ══════════════════════════════════════════════
   Category section
══════════════════════════════════════════════ */
.fsd-category {
  margin-bottom: 2.5rem;
  /* mobile: clear header + toolbar + pills + small gap */
  scroll-margin-top: calc(var(--fsd-header-h, 62px) + var(--fsd-toolbar-h, 56px) + var(--fsd-pills-h, 46px) + 8px);
}

@media (min-width: 992px) {
  .fsd-category {
    /* desktop: clear header + toolbar + small gap (no pills bar) */
    scroll-margin-top: calc(var(--fsd-header-h, 62px) + var(--fsd-toolbar-h, 56px) + 12px);
  }
}

.fsd-category__header {
  display: flex;
  align-items: baseline;
  gap: 0.75rem;
  margin-bottom: 1rem;
  padding-bottom: 0.6rem;
  border-bottom: 2px solid var(--fd-border, rgba(15, 23, 42, 0.07));
}

.fsd-category__title {
  font-size: 1.15rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  margin: 0;
  color: var(--fd-text, #1a1a2e);
}

.fsd-category__count {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fd-text-muted, #9ca3af);
}

/* ══════════════════════════════════════════════
   Menu item card
══════════════════════════════════════════════ */
.fsd-menu-list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 380px), 1fr));
  column-gap: clamp(1rem, 2vw, 2rem);
  row-gap: 0;
}

.fsd-item {
  padding: 1rem 0;
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.07));
  cursor: pointer;
  transition: background 0.12s ease;
  border-radius: 4px;
}

.fsd-item:last-child {
  border-bottom: none;
}

.fsd-item:hover {
  background: rgba(226, 55, 68, 0.02);
}

.fsd-item__badges {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.5rem;
}

/* Veg / Non-veg square indicator (Swiggy/Zomato style) */
.fsd-item__type-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 16px;
  height: 16px;
  border-radius: 4px;
  flex-shrink: 0;
  position: relative;
}

.fsd-item__type-badge.is-veg {
  border: 2px solid #16a34a;
}

.fsd-item__type-badge.is-nonveg {
  border: 2px solid #dc2626;
}

.fsd-item__type-badge::after {
  content: '';
  width: 7px;
  height: 7px;
  border-radius: 50%;
  display: block;
}

.fsd-item__type-badge.is-veg::after {
  background: #16a34a;
}

.fsd-item__type-badge.is-nonveg::after {
  background: #dc2626;
}

/* Bestseller / New tags */
.fsd-item__tag {
  display: inline-flex;
  align-items: center;
  gap: 0.2rem;
  padding: 2px 8px;
  border-radius: 5px;
  font-size: 0.68rem;
  font-weight: 700;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.fsd-item__tag--best {
  background: #fff7e6;
  color: #b45309;
  border: 1px solid #fcd34d;
}

.fsd-item__tag--best i {
  color: #f59e0b;
}

.fsd-item__tag--new {
  background: rgba(99, 102, 241, 0.08);
  color: #4338ca;
  border: 1px solid rgba(99, 102, 241, 0.25);
}

/* Item body: text left, image right */
.fsd-item__body {
  display: flex;
  gap: 1rem;
  align-items: flex-start;
}

.fsd-item__content {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 0.3rem;
}

.fsd-item__name {
  font-size: 0.975rem;
  font-weight: 700;
  color: var(--fd-text, #111827);
  line-height: 1.3;
}

.fsd-item__desc {
  font-size: 0.78rem;
  color: var(--fd-text-muted, #6b7280);
  margin: 0;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  line-height: 1.5;
}

.fsd-item__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin-top: 0.5rem;
}

.fsd-item__price {
  font-size: 0.975rem;
  font-weight: 800;
  color: var(--fd-text, #111827);
}

.fsd-item__price-from {
  font-weight: 400;
  font-size: 0.78rem;
  color: var(--fd-text-muted, #6b7280);
}

.fsd-item__add-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.4rem 1rem;
  border: 1.5px solid var(--fd-primary, #e23744);
  border-radius: 999px;
  background: #fff;
  color: var(--fd-primary, #e23744);
  font-size: 0.8rem;
  font-weight: 700;
  cursor: pointer;
  transition: all 0.15s ease;
  white-space: nowrap;
}

.fsd-item__add-btn:hover,
.fsd-item:hover .fsd-item__add-btn {
  background: var(--fd-primary, #e23744);
  color: #fff;
}

/* Item image */
.fsd-item__img-wrap {
  width: 110px;
  height: 95px;
  border-radius: 14px;
  overflow: hidden;
  flex-shrink: 0;
  position: relative;
  background: var(--fd-bg, #f3f4f6);
}

.fsd-item__img-wrap--empty {
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--fd-text-muted, #d1d5db);
  font-size: 2rem;
}

.fsd-item__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

/* ── Responsive tweaks ── */
@media (max-width: 575px) {
  .food-store-detail__summary {
    gap: 0.85rem;
    padding: 1rem;
    margin-top: -44px;
  }

  .food-store-detail__logo {
    width: 70px;
    height: 70px;
    margin-top: -36px;
    border-radius: 12px;
  }

  .food-store-detail__name {
    font-size: 1.2rem;
  }

  .fsd-item__img-wrap {
    width: 86px;
    height: 80px;
    border-radius: 10px;
  }
}
</style>
