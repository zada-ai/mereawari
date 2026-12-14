<script>
import { Link } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../../Components/FoodCustomerLayout.vue';
import FoodPromoPicker from '../../../Components/FoodPromoPicker.vue';
import { useFoodCart } from '../../../composables/useFoodCart.js';
import { useFoodLocation } from '../../../composables/useFoodLocation.js';

export default {
  components: {
    Link,
    FoodCustomerLayout,
    FoodPromoPicker,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
  },
  setup(props) {
    const { location, hasLocation, saveLocation, foodGet } = useFoodLocation(props.savedLocation);
    const { fetchCart, updateCartItem, removeCartItem, clearCart, applyPromo, listPromos } = useFoodCart();

    return {
      location,
      hasLocation,
      saveLocation,
      foodGet,
      fetchCart,
      updateCartItem,
      removeCartItem,
      clearCart,
      applyPromo,
      listPromos,
    };
  },
  data() {
    return {
      loading: true,
      saving: false,
      error: '',
      cart: null,
      // Promo state
      promoInput: '',
      appliedPromoCode: null,
      promoDiscount: 0,
      promoError: '',
      promoLoading: false,
    };
  },
  computed: {
    cartTotal() {
      return Math.max(0, (this.cart?.subtotal || 0) - this.promoDiscount);
    },
  },
  mounted() {
    this.loadCart();
    // Fix banner deep-link: banners point to /food-delivery/cart?promo=CODE
    // (Some older links may also use /food-delivery/order/cart?promo=CODE)
    const params = new URLSearchParams(window.location.search);
    const promoFromUrl = params.get('promo');
    if (promoFromUrl) {
      this.promoInput = promoFromUrl.toUpperCase();
    }
    // Also restore promo from sessionStorage if returning from checkout
    const stored = sessionStorage.getItem('food_promo');
    if (stored) {
      try {
        const { code, discount } = JSON.parse(stored);
        this.appliedPromoCode = code;
        this.promoDiscount = discount;
        this.promoInput = code;
      } catch (_) {}
    }
  },
  methods: {
    async onLocationSet(payload) {
      await this.saveLocation(payload);
    },
    async loadCart() {
      this.loading = true;
      this.error = '';

      try {
        this.cart = await this.fetchCart();
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load cart.';
      } finally {
        this.loading = false;
      }
    },
    async changeQuantity(line, delta) {
      const quantity = line.quantity + delta;
      this.saving = true;

      try {
        this.cart = quantity < 1
          ? await this.removeCartItem(line.id)
          : await this.updateCartItem(line.id, quantity);
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to update cart.';
      } finally {
        this.saving = false;
      }
    },
    async removeLine(line) {
      this.saving = true;

      try {
        this.cart = await this.removeCartItem(line.id);
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to remove item.';
      } finally {
        this.saving = false;
      }
    },
    async emptyCart() {
      this.saving = true;

      try {
        this.cart = await this.clearCart();
        this.removePromo();
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to clear cart.';
      } finally {
        this.saving = false;
      }
    },
    async submitPromo() {
      await this.submitPromoCode(this.promoInput);
    },
    async submitPromoCode(rawCode) {
      const code = String(rawCode || '').trim().toUpperCase();
      if (!code) return;
      this.promoInput = code;
      this.promoLoading = true;
      this.promoError = '';
      try {
        const result = await this.applyPromo(code);
        this.appliedPromoCode = result.promo_code;
        this.promoDiscount = result.discount_amount;
        // Persist for checkout page
        sessionStorage.setItem('food_promo', JSON.stringify({ code: result.promo_code, discount: result.discount_amount }));
      } catch (e) {
        const errors = e.response?.data?.errors;
        this.promoError = errors?.promo_code?.[0] || e.response?.data?.message || 'Invalid promo code.';
        this.appliedPromoCode = null;
        this.promoDiscount = 0;
        sessionStorage.removeItem('food_promo');
      } finally {
        this.promoLoading = false;
      }
    },
    removePromo() {
      this.appliedPromoCode = null;
      this.promoDiscount = 0;
      this.promoInput = '';
      this.promoError = '';
      sessionStorage.removeItem('food_promo');
    },
    goToCheckout() {
      // Ensure promo is persisted before navigating
      if (this.appliedPromoCode) {
        sessionStorage.setItem('food_promo', JSON.stringify({ code: this.appliedPromoCode, discount: this.promoDiscount }));
      }
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    title="Your cart"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="food-cart__header">
        <div>
          <h1 class="fd-page-hero__title mb-0">Your cart</h1>
          <p v-if="cart?.items?.length" class="fd-page-hero__subtitle mb-0 mt-1">
            {{ cart.item_count }} {{ cart.item_count === 1 ? 'item' : 'items' }}
          </p>
        </div>
        <button
          v-if="cart?.items?.length"
          type="button"
          class="food-cart__clear-btn"
          :disabled="saving"
          @click="emptyCart"
        >
          <i class="ri-delete-bin-line"></i> Clear cart
        </button>
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>
      <div v-if="loading" class="text-center py-5">
        <div class="spinner-border text-primary" role="status"></div>
        <p class="text-muted mt-3 mb-0">Loading cart…</p>
      </div>

      <div v-else-if="cart?.items?.length" class="sf-split">
        <div class="sf-split__main">
        <div class="food-cart__store-card">
          <img v-if="cart.store?.logo_url" :src="cart.store.logo_url" alt="" class="food-cart__store-logo" />
          <div v-else class="food-cart__store-logo food-cart__store-logo--placeholder">
            <i class="ri-store-2-line"></i>
          </div>
          <div class="flex-grow-1">
            <div class="food-cart__store-name">{{ cart.store?.name }}</div>
            <Link :href="`/food-delivery/restaurants/${cart.store?.slug}`" class="food-cart__add-more">
              <i class="ri-add-line"></i> Add more items
            </Link>
          </div>
        </div>

        <div class="food-cart__items">
          <div v-for="line in cart.items" :key="line.id" class="food-cart__line">
            <img v-if="line.image_url" :src="line.image_url" :alt="line.name" class="food-cart__line-image" />
            <div v-else class="food-cart__line-image food-cart__line-image--placeholder">
              <i class="ri-restaurant-line"></i>
            </div>
            <div class="food-cart__line-body">
              <div class="food-cart__line-name">{{ line.name }}</div>
              <div v-if="line.variant_labels?.length" class="food-cart__line-meta">{{ line.variant_labels.join(', ') }}</div>
              <div v-if="line.addon_labels?.length" class="food-cart__line-meta">{{ line.addon_labels.join(', ') }}</div>
              <div class="food-cart__line-footer">
                <div class="food-cart__qty">
                  <button type="button" :disabled="saving" @click="changeQuantity(line, -1)">
                    <i class="ri-subtract-line"></i>
                  </button>
                  <span>{{ line.quantity }}</span>
                  <button type="button" :disabled="saving" @click="changeQuantity(line, 1)">
                    <i class="ri-add-line"></i>
                  </button>
                </div>
                <div class="food-cart__line-price">₹{{ Number(line.line_total).toFixed(0) }}</div>
              </div>
            </div>
            <button type="button" class="food-cart__remove" :disabled="saving" @click="removeLine(line)">
              <i class="ri-close-line"></i>
            </button>
          </div>
        </div>
        </div>

        <div class="sf-split__aside sf-split__aside--sticky">
        <!-- Promo code picker -->
        <div class="food-cart__promo">
          <FoodPromoPicker
            :applied-code="appliedPromoCode"
            :discount="promoDiscount"
            :error="promoError"
            :loading="promoLoading"
            :list-promos="listPromos"
            @apply="submitPromoCode"
            @remove="removePromo"
          />
        </div>

        <div class="food-cart__summary">
          <div class="food-cart__summary-row">
            <span>Subtotal</span>
            <span>₹{{ Number(cart.subtotal).toFixed(0) }}</span>
          </div>
          <div v-if="promoDiscount > 0" class="food-cart__summary-row food-cart__summary-row--discount">
            <span>Discount ({{ appliedPromoCode }})</span>
            <span>−₹{{ Number(promoDiscount).toFixed(0) }}</span>
          </div>
          <div class="food-cart__summary-divider"></div>
          <div class="food-cart__summary-row">
            <span class="fw-bold">Total</span>
            <span class="food-cart__summary-total">₹{{ Number(cartTotal).toFixed(0) }}</span>
          </div>
          <Link href="/food-delivery/checkout" class="food-cart__checkout-btn" @click="goToCheckout">
            Proceed to checkout
          </Link>
        </div>
        </div>
      </div>

      <div v-else class="fd-empty-state">
        <div class="fd-empty-state__icon"><i class="ri-shopping-bag-3-line"></i></div>
        <div class="fd-empty-state__title">Your cart is empty</div>
        <p class="fd-empty-state__text">Looks like you haven't added anything yet. Explore restaurants near you!</p>
        <Link href="/food-delivery/restaurants" class="btn btn-primary rounded-pill px-4">Browse restaurants</Link>
      </div>
    </div>
  </FoodCustomerLayout>
</template>

<style scoped>
.food-cart__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
  margin-bottom: 1.75rem;
}

.food-cart__clear-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  border: none;
  background: none;
  color: var(--fd-primary, #e23744);
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  padding: 0.5rem;
}

.food-cart__store-card {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 1rem 1.25rem;
  background: var(--fd-surface, #fff);
  border-radius: var(--fd-radius-md, 14px);
  box-shadow: var(--fd-shadow-sm);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  margin-bottom: 1rem;
}

.food-cart__store-logo {
  width: 52px;
  height: 52px;
  border-radius: 12px;
  object-fit: cover;
  flex-shrink: 0;
}

.food-cart__store-logo--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--fd-primary-soft, rgba(226, 55, 68, 0.1));
  color: var(--fd-primary, #e23744);
  font-size: 1.25rem;
}

.food-cart__store-name {
  font-weight: 700;
  font-size: 1rem;
}

.food-cart__add-more {
  font-size: 0.8rem;
  font-weight: 600;
  color: var(--fd-primary, #e23744);
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  gap: 0.2rem;
}

.food-cart__items {
  background: var(--fd-surface, #fff);
  border-radius: var(--fd-radius-md, 14px);
  box-shadow: var(--fd-shadow-sm);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  overflow: hidden;
  margin-bottom: 1rem;
}

.food-cart__line {
  display: flex;
  gap: 1rem;
  padding: 1.25rem;
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  align-items: flex-start;
}

.food-cart__line:last-child {
  border-bottom: none;
}

.food-cart__line-image {
  width: 72px;
  height: 72px;
  border-radius: var(--fd-radius-sm, 10px);
  object-fit: cover;
  flex-shrink: 0;
}

.food-cart__line-image--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--fd-bg, #f8f9fc);
  color: var(--fd-text-muted, #6b7280);
  font-size: 1.5rem;
}

.food-cart__line-body {
  flex: 1;
  min-width: 0;
}

.food-cart__line-name {
  font-weight: 600;
  margin-bottom: 0.2rem;
}

.food-cart__line-meta {
  font-size: 0.75rem;
  color: var(--fd-text-muted, #6b7280);
}

.food-cart__line-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 0.75rem;
}

.food-cart__qty {
  display: flex;
  align-items: center;
  gap: 0;
  border: 1px solid var(--fd-primary, #e23744);
  border-radius: var(--fd-radius-sm, 10px);
  overflow: hidden;
}

.food-cart__qty button {
  width: 32px;
  height: 32px;
  border: none;
  background: var(--fd-primary-soft, rgba(226, 55, 68, 0.1));
  color: var(--fd-primary, #e23744);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
}

.food-cart__qty span {
  min-width: 32px;
  text-align: center;
  font-weight: 700;
  font-size: 0.875rem;
}

.food-cart__line-price {
  font-weight: 700;
  font-size: 1rem;
}

.food-cart__remove {
  border: none;
  background: none;
  color: var(--fd-text-muted, #6b7280);
  cursor: pointer;
  padding: 0.25rem;
  font-size: 1.1rem;
  flex-shrink: 0;
}

.food-cart__remove:hover {
  color: var(--fd-primary, #e23744);
}

.food-cart__summary {
  background: var(--fd-surface, #fff);
  border-radius: var(--fd-radius-md, 14px);
  box-shadow: var(--fd-shadow-sm);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  padding: 1.25rem;
}

.food-cart__summary-row {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
  font-size: 0.95rem;
  color: var(--fd-text-muted, #6b7280);
}

.food-cart__summary-total {
  font-size: 1.5rem;
  font-weight: 800;
  color: var(--fd-text, #1a1a2e);
}

.food-cart__promo {
  background: var(--fd-surface, #fff);
  border-radius: var(--fd-radius-md, 14px);
  box-shadow: var(--fd-shadow-sm);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  padding: 1rem 1.25rem;
  margin-bottom: 1rem;
}

.food-cart__promo-form {
  display: flex;
  gap: 0.5rem;
}

.food-cart__promo-input {
  flex: 1;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.12));
  border-radius: var(--fd-radius-sm, 10px);
  padding: 0.55rem 0.9rem;
  font-size: 0.9rem;
  font-weight: 600;
  outline: none;
  letter-spacing: 0.05em;
}

.food-cart__promo-input:focus {
  border-color: rgba(226, 55, 68, 0.4);
}

.food-cart__promo-btn {
  padding: 0.55rem 1.1rem;
  border: none;
  border-radius: var(--fd-radius-sm, 10px);
  background: var(--fd-primary, #e23744);
  color: #fff;
  font-size: 0.875rem;
  font-weight: 700;
  cursor: pointer;
  white-space: nowrap;
}

.food-cart__promo-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.food-cart__promo-applied {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
}

.food-cart__promo-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.4rem 0.9rem;
  background: rgba(34, 197, 94, 0.1);
  border: 1px solid rgba(34, 197, 94, 0.3);
  border-radius: var(--fd-radius-pill);
  color: #16a34a;
  font-size: 0.875rem;
}

.food-cart__promo-remove {
  border: none;
  background: none;
  color: var(--fd-text-muted, #6b7280);
  cursor: pointer;
  font-size: 1rem;
  padding: 0.25rem;
}

.food-cart__promo-error {
  margin-top: 0.5rem;
  font-size: 0.8rem;
  color: var(--fd-primary, #e23744);
}

.food-cart__summary-row--discount {
  color: #16a34a;
  font-weight: 600;
}

.food-cart__summary-divider {
  border-top: 1px dashed var(--fd-border, rgba(15, 23, 42, 0.1));
  margin: 0.75rem 0;
}

.food-cart__checkout-btn {
  display: block;
  width: 100%;
  padding: 0.85rem;
  border: none;
  border-radius: var(--fd-radius-pill);
  background: var(--fd-primary, #e23744);
  color: #fff;
  font-size: 1rem;
  font-weight: 700;
  text-align: center;
  text-decoration: none;
  cursor: pointer;
}
</style>
