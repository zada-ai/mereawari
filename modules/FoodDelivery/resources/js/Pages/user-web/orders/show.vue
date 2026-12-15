<script>
import { Head, Link } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../../Components/FoodCustomerLayout.vue';
import FoodGatewayGrid from '../../../Components/FoodGatewayGrid.vue';
import FoodOrderRatingForm from '../../../Components/FoodOrderRatingForm.vue';
import FoodCancelModal from '../../../Components/FoodCancelModal.vue';
import { useFoodCheckout } from '../../../composables/useFoodCheckout.js';
import { useFoodOrderTracking } from '../../../composables/useFoodOrderTracking.js';

// Ordered list of tracking steps
const TRACK_STEPS = [
  {
    key: 'placed',
    label: 'Order Placed',
    icon: 'ri-shopping-bag-3-line',
    statuses: ['pending_payment', 'placed'],
  },
  {
    key: 'accepted',
    label: 'Accepted',
    icon: 'ri-checkbox-circle-line',
    statuses: ['store_accepted'],
  },
  {
    key: 'preparing',
    label: 'Preparing',
    icon: 'ri-restaurant-2-line',
    statuses: ['preparing'],
  },
  {
    key: 'ready',
    label: 'Ready for pickup',
    icon: 'ri-takeaway-line',
    statuses: ['ready_for_pickup'],
  },
  {
    key: 'driver_assigned',
    label: 'Driver assigned',
    icon: 'ri-e-bike-line',
    statuses: ['driver_assigned'],
  },
  {
    key: 'on_the_way',
    label: 'Out for Delivery',
    icon: 'ri-roadster-line',
    statuses: ['picked_up'],
  },
  {
    key: 'delivered',
    label: 'Delivered',
    icon: 'ri-map-pin-check-line',
    statuses: ['delivered', 'rated'],
  },
];

const PAYMENT_LABELS = { 1: 'Cash on Delivery', 2: 'Wallet', 3: 'Online Payment' };

const STATUS_COLOR = {
  pending_payment: '#f59e0b',
  placed: '#3b82f6',
  store_accepted: '#8b5cf6',
  preparing: '#f97316',
  picked_up: '#0ea5e9',
  driver_assigned: '#0ea5e9',
  ready_for_pickup: '#6366f1',
  delivered: '#22c55e',
  cancelled: '#ef4444',
  cancelled_by_user: '#ef4444',
  cancelled_by_store: '#ef4444',
  cancelled_by_driver: '#ef4444',
  cancelled_by_admin: '#ef4444',
  auto_cancelled: '#ef4444',
  failed_delivery: '#ef4444',
};

const TABS = [
  { key: 'summary', label: 'Order Summary', icon: 'ri-file-list-3-line' },
  { key: 'store', label: 'Store Info', icon: 'ri-store-2-line' },
  { key: 'delivery', label: 'Delivery Man', icon: 'ri-user-star-line' },
  { key: 'track', label: 'Track Order', icon: 'ri-map-pin-time-line' },
];

