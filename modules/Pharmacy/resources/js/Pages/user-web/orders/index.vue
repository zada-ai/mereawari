<script>
import { Link } from '@inertiajs/vue3';
import PharmacyCustomerLayout from '../../../Components/PharmacyCustomerLayout.vue';
import LoadingSkeleton from '@/Components/LoadingSkeleton.vue';
import InfiniteScrollList from '@/Components/InfiniteScrollList.vue';
import { usePharmacyOrders } from '../../../composables/usePharmacyOrders.js';
import { usePharmacyLocation } from '../../../composables/usePharmacyLocation.js';

export default {
  components: {
    Link,
    PharmacyCustomerLayout,
    LoadingSkeleton,
    InfiniteScrollList,
  },
  props: {
    moduleName: String,
    googleMapKey: String,
    savedLocation: Object,
  },
  setup(props) {
    const { listOrders } = usePharmacyOrders();
    const { location, saveLocation } = usePharmacyLocation(props.savedLocation);

    return { listOrders, location, saveLocation };
  },
  data() {
    return {
      loading: false,
      loadingMore: false,
      error: '',
      orders: [],
      meta: { has_more: false, current_page: 0 },
    };
  },
  mounted() {
    this.loadOrders(true);
  },
  methods: {
    async onLocationSet(payload) {
      try {
        await this.saveLocation(payload);
      } catch (e) {
        this.error = 'Could not save your location. Please try again.';
      }
    },
    async loadOrders(reset = false) {
      if (reset) {
        this.loading = true;
        this.orders = [];
      } else {
        this.loadingMore = true;
      }

      this.error = '';
      const page = reset ? 1 : (this.meta.current_page || 0) + 1;

      try {
        const { data, meta } = await this.listOrders(page);
        this.meta = meta;
        this.orders = reset ? data : [...this.orders, ...data];
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load your orders.';
      } finally {
        this.loading = false;
        this.loadingMore = false;
      }
    },
    loadMore() {
      this.loadOrders(false);
    },
  },
};
</script>

<template>
  <PharmacyCustomerLayout
    title="Your orders"
    :module-name="moduleName"
    :google-map-key="googleMapKey"
    :saved-location="location"
    @location-set="onLocationSet"
  >
    <div class="container py-4 py-lg-5">
      <div class="ph-page-hero">
        <h1 class="ph-page-hero__title">Your orders</h1>
      </div>

      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }}</div>
      <LoadingSkeleton v-if="loading" type="list" :count="4" />

      <InfiniteScrollList v-else :has-more="meta.has_more" :loading="loadingMore" @load-more="loadMore">
        <div v-if="orders.length" class="ph-cart-list">
          <Link
            v-for="order in orders"
            :key="order.id"
            :href="`/pharmacy-delivery/orders/${order.id}`"
            class="ph-order-row"
          >
            <div>
              <h4 class="ph-cart-line__name mb-1">#{{ order.order_no }}</h4>
              <p class="ph-cart-line__unit mb-0">{{ order.store?.name }} · {{ new Date(order.created_at).toLocaleDateString() }}</p>
            </div>
            <div class="text-end">
              <div class="ph-order-row__status">{{ order.status_label }}</div>
              <div class="fw-bold">₹{{ order.total_price }}</div>
              <span
                v-if="order.rating_summary?.stars"
                class="ph-order-row__stars"
                :title="`Rated ${order.rating_summary.stars} out of 5`"
              >
                <i
                  v-for="star in 5"
                  :key="`${order.id}-star-${star}`"
                  :class="star <= order.rating_summary.stars ? 'ri-star-fill' : 'ri-star-line'"
                ></i>
              </span>
              <span v-else-if="order.rating_summary?.skipped" class="ph-order-row__stars text-muted small">
                Feedback skipped
              </span>
            </div>
          </Link>
        </div>

        <div v-else class="ph-empty-state">
          <div class="ph-empty-state__icon"><i class="ri-file-list-3-line"></i></div>
          <div class="ph-empty-state__title">No orders yet</div>
          <p class="ph-empty-state__text">Your pharmacy orders will show up here.</p>
          <Link href="/pharmacy-delivery/stores" class="btn btn-primary rounded-pill px-4">Browse stores</Link>
        </div>
      </InfiniteScrollList>
    </div>
  </PharmacyCustomerLayout>
</template>

<style scoped>
.ph-order-row__stars {
  display: inline-flex;
  align-items: center;
  gap: 0.1rem;
  margin-top: 0.35rem;
  padding: 0.3rem 0.65rem;
  border-radius: var(--ph-radius-pill);
  background: #fffbeb;
  color: #f59e0b;
  font-size: 0.8rem;
  line-height: 1;
}

.ph-order-row__stars i {
  font-size: 0.75rem;
}
</style>
