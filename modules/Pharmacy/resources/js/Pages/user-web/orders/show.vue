<script>
import { Link } from '@inertiajs/vue3';
import PharmacyCustomerLayout from '../../../Components/PharmacyCustomerLayout.vue';
import PharmacyOrderRatingForm from '../../../Components/PharmacyOrderRatingForm.vue';
import { usePharmacyOrders } from '../../../composables/usePharmacyOrders.js';
import { usePharmacyLocation } from '../../../composables/usePharmacyLocation.js';

const TRACK_STEPS = [
  { key: 'placed', label: 'Order placed', icon: 'ri-shopping-bag-3-line', statuses: ['pending_payment', 'placed'] },
  { key: 'awaiting_rx', label: 'Prescription review', icon: 'ri-file-list-3-line', statuses: ['awaiting_rx_verification'] },
  { key: 'accepted', label: 'Accepted', icon: 'ri-checkbox-circle-line', statuses: ['store_accepted'] },
  { key: 'dispensing', label: 'Dispensing', icon: 'ri-capsule-line', statuses: ['dispensing'] },
  { key: 'ready', label: 'Ready for pickup', icon: 'ri-takeaway-line', statuses: ['ready_for_pickup'] },
  { key: 'driver_assigned', label: 'Driver assigned', icon: 'ri-e-bike-line', statuses: ['driver_assigned'] },
  { key: 'on_the_way', label: 'Out for delivery', icon: 'ri-roadster-line', statuses: ['picked_up'] },
  { key: 'delivered', label: 'Delivered', icon: 'ri-map-pin-check-line', statuses: ['delivered', 'rated'] },
];

const STATUS_COLOR = {
  pending_payment: '#f59e0b',
  placed: '#3b82f6',
  awaiting_rx_verification: '#ef6c00',
  store_accepted: '#8b5cf6',
  dispensing: '#f97316',
  ready_for_pickup: '#6366f1',
  driver_assigned: '#0ea5e9',
  picked_up: '#0ea5e9',
  delivered: '#22c55e',
  rated: '#22c55e',
  rx_rejected: '#dc3545',
};

const TABS = [
  { key: 'summary', label: 'Order Summary', icon: 'ri-file-list-3-line' },
  { key: 'store', label: 'Store Info', icon: 'ri-store-2-line' },
  { key: 'delivery', label: 'Delivery', icon: 'ri-user-star-line' },
  { key: 'track', label: 'Track Order', icon: 'ri-map-pin-time-line' },
];