export default {
  components: { Head, Link, FoodCustomerLayout, FoodGatewayGrid, FoodOrderRatingForm, FoodCancelModal },
  props: {
    moduleName: String,
    googleMapKey: String,
    firebaseConfig: Object,
    savedLocation: Object,
    order: { type: Object, required: true },
    successMessage: String,
  },
  setup() {
    const {
      fetchPaymentGateways,
      cancelOrder,
      fetchOrder,
      getCancellationReasons,
      getCancellationQuote,
    } = useFoodCheckout();
    const trackingApi = useFoodOrderTracking();
    return {
      fetchPaymentGateways,
      cancelOrder,
      fetchOrder,
      getCancellationReasons,
      getCancellationQuote,
      trackingApi,
    };
  },
  data() {
    return {
      localOrder: { ...this.order },
      gateways: [],
      cancelling: false,
      showCancelModal: false,
      localSuccess: this.successMessage || '',
      error: '',
      activeTab: 'summary',
      trackSteps: TRACK_STEPS,
    };
  },
  computed: {
    authUser() {
      return this.$page?.props?.auth?.user || null;
    },
    needsPayment() {
      return !this.localOrder.is_paid && this.localOrder.status === 'pending_payment';
    },
    canCancel() {
      if (typeof this.localOrder.can_cancel === 'boolean') {
        return this.localOrder.can_cancel;
      }
      return ['pending_payment', 'placed', 'store_accepted', 'preparing', 'ready_for_pickup', 'driver_assigned']
        .includes(this.localOrder.status);
    },
    isCancelled() {
      const status = String(this.localOrder.status || '');
      return status.startsWith('cancelled')
        || status === 'auto_cancelled'
        || status === 'failed_delivery';
    },
    statusColor() {
      return STATUS_COLOR[this.localOrder.status] || '#6b7280';
    },
    paymentLabel() {
      return PAYMENT_LABELS[this.localOrder.payment_opt] || 'Cash on Delivery';
    },
    tabs() {
      return TABS;
    },
    currentStepIndex() {
      if (this.isCancelled) return -1;
      for (let i = TRACK_STEPS.length - 1; i >= 0; i--) {
        if (TRACK_STEPS[i].statuses.includes(this.localOrder.status)) return i;
      }
      return 0;
    },
    formattedDate() {
      const d = this.localOrder.created_at ? new Date(this.localOrder.created_at) : null;
      if (!d) return '';
      return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    },
    subtotal() {
      return Number(this.localOrder.base_price || 0);
    },
    deliveryFee() {
      return Number(this.localOrder.delivery_fee || 0);
    },
    serviceTax() {
      return Number(this.localOrder.service_tax || 0);
    },
    convenienceFee() {
      return Number(this.localOrder.convenience_fee || 0);
    },
    discount() {
      return Number(this.localOrder.discount || 0);
    },
    total() {
      return Number(this.localOrder.total_price || 0);
    },
    hasDriver() {
      return Boolean(this.localOrder?.tracking?.driver_id);
    },
    trackingHint() {
      if (this.hasDriver && this.trackingApi.state.connected) {
        return 'Live location updating';
      }
      if (this.hasDriver) {
        return 'Waiting for live location…';
      }
      if (['ready_for_pickup', 'preparing', 'store_accepted'].includes(this.localOrder.status)) {
        return 'Finding a delivery partner';
      }
      return 'Tracking updates automatically';
    },
    canRateOrder() {
      return Boolean(this.localOrder.can_rate);
    },
    showRatingForm() {
      return this.canRateOrder || this.activeTab === 'rate';
    },
  },
  watch: {
    activeTab(value) {
      if (value === 'track') {
        this.$nextTick(() => this.bootstrapMap());
      }
    },
    'trackingApi.state.connected'(connected) {
      if (connected && this.activeTab === 'track') {
        this.$nextTick(() => this.bootstrapMap());
      }
    },
  },
  async mounted() {
    if (this.needsPayment) {
      try {
        this.gateways = await this.fetchPaymentGateways();
      } catch (_) {
        this.gateways = [];
      }
    }

    try {
      const fresh = await this.fetchOrder(this.localOrder.id);
      if (fresh) {
        this.localOrder = this.trackingApi.mergeOrder(this.localOrder, fresh);
      }
    } catch (_) {
      /* keep server-rendered snapshot */
    }

    if (typeof window !== 'undefined') {
      const params = new URLSearchParams(window.location.search);
      if (params.get('rate') === '1' && this.canRateOrder) {
        this.activeTab = 'rate';
      }
    }

    await this.trackingApi.startTracking({
      order: this.localOrder,
      firebaseConfig: this.firebaseConfig,
      googleMapKey: this.googleMapKey,
      mapElement: null,
      onOrderPatch: (merged) => {
        this.localOrder = { ...this.localOrder, ...merged };
      },
    });
  },
  beforeUnmount() {
    this.trackingApi.stopTracking();
  },
  methods: {
    openCancelModal() {
      this.error = '';
      this.showCancelModal = true;
    },
    onCancelled(updated) {
      this.localOrder = { ...this.localOrder, ...updated };
      this.localSuccess = 'Order cancelled successfully.';
      this.showCancelModal = false;
    },
    stepState(index) {
      if (this.isCancelled) return 'cancelled';
      if (index < this.currentStepIndex) return 'done';
      if (index === this.currentStepIndex) return 'active';
      return 'pending';
    },
    async bootstrapMap() {
      const el = this.$refs.trackMap;
      if (!el || !this.googleMapKey) return;
      await this.trackingApi.initMap({
        mapElement: el,
        googleMapKey: this.googleMapKey,
        order: this.localOrder,
      });
    },
    onRatingComplete(order) {
      if (order) {
        this.localOrder = this.trackingApi.mergeOrder(this.localOrder, order);
      } else {
        this.localOrder = {
          ...this.localOrder,
          user_rated: true,
          can_rate: false,
          status: 'rated',
          status_label: 'Rated',
        };
      }
      this.localSuccess = 'Thanks for your feedback!';
      this.activeTab = 'summary';
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    :title="`Order ${localOrder.order_no}`"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="savedLocation"
  >
    <Head :title="`Order ${localOrder.order_no}`" />

    <div class="container py-4 py-lg-5 fo">

      <!-- ── Alerts ── -->
      <div v-if="localSuccess" class="fo-alert fo-alert--success mb-3">
        <i class="ri-checkbox-circle-fill"></i> {{ localSuccess }}
      </div>
      <div v-if="error" class="fo-alert fo-alert--danger mb-3">
        <i class="ri-error-warning-fill"></i> {{ error }}
      </div>

      <!-- ── Order header card ── -->
      <div class="fo-header">
        <div class="fo-header__main">
          <div class="fo-header__id">Order #{{ localOrder.order_no }}</div>
          <div class="fo-header__badges">
            <span class="fo-status-badge" :style="{ background: statusColor + '18', color: statusColor, borderColor: statusColor + '40' }">
              {{ localOrder.status_label }}
            </span>
            <span class="fo-type-badge">
              <i class="ri-home-4-line"></i> Home Delivery
            </span>
          </div>
          <div class="fo-header__meta">
            <span v-if="formattedDate"><i class="ri-calendar-line"></i> {{ formattedDate }}</span>
            <span v-if="localOrder.store?.name">
              <i class="ri-store-2-line"></i> {{ localOrder.store.name }}
            </span>
            <span>
              <i class="ri-money-rupee-circle-line"></i> ₹{{ total.toFixed(0) }}
            </span>
          </div>
        </div>
        <div class="fo-header__actions">
          <Link href="/food-delivery/orders" class="fo-btn fo-btn--ghost">
            <i class="ri-arrow-left-line"></i> My Orders
          </Link>
          <button
            v-if="canCancel && !isCancelled"
            type="button"
            class="fo-btn fo-btn--danger"
            @click="openCancelModal"
          >
            <i class="ri-close-circle-line"></i> Cancel Order
          </button>
        </div>
      </div>

      <FoodCancelModal
        :open="showCancelModal"
        :order-id="localOrder.id"
        :order-is-paid="!!localOrder.is_paid"
        :load-reasons="() => getCancellationReasons('customer')"
        :load-quote="(id, code) => getCancellationQuote(id, code)"
        :submit-cancel="(payload) => cancelOrder(payload)"
        @close="showCancelModal = false"
        @cancelled="onCancelled"
      />

      <!-- ── Pay now (needs payment) ── -->
      <section v-if="needsPayment && authUser" class="fo-card mt-3">
        <div class="fo-card__title"><i class="ri-bank-card-line"></i> Complete Payment</div>
        <p class="text-muted small mb-3">Pay ₹{{ total.toFixed(0) }} to confirm your order.</p>
        <FoodGatewayGrid
          :gateways="gateways"
          :user-id="authUser.id"
          :order-id="localOrder.id"
          :amount="localOrder.total_price"
        />
      </section>

      <!-- ── Rate order CTA ── -->
      <section v-if="canRateOrder" class="fo-card fo-rate-cta mt-3">
        <div class="fo-rate-cta__body">
          <div>
            <div class="fo-rate-cta__title"><i class="ri-star-smile-line"></i> How was your order?</div>
            <p class="fo-rate-cta__text mb-0">Rate the restaurant, dishes, and delivery partner — or skip for now.</p>
          </div>
          <button type="button" class="fo-btn fo-btn--primary" @click="activeTab = 'rate'">
            Rate your order
          </button>
        </div>
      </section>

      <!-- ── Tab navigation ── -->
      <div class="fo-tabs">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="fo-tab"
          :class="{ 'is-active': activeTab === tab.key }"
          @click="activeTab = tab.key"
        >
          <i :class="tab.icon"></i>
          <span>{{ tab.label }}</span>
        </button>
      </div>

      <!-- ══════════════════════════════
           Tab: Order Summary
      ══════════════════════════════ -->
      <div v-if="activeTab === 'summary'" class="fo-tab-content">
        <!-- Items list -->
        <div class="fo-card">
          <div class="fo-card__title"><i class="ri-restaurant-line"></i> Items ordered</div>
          <div class="fo-items">
            <div v-for="item in localOrder.items" :key="item.id" class="fo-item">
              <div v-if="item.image_url" class="fo-item__img-wrap">
                <img :src="item.image_url" :alt="item.name" class="fo-item__img" />
              </div>
              <div v-else class="fo-item__img-wrap fo-item__img-wrap--empty">
                <i class="ri-restaurant-2-line"></i>
              </div>
              <div class="fo-item__body">
                <div class="fo-item__name">{{ item.name }}</div>
                <div v-if="item.variations?.length" class="fo-item__variants">
                  {{ item.variations.map(v => v.value || v.option || v).join(', ') }}
                </div>
                <div class="fo-item__qty">Qty × {{ item.quantity }}</div>
              </div>
              <div class="fo-item__price">₹{{ Number(item.line_total).toFixed(0) }}</div>
            </div>
          </div>
        </div>

        <!-- Price breakdown -->
        <div class="fo-card mt-3">
          <div class="fo-card__title"><i class="ri-receipt-line"></i> Bill details</div>
          <div class="fo-bill">
            <div class="fo-bill__row">
              <span>Item total</span>
              <span>₹{{ subtotal.toFixed(0) }}</span>
            </div>
            <div v-if="deliveryFee > 0" class="fo-bill__row">
              <span>Delivery fee</span>
              <span>₹{{ deliveryFee.toFixed(0) }}</span>
            </div>
            <div v-if="serviceTax > 0" class="fo-bill__row">
              <span>Taxes &amp; charges</span>
              <span>₹{{ serviceTax.toFixed(0) }}</span>
            </div>
            <div v-if="convenienceFee > 0" class="fo-bill__row">
              <span>Convenience fee</span>
              <span>₹{{ convenienceFee.toFixed(0) }}</span>
            </div>
            <div v-if="discount > 0" class="fo-bill__row fo-bill__row--discount">
              <span><i class="ri-coupon-3-line"></i> Discount</span>
              <span>−₹{{ discount.toFixed(0) }}</span>
            </div>
            <div class="fo-bill__divider"></div>
            <div class="fo-bill__row fo-bill__row--total">
              <span>Grand Total</span>
              <strong>₹{{ total.toFixed(0) }}</strong>
            </div>
          </div>
        </div>

        <!-- Delivery & payment info -->
        <div class="fo-card mt-3">
          <div class="fo-card__title"><i class="ri-information-line"></i> Order details</div>
          <div class="fo-details">
            <div class="fo-details__row">
              <span class="fo-details__label">Payment</span>
              <span class="fo-details__value">
                {{ paymentLabel }}
                <span
                  class="fo-paid-badge"
                  :class="localOrder.is_paid ? 'is-paid' : 'is-unpaid'"
                >{{ localOrder.is_paid ? 'Paid' : 'Unpaid' }}</span>
              </span>
            </div>
            <div v-if="localOrder.delivery_address" class="fo-details__row">
              <span class="fo-details__label">Delivery to</span>
              <span class="fo-details__value">{{ localOrder.delivery_address }}</span>
            </div>
            <div v-if="localOrder.notes" class="fo-details__row">
              <span class="fo-details__label">Notes</span>
              <span class="fo-details__value fo-details__value--note">{{ localOrder.notes }}</span>
            </div>
            <div v-if="localOrder.refund_status && localOrder.refund_status !== 'none'" class="fo-details__row">
              <span class="fo-details__label">Refund</span>
              <span class="fo-details__value">{{ localOrder.refund_status }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════
           Tab: Rate order
      ══════════════════════════════ -->
      <div v-if="activeTab === 'rate' && showRatingForm" class="fo-tab-content">
        <FoodOrderRatingForm
          :order-id="localOrder.id"
          @submitted="onRatingComplete"
          @skipped="onRatingComplete"
        />
      </div>

      <!-- ══════════════════════════════
           Tab: Store Info
      ══════════════════════════════ -->
      <div v-if="activeTab === 'store'" class="fo-tab-content">
        <div class="fo-card">
          <div class="fo-card__title"><i class="ri-store-2-line"></i> Restaurant</div>
          <div v-if="localOrder.store" class="fo-store">
            <div class="fo-store__logo-wrap">
              <img
                v-if="localOrder.store.logo_url"
                :src="localOrder.store.logo_url"
                :alt="localOrder.store.name"
                class="fo-store__logo"
              />
              <div v-else class="fo-store__logo fo-store__logo--placeholder">
                <i class="ri-store-2-fill"></i>
              </div>
            </div>
            <div class="fo-store__info">
              <div class="fo-store__name">{{ localOrder.store.name }}</div>
              <Link
                v-if="localOrder.store.slug"
                :href="`/food-delivery/restaurants/${localOrder.store.slug}`"
                class="fo-store__link"
              >
                <i class="ri-external-link-line"></i> Visit restaurant
              </Link>
            </div>
          </div>
          <div v-else class="fo-empty-section">
            <i class="ri-store-2-line"></i>
            <p>Store details not available.</p>
          </div>
        </div>

        <!-- Store location & contact -->
        <div class="fo-card mt-3">
          <div class="fo-card__title"><i class="ri-map-pin-2-line"></i> Location &amp; Contact</div>
          <div v-if="localOrder.store?.address || localOrder.store?.phone" class="fo-store-contact">
            <p v-if="localOrder.store?.address" class="fo-store-contact__line">
              <i class="ri-map-pin-line"></i> {{ localOrder.store.address }}
            </p>
            <p v-if="localOrder.store?.phone" class="fo-store-contact__line">
              <i class="ri-phone-line"></i>
              <a :href="`tel:${localOrder.store.phone}`">{{ localOrder.store.phone }}</a>
            </p>
          </div>
          <div v-else class="fo-placeholder-section">
            <div class="fo-placeholder-section__icon"><i class="ri-map-pin-line"></i></div>
            <div class="fo-placeholder-section__text">
              Store contact details are not available yet.
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════
           Tab: Delivery Man Info
      ══════════════════════════════ -->
      <div v-if="activeTab === 'delivery'" class="fo-tab-content">
        <div class="fo-card">
          <div class="fo-card__title"><i class="ri-user-star-line"></i> Delivery Partner</div>

          <div v-if="hasDriver" class="fo-driver-card">
            <div class="fo-driver-card__avatar">
              <img
                v-if="localOrder.tracking?.driver_image"
                :src="localOrder.tracking.driver_image"
                :alt="localOrder.tracking.driver_name"
              />
              <i v-else class="ri-e-bike-fill"></i>
            </div>
            <div class="fo-driver-card__body">
              <div class="fo-driver-card__name">{{ localOrder.tracking.driver_name }}</div>
              <div class="fo-driver-card__meta">
                <span v-if="trackingApi.state.connected" class="fo-live-pill">Live</span>
                <span v-else-if="trackingApi.state.realtimeUnavailable" class="fo-live-pill fo-live-pill--muted">Polling</span>
              </div>
            </div>
            <a
              v-if="localOrder.tracking?.driver_mobile"
              class="fo-btn fo-btn--primary fo-driver-card__call"
              :href="`tel:${localOrder.tracking.driver_mobile}`"
            >
              <i class="ri-phone-line"></i> Call
            </a>
          </div>

          <div v-else class="fo-delivery-placeholder">
            <div class="fo-delivery-placeholder__avatar">
              <i class="ri-e-bike-fill"></i>
            </div>
            <div class="fo-delivery-placeholder__name">Partner not yet assigned</div>
            <p class="fo-delivery-placeholder__desc">
              Your delivery partner will appear here once the restaurant hands off your order.
            </p>
          </div>

          <div v-if="localOrder.otp" class="fo-otp-card mt-3">
            <div class="fo-otp-card__label">Delivery OTP</div>
            <div class="fo-otp-card__code">{{ localOrder.otp }}</div>
            <div class="fo-otp-card__hint">Share this OTP with your delivery partner upon arrival.</div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════
           Tab: Track Order
      ══════════════════════════════ -->
      <div v-if="activeTab === 'track'" class="fo-tab-content">
        <div class="fo-card">
          <div class="fo-card__title"><i class="ri-map-pin-time-line"></i> Order Progress</div>

          <!-- Cancelled state -->
          <div v-if="isCancelled" class="fo-cancelled-state">
            <div class="fo-cancelled-state__icon"><i class="ri-close-circle-fill"></i></div>
            <div class="fo-cancelled-state__title">Order Cancelled</div>
            <p class="fo-cancelled-state__desc">
              This order was cancelled{{ localOrder.cancelled_at ? ' on ' + new Date(localOrder.cancelled_at).toLocaleDateString('en-IN', { day: 'numeric', month: 'short' }) : '' }}.
            </p>
            <Link href="/food-delivery/restaurants" class="fo-btn fo-btn--primary mt-3">
              Order again
            </Link>
          </div>

          <!-- Active tracking stepper -->
          <div v-else class="fo-tracker">
            <div class="fo-tracker__steps">
              <div
                v-for="(step, index) in trackSteps"
                :key="step.key"
                class="fo-tracker__step"
                :class="`is-${stepState(index)}`"
              >
                <!-- Connector line before this step -->
                <div v-if="index > 0" class="fo-tracker__line" :class="`is-${stepState(index)}`"></div>

                <!-- Step node -->
                <div class="fo-tracker__node">
                  <div class="fo-tracker__icon-wrap">
                    <i :class="step.icon"></i>
                  </div>
                  <!-- Active pulse ring -->
                  <div v-if="stepState(index) === 'active'" class="fo-tracker__pulse"></div>
                </div>

                <div class="fo-tracker__label">{{ step.label }}</div>
                <div v-if="stepState(index) === 'active'" class="fo-tracker__sublabel">In progress…</div>
                <div v-else-if="stepState(index) === 'done'" class="fo-tracker__sublabel fo-tracker__sublabel--done">
                  <i class="ri-check-line"></i> Done
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Estimated time card -->
        <div v-if="!isCancelled" class="fo-card fo-eta-card mt-3">
          <i class="ri-timer-line fo-eta-card__icon"></i>
          <div class="fo-eta-card__body">
            <div class="fo-eta-card__label">Tracking status</div>
            <div class="fo-eta-card__value">{{ trackingHint }}</div>
          </div>
          <div class="fo-eta-card__status" :style="{ color: statusColor }">
            {{ localOrder.status_label }}
          </div>
        </div>

        <!-- Live map -->
        <div v-if="!isCancelled" class="fo-card mt-3 fo-map-card">
          <div class="fo-card__title"><i class="ri-map-2-line"></i> Live map</div>
          <div ref="trackMap" class="fo-map-canvas"></div>
          <p v-if="trackingApi.state.realtimeUnavailable && hasDriver" class="fo-map-note">
            Live map is using periodic refresh. Sign in with the same phone number if location does not update.
          </p>
        </div>
      </div>

    </div>
  </FoodCustomerLayout>
</template>

<style scoped>
/* ══════════════════════════════════════════════
   Alerts
══════════════════════════════════════════════ */
.fo-alert {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.85rem 1.1rem;
  border-radius: 14px;
  font-size: 0.875rem;
  font-weight: 500;
}

.fo-alert--success {
  background: rgba(34, 197, 94, 0.08);
  border: 1px solid rgba(34, 197, 94, 0.25);
  color: #15803d;
}

.fo-alert--danger {
  background: rgba(226, 55, 68, 0.08);
  border: 1px solid rgba(226, 55, 68, 0.25);
  color: #e23744;
}

/* ══════════════════════════════════════════════
   Header card
══════════════════════════════════════════════ */
.fo-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: 20px;
  padding: 1.5rem;
  margin-bottom: 1.25rem;
  box-shadow: 0 2px 16px rgba(0, 0, 0, 0.06);
}

.fo-header__id {
  font-size: 1.35rem;
  font-weight: 800;
  letter-spacing: -0.025em;
  color: var(--fd-text, #111827);
  margin-bottom: 0.5rem;
}

.fo-header__badges {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-bottom: 0.75rem;
}

.fo-status-badge {
  display: inline-flex;
  align-items: center;
  padding: 0.3rem 0.85rem;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.02em;
  border: 1px solid transparent;
}

.fo-type-badge {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.3rem 0.85rem;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
  background: rgba(99, 102, 241, 0.08);
  color: #4f46e5;
  border: 1px solid rgba(99, 102, 241, 0.2);
}

.fo-header__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.85rem;
  font-size: 0.8rem;
  color: var(--fd-text-muted, #6b7280);
}

.fo-header__meta i {
  margin-right: 0.25rem;
}

.fo-header__actions {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  align-items: flex-end;
  flex-shrink: 0;
}

/* ══════════════════════════════════════════════
   Buttons
══════════════════════════════════════════════ */
.fo-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.55rem 1.1rem;
  border-radius: 999px;
  font-size: 0.8rem;
  font-weight: 700;
  cursor: pointer;
  border: none;
  text-decoration: none;
  white-space: nowrap;
  transition: all 0.15s ease;
}

.fo-btn--ghost {
  background: var(--fd-bg, #f3f4f6);
  color: var(--fd-text-muted, #374151);
  border: 1px solid var(--fd-border, rgba(15,23,42,0.1));
}

.fo-btn--ghost:hover { background: #e5e7eb; }

.fo-btn--danger {
  background: #fee2e2;
  color: #dc2626;
  border: 1px solid #fca5a5;
}

.fo-btn--danger:hover { background: #fecaca; }

.fo-btn--primary {
  background: var(--fd-primary, #e23744);
  color: #fff;
}

/* ══════════════════════════════════════════════
   Tab bar
══════════════════════════════════════════════ */
.fo-tabs {
  display: flex;
  gap: 0;
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: 16px;
  overflow: hidden;
  margin-bottom: 1.25rem;
  overflow-x: auto;
  scrollbar-width: none;
}

.fo-tabs::-webkit-scrollbar { display: none; }

.fo-tab {
  flex: 1;
  min-width: 110px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.3rem;
  padding: 0.9rem 0.5rem 0.75rem;
  border: none;
  background: none;
  font-size: 0.72rem;
  font-weight: 600;
  color: var(--fd-text-muted, #6b7280);
  cursor: pointer;
  transition: all 0.15s ease;
  border-bottom: 3px solid transparent;
  white-space: nowrap;
}

.fo-tab i {
  font-size: 1.2rem;
}

.fo-tab:hover {
  background: rgba(226, 55, 68, 0.03);
  color: var(--fd-primary, #e23744);
}

.fo-tab.is-active {
  color: var(--fd-primary, #e23744);
  border-bottom-color: var(--fd-primary, #e23744);
  background: rgba(226, 55, 68, 0.04);
}

/* ══════════════════════════════════════════════
   Generic card
══════════════════════════════════════════════ */
.fo-card {
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: 18px;
  padding: 1.25rem;
  box-shadow: 0 1px 8px rgba(0,0,0,0.04);
}

.fo-card__title {
  font-size: 0.9rem;
  font-weight: 700;
  color: var(--fd-text, #111827);
  margin-bottom: 1rem;
  display: flex;
  align-items: center;
  gap: 0.4rem;
}

.fo-card__title i {
  color: var(--fd-primary, #e23744);
  font-size: 1.05rem;
}

/* ══════════════════════════════════════════════
   Order Summary — Items
══════════════════════════════════════════════ */
.fo-items {
  display: flex;
  flex-direction: column;
  gap: 0;
}

.fo-item {
  display: flex;
  align-items: center;
  gap: 0.85rem;
  padding: 0.85rem 0;
  border-bottom: 1px solid var(--fd-border, rgba(15,23,42,0.06));
}

.fo-item:last-child { border-bottom: none; }

.fo-item__img-wrap {
  width: 52px;
  height: 52px;
  border-radius: 10px;
  overflow: hidden;
  flex-shrink: 0;
  background: var(--fd-bg, #f3f4f6);
}

.fo-item__img-wrap--empty {
  display: flex;
  align-items: center;
  justify-content: center;
  color: #d1d5db;
  font-size: 1.4rem;
}

.fo-item__img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.fo-item__body { flex: 1; min-width: 0; }

.fo-item__name {
  font-size: 0.9rem;
  font-weight: 600;
  color: var(--fd-text, #111827);
  margin-bottom: 0.15rem;
}

.fo-item__variants {
  font-size: 0.73rem;
  color: var(--fd-text-muted, #9ca3af);
  margin-bottom: 0.15rem;
}

.fo-item__qty {
  font-size: 0.75rem;
  color: var(--fd-text-muted, #6b7280);
}

.fo-item__price {
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--fd-text, #111827);
  flex-shrink: 0;
}

/* ══════════════════════════════════════════════
   Bill breakdown
══════════════════════════════════════════════ */
.fo-bill { display: flex; flex-direction: column; gap: 0; }

.fo-bill__row {
  display: flex;
  justify-content: space-between;
  padding: 0.5rem 0;
  font-size: 0.875rem;
  color: var(--fd-text-muted, #374151);
}

.fo-bill__row--discount { color: #16a34a; font-weight: 600; }

.fo-bill__row--total {
  font-size: 1rem;
  font-weight: 700;
  color: var(--fd-text, #111827);
}

.fo-bill__divider {
  border-top: 1.5px dashed var(--fd-border, rgba(15,23,42,0.1));
  margin: 0.4rem 0;
}

/* ══════════════════════════════════════════════
   Order detail key-value rows
══════════════════════════════════════════════ */
.fo-details { display: flex; flex-direction: column; gap: 0.65rem; }

.fo-details__row {
  display: flex;
  gap: 1rem;
  align-items: flex-start;
  font-size: 0.875rem;
}

.fo-details__label {
  min-width: 90px;
  font-weight: 600;
  color: var(--fd-text-muted, #6b7280);
  flex-shrink: 0;
}

.fo-details__value { color: var(--fd-text, #374151); }

.fo-details__value--note {
  font-style: italic;
  color: var(--fd-text-muted, #6b7280);
}

.fo-paid-badge {
  display: inline-block;
  margin-left: 0.4rem;
  padding: 2px 8px;
  border-radius: 999px;
  font-size: 0.7rem;
  font-weight: 700;
}

.fo-paid-badge.is-paid { background: rgba(22,163,74,0.1); color: #15803d; }
.fo-paid-badge.is-unpaid { background: rgba(239,68,68,0.1); color: #dc2626; }

/* ══════════════════════════════════════════════
   Store Info tab
══════════════════════════════════════════════ */
.fo-store {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.fo-store__logo {
  width: 68px;
  height: 68px;
  border-radius: 14px;
  object-fit: cover;
  border: 2px solid var(--fd-border, rgba(15,23,42,0.08));
  flex-shrink: 0;
}

.fo-store__logo--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  background: rgba(226,55,68,0.08);
  color: var(--fd-primary, #e23744);
  font-size: 2rem;
}

.fo-store__name {
  font-size: 1.1rem;
  font-weight: 700;
  margin-bottom: 0.3rem;
}

.fo-store__link {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  font-size: 0.825rem;
  font-weight: 600;
  color: var(--fd-primary, #e23744);
  text-decoration: none;
}

/* ══════════════════════════════════════════════
   Placeholder sections
══════════════════════════════════════════════ */
.fo-placeholder-section {
  display: flex;
  align-items: center;
  gap: 1rem;
  padding: 1.25rem;
  background: var(--fd-bg, #f8f9fc);
  border-radius: 12px;
  border: 1.5px dashed var(--fd-border, rgba(15,23,42,0.12));
}

.fo-placeholder-section__icon {
  font-size: 2rem;
  color: #d1d5db;
  flex-shrink: 0;
}

.fo-placeholder-section__text {
  font-size: 0.825rem;
  color: var(--fd-text-muted, #9ca3af);
  line-height: 1.6;
  margin: 0;
}

.fo-empty-section {
  text-align: center;
  padding: 2rem;
  color: var(--fd-text-muted, #9ca3af);
  font-size: 0.875rem;
}

.fo-empty-section i {
  font-size: 2.5rem;
  display: block;
  margin-bottom: 0.5rem;
}

/* ══════════════════════════════════════════════
   Delivery Man tab — placeholder
══════════════════════════════════════════════ */
.fo-delivery-placeholder {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  padding: 1.5rem 1rem;
  text-align: center;
}

.fo-delivery-placeholder__avatar {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: rgba(226, 55, 68, 0.08);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 2rem;
  color: var(--fd-primary, #e23744);
  margin-bottom: 0.5rem;
}

.fo-delivery-placeholder__name {
  font-size: 0.95rem;
  font-weight: 700;
  color: var(--fd-text, #111827);
}

.fo-delivery-placeholder__desc {
  font-size: 0.8rem;
  color: var(--fd-text-muted, #9ca3af);
  max-width: 280px;
  line-height: 1.6;
  margin: 0;
}

.fo-store-contact__line {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  margin: 0 0 0.65rem;
  color: var(--fd-text, #374151);
  font-size: 0.9rem;
}

.fo-driver-card {
  display: flex;
  align-items: center;
  gap: 0.85rem;
}

.fo-driver-card__avatar {
  width: 56px;
  height: 56px;
  border-radius: 16px;
  background: #fff7ed;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  font-size: 1.5rem;
  color: #ea580c;
}

.fo-driver-card__avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.fo-driver-card__body {
  flex: 1;
}

.fo-driver-card__name {
  font-weight: 700;
  font-size: 1rem;
}

.fo-driver-card__call {
  white-space: nowrap;
}

.fo-live-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.2rem 0.55rem;
  border-radius: 999px;
  background: #dcfce7;
  color: #15803d;
  font-size: 0.75rem;
  font-weight: 700;
}

.fo-live-pill--muted {
  background: #f3f4f6;
  color: #6b7280;
}

.fo-map-card {
  overflow: hidden;
}

.fo-map-canvas {
  width: 100%;
  height: 320px;
  border-radius: 16px;
  background: #e5e7eb;
}

.fo-map-note {
  margin: 0.75rem 0 0;
  font-size: 0.8rem;
  color: var(--fd-text-muted, #9ca3af);
}

/* OTP card */
.fo-otp-card {
  margin-top: 1.25rem;
  padding: 1rem 1.5rem;
  background: linear-gradient(135deg, #fffbeb, #fef9c3);
  border: 1.5px dashed #fbbf24;
  border-radius: 14px;
  text-align: center;
}

.fo-otp-card__label {
  font-size: 0.7rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: #92400e;
  margin-bottom: 0.35rem;
}

.fo-otp-card__code {
  font-size: 2.2rem;
  font-weight: 900;
  letter-spacing: 0.3em;
  color: #b45309;
}

.fo-otp-card__hint {
  font-size: 0.73rem;
  color: #a16207;
  margin-top: 0.35rem;
}

/* ══════════════════════════════════════════════
   Track Order — stepper
══════════════════════════════════════════════ */
.fo-tracker {
  padding: 0.5rem 0 1rem;
  overflow-x: auto;
}

.fo-tracker__steps {
  display: flex;
  align-items: flex-start;
  position: relative;
  min-width: 480px;
}

.fo-tracker__step {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  position: relative;
  text-align: center;
}

/* Connector line sits between node of prev step and this step */
.fo-tracker__line {
  position: absolute;
  top: 22px;
  left: calc(-50%);
  right: 50%;
  height: 3px;
  background: #e5e7eb;
  z-index: 0;
  transition: background 0.3s ease;
}

.fo-tracker__line.is-done,
.fo-tracker__line.is-active {
  background: var(--fd-primary, #e23744);
}

/* Node */
.fo-tracker__node {
  position: relative;
  z-index: 1;
  width: 44px;
  height: 44px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #f3f4f6;
  border: 3px solid #e5e7eb;
  margin-bottom: 0.6rem;
  transition: all 0.25s ease;
}

.fo-tracker__step.is-done .fo-tracker__node {
  background: var(--fd-primary, #e23744);
  border-color: var(--fd-primary, #e23744);
  color: #fff;
}

.fo-tracker__step.is-active .fo-tracker__node {
  background: #fff;
  border-color: var(--fd-primary, #e23744);
  color: var(--fd-primary, #e23744);
  box-shadow: 0 0 0 4px rgba(226, 55, 68, 0.12);
}

.fo-tracker__step.is-pending .fo-tracker__node {
  background: #f9fafb;
  border-color: #e5e7eb;
  color: #9ca3af;
}

.fo-tracker__step.is-cancelled .fo-tracker__node {
  background: #fee2e2;
  border-color: #fca5a5;
  color: #dc2626;
}

.fo-tracker__node i {
  font-size: 1.15rem;
}

/* Pulse animation for active step */
.fo-tracker__pulse {
  position: absolute;
  inset: -6px;
  border-radius: 50%;
  border: 2px solid rgba(226, 55, 68, 0.3);
  animation: fo-pulse 1.6s ease-in-out infinite;
}

@keyframes fo-pulse {
  0%, 100% { opacity: 1; transform: scale(1); }
  50% { opacity: 0.4; transform: scale(1.2); }
}

.fo-tracker__label {
  font-size: 0.72rem;
  font-weight: 700;
  color: var(--fd-text, #374151);
  line-height: 1.3;
}

.fo-tracker__step.is-pending .fo-tracker__label { color: #9ca3af; }

.fo-tracker__sublabel {
  font-size: 0.65rem;
  margin-top: 0.2rem;
  color: var(--fd-primary, #e23744);
  font-weight: 600;
}

.fo-tracker__sublabel--done {
  color: #16a34a;
}

/* ── ETA card ── */
.fo-eta-card {
  display: flex;
  align-items: center;
  gap: 1rem;
}

.fo-eta-card__icon {
  font-size: 2rem;
  color: var(--fd-primary, #e23744);
  flex-shrink: 0;
}

.fo-eta-card__body { flex: 1; }

.fo-eta-card__label {
  font-size: 0.75rem;
  color: var(--fd-text-muted, #6b7280);
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.fo-eta-card__value {
  font-size: 1.25rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--fd-text, #111827);
}

.fo-eta-card__status {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

/* ── Cancelled state ── */
.fo-cancelled-state {
  display: flex;
  flex-direction: column;
  align-items: center;
  padding: 2rem 1rem;
  text-align: center;
}

.fo-cancelled-state__icon {
  font-size: 3.5rem;
  color: #ef4444;
  margin-bottom: 0.5rem;
}

.fo-cancelled-state__title {
  font-size: 1.2rem;
  font-weight: 800;
  color: var(--fd-text, #111827);
  margin-bottom: 0.35rem;
}

.fo-cancelled-state__desc {
  font-size: 0.875rem;
  color: var(--fd-text-muted, #6b7280);
  margin: 0;
}

.fo-rate-cta__body {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
}

.fo-rate-cta__title {
  font-weight: 700;
  font-size: 1rem;
  margin-bottom: 0.25rem;
}

.fo-rate-cta__text {
  font-size: 0.875rem;
  color: var(--fd-text-muted, #6b7280);
}

/* ── Mobile responsive ── */
@media (max-width: 575px) {
  .fo-header {
    flex-direction: column;
    gap: 0.75rem;
    padding: 1.1rem;
  }

  .fo-header__actions {
    flex-direction: row;
    align-items: center;
    width: 100%;
    justify-content: flex-start;
  }

  .fo-tab { min-width: 80px; font-size: 0.65rem; }
}
</style>
