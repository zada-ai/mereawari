<script>
import { Head, Link } from '@inertiajs/vue3';
import FoodCustomerLayout from '../../../Components/FoodCustomerLayout.vue';
import { useFoodLocation } from '../../../composables/useFoodLocation.js';
import axios from 'axios';

const STATUS_LABELS = {
  pending: 'Pending',
  accepted: 'Accepted',
  preparing: 'Preparing',
  ready: 'Ready',
  picked_up: 'Picked up',
  delivered: 'Delivered',
  cancelled: 'Cancelled',
};

const STATUS_CLASSES = {
  pending: 'fd-status--pending',
  accepted: 'fd-status--accepted',
  preparing: 'fd-status--preparing',
  ready: 'fd-status--ready',
  picked_up: 'fd-status--picked-up',
  delivered: 'fd-status--delivered',
  cancelled: 'fd-status--cancelled',
};

export default {
  components: {
    Head,
    Link,
    FoodCustomerLayout,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
  },
  setup(props) {
    const { location, hasLocation, saveLocation } = useFoodLocation(props.savedLocation);

    return { location, hasLocation, saveLocation };
  },
  data() {
    return {
      orders: [],
      meta: { current_page: 1, last_page: 1, total: 0 },
      loading: true,
      error: '',
      currentPage: 1,
    };
  },
  mounted() {
    this.loadOrders(1);
  },
  methods: {
    async onLocationSet(payload) {
      await this.saveLocation(payload);
    },
    async loadOrders(page) {
      this.loading = true;
      this.error = '';
      try {
        const response = await axios.get('/api/v1/food/orders', {
          params: { page, per_page: 15 },
          withCredentials: true,
        });
        this.orders = response.data?.data || [];
        this.meta = response.data?.meta || { current_page: page, last_page: 1, total: 0 };
        this.currentPage = page;
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load orders.';
      } finally {
        this.loading = false;
      }
    },
    statusLabel(status) {
      return STATUS_LABELS[status] || status;
    },
    statusClass(status) {
      return STATUS_CLASSES[status] || '';
    },
    formatDate(dateStr) {
      if (!dateStr) return '';
      const d = new Date(dateStr);
      return d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
    },
    goToPage(page) {
      if (page < 1 || page > this.meta.last_page) return;
      this.loadOrders(page);
      window.scrollTo({ top: 0, behavior: 'smooth' });
    },
  },
};
</script>

<template>
  <FoodCustomerLayout
    title="My Orders"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <Head title="My Orders" />

    <div class="container py-4 py-lg-5">
      <div class="fd-page-hero mb-4">
        <h1 class="fd-page-hero__title">My Orders</h1>
        <p class="fd-page-hero__subtitle">Track and review your past food orders</p>
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>

      <div v-if="loading" class="text-center py-5">
        <div class="spinner-border text-primary" role="status"></div>
        <p class="text-muted mt-3 mb-0">Loading orders…</p>
      </div>

      <template v-else-if="orders.length">
        <div class="food-orders__list">
          <div v-for="order in orders" :key="order.id" class="food-order-card">
            <div class="food-order-card__header">
              <div>
                <div class="food-order-card__no">Order #{{ order.order_no || order.id }}</div>
                <div class="food-order-card__store">{{ order.store?.name || order.store_name }}</div>
              </div>
              <span
                v-if="order.rating_summary?.stars"
                class="food-order-card__stars"
                :title="`Rated ${order.rating_summary.stars} out of 5`"
              >
                <i
                  v-for="star in 5"
                  :key="`${order.id}-star-${star}`"
                  :class="star <= order.rating_summary.stars ? 'ri-star-fill' : 'ri-star-line'"
                ></i>
              </span>
              <span
                v-else-if="order.rating_summary?.skipped"
                class="food-order-card__status fd-status--skipped"
              >
                Skipped
              </span>
              <span
                v-else
                class="food-order-card__status"
                :class="statusClass(order.status)"
              >
                {{ order.status_label || statusLabel(order.status) }}
              </span>
            </div>
            <div class="food-order-card__meta">
              <span><i class="ri-calendar-line"></i> {{ formatDate(order.created_at) }}</span>
              <span v-if="order.item_count"><i class="ri-restaurant-line"></i> {{ order.item_count }} item{{ order.item_count !== 1 ? 's' : '' }}</span>
              <span class="food-order-card__total"><i class="ri-money-rupee-circle-line"></i> ₹{{ Number(order.total_price || 0).toFixed(0) }}</span>
            </div>
            <div class="food-order-card__actions">
              <Link
                v-if="order.can_rate"
                :href="`/food-delivery/orders/${order.id}?rate=1`"
                class="food-order-card__rate"
              >
                <i class="ri-star-smile-line"></i> Rate
              </Link>
              <Link :href="`/food-delivery/orders/${order.id}`" class="food-order-card__link">
                View details <i class="ri-arrow-right-line"></i>
              </Link>
            </div>
          </div>
        </div>

        <!-- Pagination -->
        <div v-if="meta.last_page > 1" class="food-orders__pagination">
          <button
            type="button"
            class="food-orders__page-btn"
            :disabled="currentPage <= 1"
            @click="goToPage(currentPage - 1)"
          >
            <i class="ri-arrow-left-s-line"></i> Prev
          </button>
          <span class="food-orders__page-info">Page {{ currentPage }} of {{ meta.last_page }}</span>
          <button
            type="button"
            class="food-orders__page-btn"
            :disabled="currentPage >= meta.last_page"
            @click="goToPage(currentPage + 1)"
          >
            Next <i class="ri-arrow-right-s-line"></i>
          </button>
        </div>
      </template>

      <div v-else class="fd-empty-state">
        <div class="fd-empty-state__icon"><i class="ri-file-list-3-line"></i></div>
        <div class="fd-empty-state__title">No orders yet</div>
        <p class="fd-empty-state__text">You haven't placed any food orders. Browse restaurants to get started!</p>
        <Link href="/food-delivery/restaurants" class="btn btn-primary rounded-pill px-4">
          Browse restaurants
        </Link>
      </div>
    </div>
  </FoodCustomerLayout>