export default {
  components: {
    Link,
    PharmacyCustomerLayout,
    PharmacyOrderRatingForm,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
    order: Object,
  },
  setup(props) {
    const { fetchOrder, cancellationReasons, cancellationQuote, cancelOrder } = usePharmacyOrders();
    const { location, saveLocation } = usePharmacyLocation(props.savedLocation);

    return { fetchOrder, cancellationReasons, cancellationQuote, cancelOrder, location, saveLocation };
  },
  data() {
    return {
      currentOrder: this.order,
      tabs: TABS,
      trackSteps: TRACK_STEPS,
      activeTab: 'summary',
      showCancelForm: false,
      reasons: [],
      selectedReasonCode: '',
      quote: null,
      loadingQuote: false,
      cancelling: false,
      error: '',
      pollTimer: null,
      justPlaced: false,
    };
  },
  computed: {
    isCancelled() {
      return this.currentOrder.status.startsWith('cancelled') || this.currentOrder.status === 'auto_cancelled' || this.currentOrder.status === 'failed_delivery';
    },
    isRxRejected() {
      return this.currentOrder.status === 'rx_rejected';
    },
    currentStepIndex() {
      if (this.isCancelled || this.isRxRejected) {
        return -1;
      }

      for (let i = TRACK_STEPS.length - 1; i >= 0; i--) {
        if (TRACK_STEPS[i].statuses.includes(this.currentOrder.status)) {
          return i;
        }
      }

      return 0;
    },
    statusColor() {
      return STATUS_COLOR[this.currentOrder.status] || '#6b7280';
    },
    canRateOrder() {
      return Boolean(this.currentOrder.can_rate);
    },
    showRatingForm() {
      return this.canRateOrder || this.activeTab === 'rate';
    },
  },
  watch: {
    selectedReasonCode(code) {
      if (code) {
        this.loadQuote(code);
      } else {
        this.quote = null;
      }
    },
  },
  mounted() {
    if (!this.currentOrder.status.match(/delivered|rated|cancelled|auto_cancelled|failed_delivery|rx_rejected/)) {
      this.pollTimer = setInterval(this.refreshOrder, 15000);
    }

    if (sessionStorage.getItem('pharmacy_just_placed_order') === String(this.currentOrder.id)) {
      this.justPlaced = true;
      sessionStorage.removeItem('pharmacy_just_placed_order');
    }

    const params = new URLSearchParams(window.location.search);
    if (params.get('rate') === '1' && this.canRateOrder) {
      this.activeTab = 'rate';
    }
  },
  beforeUnmount() {
    if (this.pollTimer) {
      clearInterval(this.pollTimer);
    }
  },
  methods: {
    stepState(index) {
      if (this.isCancelled || this.isRxRejected) return 'cancelled';
      if (index < this.currentStepIndex) return 'done';
      if (index === this.currentStepIndex) return 'active';
      return 'pending';
    },
    async onLocationSet(payload) {
      try {
        await this.saveLocation(payload);
      } catch (e) {
        this.error = 'Could not save your location. Please try again.';
      }
    },
    async refreshOrder() {
      try {
        this.currentOrder = await this.fetchOrder(this.currentOrder.id);

        if (this.currentOrder.status.match(/delivered|rated|cancelled|auto_cancelled|failed_delivery|rx_rejected/) && this.pollTimer) {
          clearInterval(this.pollTimer);
        }
      } catch (e) {
        // ignore transient polling errors
      }
    },
    async openCancelForm() {
      this.showCancelForm = true;
      this.error = '';
      this.selectedReasonCode = '';
      this.quote = null;

      try {
        this.reasons = await this.cancellationReasons();
      } catch (e) {
        this.reasons = [];
      }
    },
    closeCancelForm() {
      this.showCancelForm = false;
      this.selectedReasonCode = '';
      this.quote = null;
    },
    async loadQuote(reasonCode) {
      this.loadingQuote = true;

      try {
        this.quote = await this.cancellationQuote(this.currentOrder.id, reasonCode);
      } catch (e) {
        this.quote = null;
      } finally {
        this.loadingQuote = false;
      }
    },
    async confirmCancel() {
      this.cancelling = true;
      this.error = '';

      try {
        this.currentOrder = await this.cancelOrder(this.currentOrder.id, null, this.selectedReasonCode || null);
        this.closeCancelForm();
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to cancel this order.';
      } finally {
        this.cancelling = false;
      }
    },
    onRatingComplete(order) {
      if (order) {
        this.currentOrder = order;
      } else {
        this.currentOrder = {
          ...this.currentOrder,
          user_rated: true,
          can_rate: false,
          status: 'rated',
          status_label: 'Rated',
        };
      }
    },
  },
};
</script>

