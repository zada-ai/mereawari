<script>
import { Link } from '@inertiajs/vue3';
import GroceryCustomerLayout from '../../../Components/GroceryCustomerLayout.vue';
import { useGroceryCart } from '../../../composables/useGroceryCart.js';
import { useGroceryLocation } from '../../../composables/useGroceryLocation.js';

export default {
  components: {
    Link,
    GroceryCustomerLayout,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
  },
  setup(props) {
    const { fetchCart, updateCartItem, removeCartItem, clearCart } = useGroceryCart();
    const { location, saveLocation } = useGroceryLocation(props.savedLocation);

    return { fetchCart, updateCartItem, removeCartItem, clearCart, location, saveLocation };
  },
  data() {
    return {
      loading: false,
      error: '',
      updatingItemId: null,
      cart: {
        store: null,
        items: [],
        subtotal: 0,
        item_count: 0,
        min_order_value: 0,
      },
    };
  },
  computed: {
    meetsMinimumOrder() {
      return this.cart.subtotal >= (this.cart.min_order_value || 0);
    },
    amountToMinimum() {
      return Math.max(0, (this.cart.min_order_value || 0) - this.cart.subtotal);
    },
  },
  mounted() {
    this.loadCart();
  },
  methods: {
    async onLocationSet(payload) {
      try {
        await this.saveLocation(payload);
      } catch (e) {
        this.error = 'Could not save your location. Please try again.';
      }
    },
    async loadCart() {
      this.loading = true;
      this.error = '';

      try {
        this.cart = await this.fetchCart();
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load your cart.';
      } finally {
        this.loading = false;
      }
    },
    async changeQuantity(item, delta) {
      const quantity = item.quantity + delta;

      if (quantity < 1 || this.updatingItemId) {
        return;
      }

      this.updatingItemId = item.id;

      try {
        this.cart = await this.updateCartItem(item.id, quantity);
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to update quantity.';
      } finally {
        this.updatingItemId = null;
      }
    },
    async removeItem(item) {
      this.updatingItemId = item.id;

      try {
        this.cart = await this.removeCartItem(item.id);
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to remove item.';
      } finally {
        this.updatingItemId = null;
      }
    },
  },
};
</script>

<template>
  <GroceryCustomerLayout
    title="Your cart"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="gc-page-hero">
        <h1 class="gc-page-hero__title">Your cart</h1>
        <p v-if="cart.store" class="gc-page-hero__subtitle">Items from {{ cart.store.name }}</p>
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <div v-if="loading" class="text-center text-muted py-5">Loading your cart…</div>

      <div v-else-if="cart.items.length" class="sf-split">
        <div class="sf-split__main">
        <div class="gc-cart-list">
          <div v-for="item in cart.items" :key="item.id" class="gc-cart-line">
            <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="gc-cart-line__image" />
            <div class="gc-cart-line__body">
              <h4 class="gc-cart-line__name">{{ item.name }}</h4>
              <p class="gc-cart-line__unit">{{ item.unit_of_measure }} · ₹{{ item.unit_price }} each</p>
              <p v-if="!item.in_stock" class="text-danger small mb-0">No longer in stock</p>
            </div>
            <div class="gc-cart-line__qty">
              <button type="button" class="gc-qty-btn" :disabled="updatingItemId === item.id" @click="changeQuantity(item, -1)">−</button>
              <span>{{ item.quantity }}</span>
              <button type="button" class="gc-qty-btn" :disabled="updatingItemId === item.id" @click="changeQuantity(item, 1)">+</button>
            </div>
            <div class="gc-cart-line__total">₹{{ item.line_total }}</div>
            <button type="button" class="gc-cart-line__remove" :disabled="updatingItemId === item.id" @click="removeItem(item)">
              <i class="ri-delete-bin-line"></i>
            </button>
          </div>
        </div>

        </div>

        <div class="sf-split__aside sf-split__aside--sticky">
          <div class="gc-cart-summary">
          <div class="gc-cart-summary__row">
            <span>Subtotal</span>
            <strong>₹{{ cart.subtotal }}</strong>
          </div>
          <p v-if="!meetsMinimumOrder" class="text-danger small mb-3">
            Add ₹{{ amountToMinimum }} more to reach the ₹{{ cart.min_order_value }} minimum order value.
          </p>
          <Link
            href="/grocery-delivery/checkout"
            class="btn btn-primary w-100"
            :class="{ disabled: !meetsMinimumOrder }"
            :tabindex="!meetsMinimumOrder ? -1 : null"
            :aria-disabled="!meetsMinimumOrder"
          >
            Proceed to checkout
          </Link>
        </div>
        </div>
      </div>

      <div v-else class="gc-empty-state">
        <div class="gc-empty-state__icon"><i class="ri-shopping-basket-2-line"></i></div>
        <div class="gc-empty-state__title">Your cart is empty</div>
        <p class="gc-empty-state__text">Browse stores and add items to get started.</p>
        <Link href="/grocery-delivery/stores" class="btn btn-primary rounded-pill px-4">Browse stores</Link>
      </div>
    </div>
  </GroceryCustomerLayout>
</template>