</template>

<style scoped>
.food-orders__list {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.food-order-card {
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-md, 14px);
  padding: 1.25rem;
  box-shadow: var(--fd-shadow-sm);
}

.food-order-card__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 0.75rem;
  margin-bottom: 0.75rem;
}

.food-order-card__no {
  font-size: 0.8rem;
  color: var(--fd-text-muted, #6b7280);
  margin-bottom: 0.2rem;
}

.food-order-card__store {
  font-weight: 700;
  font-size: 1rem;
}

.food-order-card__status {
  padding: 0.3rem 0.8rem;
  border-radius: var(--fd-radius-pill);
  font-size: 0.75rem;
  font-weight: 700;
  white-space: nowrap;
}

.fd-status--pending   { background: #fff3cd; color: #856404; }
.fd-status--accepted  { background: #cfe2ff; color: #084298; }
.fd-status--preparing { background: #fff3cd; color: #856404; }
.fd-status--ready     { background: #d1ecf1; color: #0c5460; }
.fd-status--picked-up { background: #d1ecf1; color: #0c5460; }
.fd-status--delivered { background: #d4edda; color: #155724; }
.fd-status--cancelled { background: #f8d7da; color: #842029; }
.fd-status--skipped { background: #f3f4f6; color: #6b7280; }

.food-order-card__stars {
  display: inline-flex;
  align-items: center;
  gap: 0.1rem;
  padding: 0.3rem 0.65rem;
  border-radius: var(--fd-radius-pill);
  background: #fffbeb;
  color: #f59e0b;
  font-size: 0.95rem;
  line-height: 1;
}

.food-order-card__stars i {
  font-size: 0.85rem;
}

.food-order-card__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.75rem;
  font-size: 0.8rem;
  color: var(--fd-text-muted, #6b7280);
  margin-bottom: 0.75rem;
}

.food-order-card__meta i {
  margin-right: 0.2rem;
}

.food-order-card__total {
  font-weight: 700;
  color: var(--fd-text, #1a1a2e);
}

.food-order-card__actions {
  display: flex;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
}

.food-order-card__rate {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  font-size: 0.875rem;
  font-weight: 700;
  color: #b45309;
  text-decoration: none;
}

.food-order-card__link {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--fd-primary, #e23744);
  text-decoration: none;
}

.food-order-card__link:hover {
  text-decoration: underline;
}

.food-orders__pagination {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 1rem;
  margin-top: 2rem;
}

.food-orders__page-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;
  padding: 0.55rem 1.1rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.1));
  border-radius: var(--fd-radius-pill);
  background: var(--fd-surface, #fff);
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: all 0.15s ease;
}

.food-orders__page-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.food-orders__page-btn:not(:disabled):hover {
  border-color: var(--fd-primary, #e23744);
  color: var(--fd-primary, #e23744);
}

.food-orders__page-info {
  font-size: 0.875rem;
  color: var(--fd-text-muted, #6b7280);
}
</style>