<template>
  <PharmacyCustomerLayout
    :title="`Order #${currentOrder.order_no}`"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="ph-page-hero d-flex justify-content-between align-items-start flex-wrap gap-2">
        <div>
          <h1 class="ph-page-hero__title">Order #{{ currentOrder.order_no }}</h1>
          <p class="ph-page-hero__subtitle">{{ currentOrder.store?.name }} · {{ new Date(currentOrder.created_at).toLocaleString() }}</p>
        </div>
        <span class="ph-order-status-badge" :class="{ 'is-cancelled': isCancelled }">{{ currentOrder.status_label }}</span>
      </div>

      <div v-if="justPlaced" class="alert alert-success rounded-3 border-0 shadow-sm">Order placed successfully!</div>
      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <!-- Rate order CTA -->
      <div v-if="canRateOrder" class="ph-cart-summary ph-rate-cta mb-3">
        <div class="ph-rate-cta__body">
          <div>
            <div class="ph-rate-cta__title"><i class="ri-star-smile-line"></i> How was your order?</div>
            <p class="ph-rate-cta__text mb-0">Rate the store, items, and delivery partner — or skip for now.</p>
          </div>
          <button type="button" class="btn btn-primary rounded-pill px-4" @click="activeTab = 'rate'">
            Rate your order
          </button>
        </div>
      </div>

      <!-- Tabs -->
      <div class="ph-order-tabs">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          type="button"
          class="ph-order-tab"
          :class="{ 'is-active': activeTab === tab.key }"
          @click="activeTab = tab.key"
        >
          <i :class="tab.icon"></i> {{ tab.label }}
        </button>
      </div>

      <!-- Summary tab -->
      <div v-if="activeTab === 'summary'" class="sf-split">
        <div class="sf-split__main">
          <div class="ph-cart-summary mb-4">
            <h5 class="mb-3">Items</h5>
            <div class="ph-cart-list">
              <div v-for="item in currentOrder.items" :key="item.id" class="ph-cart-line">
                <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="ph-cart-line__image" />
                <div class="ph-cart-line__body">
                  <h4 class="ph-cart-line__name">{{ item.name }}</h4>
                  <p class="ph-cart-line__unit">Qty {{ item.quantity }} × ₹{{ item.unit_price }}</p>
                </div>
                <div class="ph-cart-line__total">₹{{ item.line_total }}</div>
              </div>
            </div>
          </div>

          <div v-if="currentOrder.delivery_address" class="ph-cart-summary">
            <h5 class="mb-2">Delivery address</h5>
            <p class="text-muted mb-0">{{ currentOrder.delivery_address }}</p>
          </div>
        </div>

        <div class="sf-split__aside sf-split__aside--sticky">
          <div class="ph-cart-summary mb-4">
            <h5 class="mb-3">Summary</h5>
            <div class="ph-cart-summary__row"><span>Base price</span><span>₹{{ currentOrder.base_price }}</span></div>
            <div class="ph-cart-summary__row"><span>Delivery fee</span><span>₹{{ currentOrder.delivery_fee }}</span></div>
            <div v-if="currentOrder.service_tax" class="ph-cart-summary__row"><span>Service tax</span><span>₹{{ currentOrder.service_tax }}</span></div>
            <div v-if="currentOrder.convenience_fee" class="ph-cart-summary__row"><span>Convenience fee</span><span>₹{{ currentOrder.convenience_fee }}</span></div>
            <div v-if="currentOrder.discount" class="ph-cart-summary__row text-success"><span>Discount</span><span>−₹{{ currentOrder.discount }}</span></div>
            <hr />
            <div class="ph-cart-summary__row"><strong>Total</strong><strong>₹{{ currentOrder.total_price }}</strong></div>
            <p class="text-muted small mt-2 mb-0">Payment: {{ currentOrder.payment_method }} · {{ currentOrder.is_paid ? 'Paid' : 'Unpaid' }}</p>
          </div>

          <div v-if="currentOrder.can_cancel" class="ph-cart-summary">
            <template v-if="!showCancelForm">
              <button type="button" class="btn btn-outline-danger w-100" @click="openCancelForm">Cancel order</button>
            </template>
            <template v-else>
              <h5 class="mb-3">Cancel this order?</h5>
              <select v-model="selectedReasonCode" class="form-select mb-3">
                <option value="">Select a reason</option>
                <option v-for="reason in reasons" :key="reason.code" :value="reason.code">{{ reason.label }}</option>
              </select>

              <div v-if="loadingQuote" class="text-muted small mb-3">Calculating refund…</div>

              <div v-else-if="quote" class="ph-cancel-quote mb-3">
                <p v-if="quote.warning_message" class="text-warning small mb-2">
                  <i class="ri-error-warning-line"></i> {{ quote.warning_message }}
                </p>
                <div v-for="row in quote.breakdown" :key="row.code" class="ph-cart-summary__row">
                  <span>{{ row.label }}</span>
                  <span>₹{{ row.amount }}</span>
                </div>
                <p class="text-muted small mt-2 mb-0">{{ quote.refund_eta_message }}</p>
              </div>

              <div class="d-flex gap-2">
                <button type="button" class="btn btn-outline-secondary flex-fill" @click="closeCancelForm">Keep order</button>
                <button
                  type="button"
                  class="btn btn-danger flex-fill"
                  :disabled="cancelling || !selectedReasonCode"
                  @click="confirmCancel"
                >
                  {{ cancelling ? 'Cancelling…' : 'Confirm cancel' }}
                </button>
              </div>
            </template>
          </div>
        </div>
      </div>

      <!-- Rate order tab -->
      <div v-if="activeTab === 'rate' && showRatingForm" style="max-width: 640px;">
        <PharmacyOrderRatingForm
          :order-id="currentOrder.id"
          @submitted="onRatingComplete"
          @skipped="onRatingComplete"
        />
      </div>

      <!-- Store tab -->
      <div v-if="activeTab === 'store'" class="ph-cart-summary" style="max-width: 560px;">
        <div class="d-flex align-items-center gap-3 mb-3">
          <img v-if="currentOrder.store?.logo_url" :src="currentOrder.store.logo_url" :alt="currentOrder.store.name" class="ph-store-header__logo" style="width: 64px; height: 64px;" />
          <div v-else class="ph-empty-state__icon m-0" style="width: 64px; height: 64px;"><i class="ri-capsule-line"></i></div>
          <div>
            <h5 class="mb-1">{{ currentOrder.store?.name }}</h5>
            <Link v-if="currentOrder.store?.slug" :href="`/pharmacy-delivery/stores/${currentOrder.store.slug}`" class="small">Visit store</Link>
          </div>
        </div>
        <p v-if="currentOrder.store?.address" class="text-muted mb-0">
          <i class="ri-map-pin-line me-1"></i> {{ currentOrder.store.address }}
        </p>
      </div>

      <!-- Delivery tab -->
      <div v-if="activeTab === 'delivery'" class="ph-cart-summary" style="max-width: 560px;">
        <template v-if="currentOrder.tracking?.driver_name">
          <div class="d-flex align-items-center gap-3 mb-3">
            <img v-if="currentOrder.tracking.driver_image" :src="currentOrder.tracking.driver_image" alt="" class="ph-store-header__logo rounded-circle" style="width: 64px; height: 64px;" />
            <div v-else class="ph-empty-state__icon m-0 rounded-circle" style="width: 64px; height: 64px;"><i :class="currentOrder.tracking.vehicle_type_icon ? `ri-${currentOrder.tracking.vehicle_type_icon}-line` : 'ri-user-3-line'"></i></div>
            <div class="flex-grow-1">
              <h5 class="mb-1">{{ currentOrder.tracking.driver_name }}</h5>
              <p v-if="currentOrder.tracking.trip_started" class="text-success small mb-0">On the way</p>
              <p v-else-if="currentOrder.tracking.trip_arrived" class="text-success small mb-0">Arrived at the store</p>
              <p v-else class="text-muted small mb-0">Assigned to your order</p>
            </div>
            <a v-if="currentOrder.tracking.driver_mobile" :href="`tel:${currentOrder.tracking.driver_mobile}`" class="btn btn-outline-primary btn-sm">
              <i class="ri-phone-fill"></i> Call
            </a>
          </div>
          <p v-if="currentOrder.otp" class="mb-0">Delivery OTP: <strong>{{ currentOrder.otp }}</strong></p>
        </template>
        <div v-else class="ph-empty-state">
          <div class="ph-empty-state__icon"><i class="ri-e-bike-line"></i></div>
          <div class="ph-empty-state__title">No delivery partner assigned yet</div>
          <p class="ph-empty-state__text">We'll show driver details here once one is assigned.</p>
        </div>
      </div>

      <!-- Track tab -->
      <div v-if="activeTab === 'track'">
        <div v-if="currentOrder.prescription" class="ph-rx-status-panel">
          <h5 class="mb-2"><i class="ri-file-list-3-line"></i> Prescription status</h5>
          <span
            class="ph-order-status-badge"
            :class="{ 'is-cancelled': currentOrder.prescription.status === 'rejected' }"
          >{{ currentOrder.prescription.status }}</span>
          <ul class="list-unstyled small mt-2 mb-0">
            <li v-for="(item, idx) in currentOrder.prescription.items" :key="idx">
              {{ item.product_name }} —
              <span v-if="item.quantity_approved === null">pending review</span>
              <span v-else-if="item.quantity_approved > 0">approved ({{ item.quantity_approved }}/{{ item.quantity_requested }})</span>
              <span v-else class="text-danger">rejected</span>
            </li>
          </ul>
          <p v-if="currentOrder.prescription.rejection_reason" class="text-danger small mt-2 mb-0">
            Reason: {{ currentOrder.prescription.rejection_reason }}
          </p>
          <a v-if="currentOrder.prescription.file_url" :href="currentOrder.prescription.file_url" target="_blank" class="small d-inline-block mt-2">
            View uploaded file
          </a>
        </div>

        <div class="ph-cart-summary">
          <h5 class="mb-4">Order progress</h5>

          <div v-if="isRxRejected" class="ph-empty-state">
            <div class="ph-empty-state__icon"><i class="ri-file-forbid-line"></i></div>
            <div class="ph-empty-state__title">Prescription rejected</div>
            <p class="ph-empty-state__text">
              The pharmacy couldn't approve your prescription for this order, so it wasn't processed further.
            </p>
            <Link href="/pharmacy-delivery/stores" class="btn btn-primary rounded-pill px-4">Browse stores</Link>
          </div>

          <div v-else-if="isCancelled" class="ph-empty-state">
            <div class="ph-empty-state__icon"><i class="ri-close-circle-line"></i></div>
            <div class="ph-empty-state__title">Order cancelled</div>
            <p class="ph-empty-state__text">
              This order was cancelled{{ currentOrder.cancelled_at ? ' on ' + new Date(currentOrder.cancelled_at).toLocaleDateString() : '' }}.
            </p>
            <Link href="/pharmacy-delivery/stores" class="btn btn-primary rounded-pill px-4">Browse stores</Link>
          </div>

          <div v-else class="ph-tracker">
          <div
            v-for="(step, index) in trackSteps"
            :key="step.key"
            class="ph-tracker__step"
            :class="`is-${stepState(index)}`"
          >
            <div v-if="index > 0" class="ph-tracker__line" :class="`is-${stepState(index)}`"></div>
            <div class="ph-tracker__node">
              <i :class="step.icon"></i>
              <div v-if="stepState(index) === 'active'" class="ph-tracker__pulse"></div>
            </div>
            <div class="ph-tracker__label">{{ step.label }}</div>
            <div v-if="stepState(index) === 'done'" class="ph-tracker__sublabel is-done"><i class="ri-check-line"></i> Done</div>
            <div v-else-if="stepState(index) === 'active'" class="ph-tracker__sublabel">In progress…</div>
          </div>
        </div>

          <div v-if="!isCancelled && !isRxRejected" class="ph-eta-card mt-4">
            <i class="ri-timer-line"></i>
            <div class="flex-grow-1">Current status</div>
            <div :style="{ color: statusColor }" class="fw-bold">{{ currentOrder.status_label }}</div>
          </div>
        </div>
      </div>

      <div class="mt-4">
        <Link href="/pharmacy-delivery/orders" class="btn btn-link px-0">
          <i class="ri-arrow-left-line"></i> Back to orders
        </Link>
      </div>
    </div>
  </PharmacyCustomerLayout>
