<script>
import { Head, router } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../../Components/FoodCustomerLayout.vue';
import FoodGatewayGrid from '../../../Components/FoodGatewayGrid.vue';
import FoodPromoPicker from '../../../Components/FoodPromoPicker.vue';
import { useFoodCart } from '../../../composables/useFoodCart.js';
import { useFoodCheckout } from '../../../composables/useFoodCheckout.js';
import { useFoodLocation } from '../../../composables/useFoodLocation.js';

export default {
  components: {
    Head,
    FoodCustomerLayout,
    FoodGatewayGrid,
    FoodPromoPicker,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    walletBalance: Number,
    cartSubtotal: Number,
    cartItemCount: Number,
    cancellationFeeDue: { type: Number, default: 0 },
    cashAllowed: { type: Boolean, default: true },
    cashBlockMessage: { type: String, default: null },
  },
  setup(props) {
    const { location, hasLocation, saveLocation } = useFoodLocation(props.savedLocation);
    const { fetchCart, applyPromo, listPromos } = useFoodCart();
    const { placeOrder, fetchPaymentGateways } = useFoodCheckout();

    return {
      location,
      hasLocation,
      saveLocation,
      fetchCart,
      applyPromo,
      listPromos,
      placeOrder,
      fetchPaymentGateways,
    };
  },
  data() {
    return {
      loading: true,
      submitting: false,
      error: '',
      cart: null,
      paymentMethod: 'cash',
      notes: '',
      gateways: [],
      pendingOrder: null,
      showGatewayStep: false,
      // Promo (read from sessionStorage set on cart page)
      appliedPromoCode: null,
      promoDiscount: 0,
      promoError: '',
      promoLoading: false,
    };
  },
  computed: {
    authUser() {
      return this.$page?.props?.auth?.user || null;
    },
    canUseCash() {
      return this.cashAllowed !== false && Number(this.cancellationFeeDue || 0) <= 0;
    },
    canUseWallet() {
      return Number(this.walletBalance || 0) >= Number(this.orderTotal || 0) &&
        Number(this.orderTotal || 0) > 0;
    },
    subtotal() {
      return Number(this.cart?.subtotal || this.cartSubtotal || 0);
    },
    deliveryFee() {
      return Number(this.cart?.delivery_fee || 0);
    },
    orderTotal() {
      return Math.max(0, this.subtotal + this.deliveryFee - this.promoDiscount);
    },
  },
  watch: {
    canUseWallet(canUse) {
      if (!canUse && this.paymentMethod === 'wallet') {
        this.paymentMethod = this.canUseCash ? 'cash' : 'online';
      }
    },
    canUseCash(canUse) {
      if (!canUse && this.paymentMethod === 'cash') {
        this.paymentMethod = this.canUseWallet ? 'wallet' : 'online';
      }
    },
  },
  async mounted() {
    await this.loadCart();
    // Restore promo from cart page
    try {
      const stored = sessionStorage.getItem('food_promo');
      if (stored) {
        const { code, discount } = JSON.parse(stored);
        this.appliedPromoCode = code;
        this.promoDiscount = discount;
      }
    } catch (_) {}
    try {
      this.gateways = await this.fetchPaymentGateways();
    } catch (e) {
      this.gateways = [];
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
        if (!this.cart?.items?.length) {
          router.visit('/food-delivery/order/cart');
        }
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load cart.';
      } finally {
        this.loading = false;
      }
    },
    async submitPromoCode(rawCode) {
      const code = String(rawCode || '').trim().toUpperCase();
      if (!code) return;
      this.promoLoading = true;
      this.promoError = '';
      try {
        const result = await this.applyPromo(code);
        this.appliedPromoCode = result.promo_code;
        this.promoDiscount = result.discount_amount;
        sessionStorage.setItem(
          'food_promo',
          JSON.stringify({ code: result.promo_code, discount: result.discount_amount })
        );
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
      this.promoError = '';
      sessionStorage.removeItem('food_promo');
    },
    async submitCheckout() {
      if (!this.hasLocation) {
        this.error = 'Please set your delivery location first.';
        return;
      }

      this.submitting = true;
      this.error = '';

      try {
        const payload = {
          payment_method: this.paymentMethod,
          notes: this.notes || null,
          delivery_lat: this.location.lat,
          delivery_lng: this.location.lng,
          delivery_address: this.location.address || null,
        };
        if (this.appliedPromoCode) {
          payload.promo_code = this.appliedPromoCode;
        }
        const order = await this.placeOrder(payload);

        if (this.paymentMethod === 'online' && !order.is_paid) {
          this.pendingOrder = order;
          this.showGatewayStep = true;
          return;
        }

        sessionStorage.removeItem('food_promo');
        router.visit(`/food-delivery/orders/${order.id}`);
      } catch (e) {
        const message = e.response?.data?.message;
        const errors = e.response?.data?.errors;
        this.error = message
          || (errors ? Object.values(errors).flat()[0] : null)
          || 'Unable to place order.';
      } finally {
        this.submitting = false;
      }
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    title="Checkout"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    :show-location-gate="!hasLocation"
    @location-set="onLocationSet"
  >
    <Head title="Checkout" />

    <div class="container py-4 py-lg-5 food-checkout">
      <h1 class="fd-page-hero__title mb-1">Checkout</h1>
      <p class="fd-page-hero__subtitle mb-4">Review your order and choose how to pay.</p>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <div v-if="loading" class="text-center py-5">
        <div class="spinner-border text-primary" role="status"></div>
      </div>

      <template v-else-if="showGatewayStep && pendingOrder">
        <section class="food-checkout__card">
          <h2 class="food-checkout__section-title">Complete payment</h2>
          <p class="text-muted mb-3">
            Order <strong>{{ pendingOrder.order_no }}</strong> —
            pay ₹{{ Number(pendingOrder.total_price).toFixed(0) }} to confirm.
          </p>
          <FoodGatewayGrid
            v-if="authUser"
            :gateways="gateways"
            :user-id="authUser.id"
            :order-id="pendingOrder.id"
            :amount="pendingOrder.total_price"
          />
        </section>
      </template>

      <template v-else>
        <div class="sf-split">
          <div class="sf-split__main">
            <section class="food-checkout__card">
              <h2 class="food-checkout__section-title">Delivery address</h2>
              <p class="mb-0">{{ location.address || 'Location set on map' }}</p>
            </section>

            <section class="food-checkout__card mt-3">
              <h2 class="food-checkout__section-title">Payment method</h2>
              <div class="food-checkout__payment-options">
                <label class="food-checkout__payment-option" :class="{ 'food-checkout__payment-option--disabled': !canUseCash }">
                  <input v-model="paymentMethod" type="radio" value="cash" :disabled="!canUseCash" />
                  <span>
                    Cash on delivery
                    <small v-if="!canUseCash" class="d-block text-muted">
                      {{ cashBlockMessage || 'Clear your cancellation fee due to use cash on delivery.' }}
                    </small>
                  </span>
                </label>
                <label class="food-checkout__payment-option" :class="{ 'food-checkout__payment-option--disabled': !canUseWallet }">
                  <input v-model="paymentMethod" type="radio" value="wallet" :disabled="!canUseWallet" />
                  <span>
                    Wallet (₹{{ Number(walletBalance || 0).toFixed(0) }} available)
                    <small v-if="!canUseWallet" class="d-block text-muted">Insufficient balance for this order</small>
                  </span>
                </label>
                <label class="food-checkout__payment-option">
                  <input v-model="paymentMethod" type="radio" value="online" />
                  <span>Pay online (card / UPI / gateway)</span>
                </label>
              </div>
              <p v-if="Number(cancellationFeeDue || 0) > 0" class="text-warning small mt-2 mb-0">
                Cancellation fee due: ₹{{ Number(cancellationFeeDue).toFixed(2) }}. Add wallet balance to clear it, or pay online.
              </p>
            </section>

            <section class="food-checkout__card mt-3">
              <h2 class="food-checkout__section-title">Order notes</h2>
              <textarea
                v-model="notes"
                class="form-control"
                rows="3"
                placeholder="Delivery instructions (optional)"
              ></textarea>
            </section>
          </div>

          <div class="sf-split__aside sf-split__aside--sticky">
            <section class="food-checkout__card">
              <h2 class="food-checkout__section-title">Order summary</h2>
              <p class="mb-2">{{ cartItemCount }} {{ cartItemCount === 1 ? 'item' : 'items' }}</p>

              <!-- Promo picker -->
              <div class="mb-3">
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

              <div class="food-checkout__summary-row">
                <span>Subtotal</span>
                <span>₹{{ subtotal.toFixed(0) }}</span>
              </div>
              <div v-if="deliveryFee > 0" class="food-checkout__summary-row">
                <span>Delivery fee</span>
                <span>₹{{ deliveryFee.toFixed(0) }}</span>
              </div>
              <div v-if="promoDiscount > 0" class="food-checkout__summary-row food-checkout__summary-row--discount">
                <span>Discount ({{ appliedPromoCode }})</span>
                <span>−₹{{ Number(promoDiscount).toFixed(0) }}</span>
              </div>
              <div class="food-checkout__summary-divider"></div>
              <div class="food-checkout__summary-row food-checkout__summary-row--total">
                <span>Total</span>
                <strong>₹{{ orderTotal.toFixed(0) }}</strong>
              </div>

              <button
                type="button"
                class="food-checkout__submit mt-3"
                :disabled="submitting || !hasLocation"
                @click="submitCheckout"
              >
                {{ submitting ? 'Placing order…' : 'Place order' }}
              </button>
            </section>
          </div>
        </div>
      </template>
    </div>
  </FoodCustomerLayout>
</template>

<style scoped>
.food-checkout__card {
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: 16px;
  padding: 1.25rem;
}

.food-checkout__section-title {
  margin: 0 0 0.75rem;
  font-size: 1.05rem;
  font-weight: 700;
}

.food-checkout__payment-options {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.food-checkout__payment-option {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  padding: 0.75rem 0.85rem;
  border: 1px solid rgba(15, 23, 42, 0.1);
  border-radius: 12px;
  cursor: pointer;
}

.food-checkout__promo-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.35rem 0.85rem;
  background: rgba(34, 197, 94, 0.1);
  border: 1px solid rgba(34, 197, 94, 0.3);
  border-radius: var(--fd-radius-pill, 999px);
  color: #16a34a;
  font-size: 0.8rem;
}

.food-checkout__summary-row {
  display: flex;
  justify-content: space-between;
  margin-bottom: 0.5rem;
}

.food-checkout__summary-row--discount {
  color: #16a34a;
  font-weight: 600;
}

.food-checkout__summary-row--total {
  font-size: 1.05rem;
}

.food-checkout__summary-divider {
  border-top: 1px dashed var(--fd-border, rgba(15, 23, 42, 0.1));
  margin: 0.5rem 0 0.75rem;
}

.food-checkout__submit {
  width: 100%;
  border: none;
  border-radius: 12px;
  padding: 0.85rem 1rem;
  background: var(--fd-primary, #e23744);
  color: #fff;
  font-weight: 700;
  cursor: pointer;
}

.food-checkout__submit:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}
</style>
