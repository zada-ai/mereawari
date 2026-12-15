<script>
import { router } from '@inertiajs/vue3';
import GroceryCustomerLayout from '../../../Components/GroceryCustomerLayout.vue';
import GroceryPromoPicker from '../../../Components/GroceryPromoPicker.vue';
import GroceryGatewayGrid from '../../../Components/GroceryGatewayGrid.vue';
import { useGroceryCheckout } from '../../../composables/useGroceryCheckout.js';
import { useGroceryLocation } from '../../../composables/useGroceryLocation.js';

export default {
  components: {
    GroceryCustomerLayout,
    GroceryPromoPicker,
    GroceryGatewayGrid,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    walletBalance: {
      type: Number,
      default: 0,
    },
  },
  setup(props) {
    const { quote, placeOrder, applyPromo, listPromos, fetchPaymentGateways } = useGroceryCheckout();
    const { location, saveLocation } = useGroceryLocation(props.savedLocation);

    return { quote, placeOrder, applyPromo, listPromos, fetchPaymentGateways, location, saveLocation };
  },
  data() {
    return {
      loading: false,
      placing: false,
      error: '',
      paymentMethod: 'cash',
      notes: '',
      summary: null,
      appliedPromoCode: null,
      promoDiscount: 0,
      promoError: '',
      promoLoading: false,
      gateways: [],
      pendingOrder: null,
      showGatewayStep: false,
    };
  },
  computed: {
    walletInsufficient() {
      return this.paymentMethod === 'wallet' && this.summary && this.walletBalance < this.summary.total;
    },
    authUser() {
      return this.$page?.props?.auth?.user || null;
    },
  },
  mounted() {
    this.loadQuote();
    this.fetchPaymentGateways().then((gateways) => { this.gateways = gateways; }).catch(() => { this.gateways = []; });
  },
  methods: {
    async onLocationSet(payload) {
      try {
        await this.saveLocation(payload);
        await this.loadQuote();
      } catch (e) {
        this.error = 'Could not save your location. Please try again.';
      }
    },
    async loadQuote() {
      this.loading = true;
      this.error = '';

      try {
        this.summary = await this.quote(this.appliedPromoCode ? { promo_code: this.appliedPromoCode } : {});
      } catch (e) {
        this.error = e.response?.data?.errors?.cart || e.response?.data?.message || 'Unable to load checkout summary.';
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
        await this.loadQuote();
      } catch (e) {
        const errors = e.response?.data?.errors;
        this.promoError = errors?.promo_code?.[0] || e.response?.data?.message || 'Invalid promo code.';
        this.appliedPromoCode = null;
        this.promoDiscount = 0;
      } finally {
        this.promoLoading = false;
      }
    },
    async removePromo() {
      this.appliedPromoCode = null;
      this.promoDiscount = 0;
      this.promoError = '';
      await this.loadQuote();
    },
    async submitOrder() {
      if (this.placing || this.walletInsufficient) {
        return;
      }

      this.placing = true;
      this.error = '';

      try {
        const idempotencyKey = `grocery-checkout-${Date.now()}-${Math.random().toString(36).slice(2)}`;
        const payload = {
          payment_method: this.paymentMethod,
          notes: this.notes || null,
          idempotency_key: idempotencyKey,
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

        sessionStorage.setItem('grocery_just_placed_order', String(order.id));
        router.visit(`/grocery-delivery/orders/${order.id}`);
      } catch (e) {
        this.error = e.response?.data?.errors?.cart || e.response?.data?.message || 'Unable to place your order.';
      } finally {
        this.placing = false;
      }
    },
  },
};
</script>

<template>
  <GroceryCustomerLayout
    title="Checkout"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="gc-page-hero">
        <h1 class="gc-page-hero__title">Checkout</h1>
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <div v-if="loading" class="text-center text-muted py-5">Loading checkout…</div>

      <div v-else-if="showGatewayStep && pendingOrder" class="gc-cart-summary" style="max-width: 560px;">
        <h5 class="mb-2">Complete payment</h5>
        <p class="text-muted mb-3">
          Order <strong>{{ pendingOrder.order_no }}</strong> —
          pay ₹{{ Number(pendingOrder.total_price).toFixed(0) }} to confirm.
        </p>
        <GroceryGatewayGrid
          v-if="authUser"
          :gateways="gateways"
          :user-id="authUser.id"
          :order-id="pendingOrder.id"
          :amount="pendingOrder.total_price"
        />
      </div>

      <div v-else-if="summary" class="sf-split">
        <div class="sf-split__main">
          <div class="gc-cart-summary mb-4">
            <h5 class="mb-3">Delivering to</h5>
            <p class="text-muted mb-0">{{ summary.delivery_address || 'Current location' }}</p>
          </div>

          <div class="gc-cart-summary">
            <h5 class="mb-3">Payment method</h5>
            <div class="form-check mb-2">
              <input id="pm-cash" v-model="paymentMethod" class="form-check-input" type="radio" value="cash" />
              <label class="form-check-label" for="pm-cash">Cash on delivery</label>
            </div>
            <div class="form-check mb-2">
              <input id="pm-wallet" v-model="paymentMethod" class="form-check-input" type="radio" value="wallet" />
              <label class="form-check-label" for="pm-wallet">Wallet (₹{{ walletBalance }} available)</label>
            </div>
            <div class="form-check mb-2">
              <input id="pm-online" v-model="paymentMethod" class="form-check-input" type="radio" value="online" />
              <label class="form-check-label" for="pm-online">Pay online (card / UPI / gateway)</label>
            </div>
            <p v-if="walletInsufficient" class="text-danger small mb-0">Insufficient wallet balance for this order.</p>

            <div class="mt-3">
              <label for="order-notes" class="form-label">Notes for the store (optional)</label>
              <textarea id="order-notes" v-model="notes" class="form-control" rows="2"></textarea>
            </div>
          </div>
        </div>

        <div class="sf-split__aside sf-split__aside--sticky">
          <div class="gc-cart-summary mb-4">
            <GroceryPromoPicker
              :applied-code="appliedPromoCode"
              :discount="promoDiscount"
              :error="promoError"
              :loading="promoLoading"
              :list-promos="listPromos"
              @apply="submitPromoCode"
              @remove="removePromo"
            />
          </div>

          <div class="gc-cart-summary">
            <h5 class="mb-3">Order summary</h5>
            <div class="gc-cart-summary__row"><span>Subtotal</span><span>₹{{ summary.subtotal }}</span></div>
            <div class="gc-cart-summary__row"><span>Delivery fee</span><span>₹{{ summary.delivery_fee }}</span></div>
            <div v-if="summary.service_tax" class="gc-cart-summary__row"><span>Service tax</span><span>₹{{ summary.service_tax }}</span></div>
            <div v-if="summary.convenience_fee" class="gc-cart-summary__row"><span>Convenience fee</span><span>₹{{ summary.convenience_fee }}</span></div>
            <div v-if="summary.discount" class="gc-cart-summary__row text-success">
              <span>Discount{{ appliedPromoCode ? ` (${appliedPromoCode})` : '' }}</span>
              <span>−₹{{ summary.discount }}</span>
            </div>
            <hr />
            <div class="gc-cart-summary__row"><strong>Total</strong><strong>₹{{ summary.total }}</strong></div>

            <button
              type="button"
              class="btn btn-primary w-100 mt-3"
              :disabled="placing || walletInsufficient"
              @click="submitOrder"
            >
              {{ placing ? 'Placing order…' : 'Place order' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </GroceryCustomerLayout>
</template>