</template>

<style scoped>
.ph-order-tabs {
  display: flex;
  gap: 0.5rem;
  overflow-x: auto;
  margin-bottom: 1.5rem;
  border-bottom: 1px solid var(--ph-border);
}

.ph-order-tab {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.75rem 1rem;
  border: none;
  background: none;
  color: var(--ph-text-muted);
  font-weight: 600;
  font-size: 0.9rem;
  white-space: nowrap;
  cursor: pointer;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  transition: color 0.15s ease, border-color 0.15s ease;
}

.ph-order-tab:hover {
  color: var(--ph-text);
}

.ph-order-tab.is-active {
  color: var(--ph-primary);
  border-bottom-color: var(--ph-primary);
}

.ph-rate-cta__body {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  flex-wrap: wrap;
}

.ph-rate-cta__title {
  font-weight: 700;
  font-size: 1rem;
  margin-bottom: 0.25rem;
}

.ph-rate-cta__text {
  font-size: 0.875rem;
  color: var(--ph-text-muted);
}

.ph-cancel-quote {
  background: var(--ph-bg);
  border-radius: var(--ph-radius-sm);
  padding: 0.85rem;
}

.ph-tracker {
  display: flex;
  flex-direction: column;
}

.ph-tracker__step {
  position: relative;
  display: flex;
  align-items: center;
  gap: 1rem;
  padding-bottom: 1.75rem;
}

.ph-tracker__step:last-child {
  padding-bottom: 0;
}

.ph-tracker__line {
  position: absolute;
  left: 19px;
  top: -1.75rem;
  height: 1.75rem;
  width: 2px;
  background: var(--ph-border);
}

.ph-tracker__line.is-done,
.ph-tracker__line.is-active {
  background: var(--ph-primary);
}

.ph-tracker__node {
  position: relative;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--ph-bg);
  color: var(--ph-text-muted);
  flex-shrink: 0;
  z-index: 1;
}

.ph-tracker__step.is-done .ph-tracker__node,
.ph-tracker__step.is-active .ph-tracker__node {
  background: var(--ph-primary);
  color: #fff;
}

.ph-tracker__step.is-cancelled .ph-tracker__node {
  background: var(--ph-bg);
  color: var(--ph-border);
}

.ph-tracker__pulse {
  position: absolute;
  inset: -5px;
  border-radius: 50%;
  border: 2px solid var(--ph-primary);
  animation: ph-pulse 1.6s ease-out infinite;
}

@keyframes ph-pulse {
  0% { transform: scale(0.9); opacity: 0.8; }
  100% { transform: scale(1.4); opacity: 0; }
}

.ph-tracker__label {
  font-weight: 600;
  flex: 1;
}

.ph-tracker__sublabel {
  font-size: 0.8rem;
  color: var(--ph-text-muted);
}

.ph-tracker__sublabel.is-done {
  color: var(--ph-primary);
}

.ph-eta-card {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.85rem 1rem;
  border-radius: var(--ph-radius-md);
  background: var(--ph-bg);
}
</style>
