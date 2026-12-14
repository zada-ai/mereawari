<script>
import StorePortalLayout from '../../Components/StorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import { ref, watch, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { useStoreOrderRealtime } from '../../composables/useStoreOrderRealtime.js';
import SpDashboardTemplate from '../../Components/store-ui/SpDashboardTemplate.vue';
import SpAlert from '../../Components/store-ui/SpAlert.vue';
import SpStatCard from '../../Components/store-ui/SpStatCard.vue';
import SpCard from '../../Components/store-ui/SpCard.vue';
import SpSwitch from '../../Components/store-ui/SpSwitch.vue';

export default {
  components: {
    StorePortalLayout,
    Link,
    SpDashboardTemplate,
    SpAlert,
    SpStatCard,
    SpCard,
    SpSwitch,
  },
  props: {
    storePortal: Object,
    app_for: String,
    stats: Object,
  },
  setup(props) {
    const { state: realtime } = useStoreOrderRealtime();
    const isOpen = ref(Boolean(props.storePortal?.currentStore?.is_open));
    const togglingOpen = ref(false);
    const liveStats = ref({
      today_orders: props.stats?.today_orders ?? 0,
      today_revenue: props.stats?.today_revenue ?? 0,
      pending_orders: props.stats?.pending_orders ?? 0,
      preparing_orders: props.stats?.preparing_orders ?? 0,
      today_pos_orders: props.stats?.today_pos_orders ?? 0,
      today_online_orders: props.stats?.today_online_orders ?? 0,
    });

    const syncFromRealtime = () => {
      if (realtime.stats.pending_orders !== undefined) {
        liveStats.value.pending_orders = realtime.stats.pending_orders;
      }
      if (realtime.stats.preparing_orders !== undefined) {
        liveStats.value.preparing_orders = realtime.stats.preparing_orders;
      }
    };

    const refreshStats = async () => {
      try {
        const response = await axios.get('/food-delivery/store/dashboard/stats');
        const stats = response.data?.stats;

        if (!stats) {
          return;
        }

        if (response.data?.is_open !== undefined) {
          isOpen.value = Boolean(response.data.is_open);
        }

        liveStats.value = {
          today_orders: stats.today_orders ?? 0,
          today_revenue: stats.today_revenue ?? 0,
          pending_orders: stats.pending_orders ?? 0,
          preparing_orders: stats.preparing_orders ?? 0,
          today_pos_orders: stats.today_pos_orders ?? 0,
          today_online_orders: stats.today_online_orders ?? 0,
        };
        syncFromRealtime();
      } catch (error) {
        resetStatsFromProps();
      }
    };

    const resetStatsFromProps = () => {
      liveStats.value = {
        today_orders: props.stats?.today_orders ?? 0,
        today_revenue: props.stats?.today_revenue ?? 0,
        pending_orders: props.stats?.pending_orders ?? 0,
        preparing_orders: props.stats?.preparing_orders ?? 0,
        today_pos_orders: props.stats?.today_pos_orders ?? 0,
        today_online_orders: props.stats?.today_online_orders ?? 0,
      };
      syncFromRealtime();
    };

    watch(() => ({ ...realtime.stats }), () => syncFromRealtime(), { deep: true });
    watch(() => props.storePortal?.currentStore?.id, (storeId, previousId) => {
      if (storeId && previousId && storeId !== previousId) refreshStats();
    });
    watch(() => props.stats, () => resetStatsFromProps(), { deep: true });

    const onBranchChanged = () => refreshStats();

    onMounted(() => {
      resetStatsFromProps();
      isOpen.value = Boolean(props.storePortal?.currentStore?.is_open);
      refreshStats();
      window.addEventListener('food-store-branch-changed', onBranchChanged);
    });

    onUnmounted(() => {
      window.removeEventListener('food-store-branch-changed', onBranchChanged);
    });

    const toggleOpen = async () => {

      const next = !isOpen.value;
      togglingOpen.value = true;
      try {
        const { data } = await axios.post('/food-delivery/store/dashboard/toggle-open', { is_open: next });
        isOpen.value = Boolean(data.is_open);
        Swal.fire('Updated', data.successMessage || 'Store status updated.', 'success');
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Unable to update store status.', 'error');
      } finally {
        togglingOpen.value = false;
      }
    };

    const onOpenToggle = async () => {
      await toggleOpen();
    };

    return { liveStats, isOpen, togglingOpen, toggleOpen, onOpenToggle };
  },
};
</script>

<template>
  <StorePortalLayout title="Dashboard" :store-portal="storePortal" :app_for="app_for">
    <SpDashboardTemplate>
      <template #alert>
        <SpAlert v-if="storePortal.accessLevel === 'owner_pending'" variant="warning" title="Account pending approval">
          Upload required documents to continue.
          <Link href="/food-delivery/store/documents" class="fw-semibold">Go to documents →</Link>
        </SpAlert>
        <SpAlert v-else-if="storePortal.accessLevel === 'branch_setup'" variant="info" title="Branch setup in progress">
          Complete branch documents and wait for branch approval to unlock menu and orders.
        </SpAlert>
      </template>

      <template #status>
        <SpCard v-if="storePortal.canManageMenu && storePortal.currentStore" class="mb-4">
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div>
              <div class="sp-section-title">{{ isOpen ? 'Store is open' : 'Store is closed' }}</div>
              <p class="sp-caption mb-0">Customers {{ isOpen ? 'can' : 'cannot' }} place new orders right now</p>
            </div>
            <SpSwitch
              :model-value="isOpen"
              :label="isOpen ? 'Open' : 'Closed'"
              :disabled="togglingOpen"
              @update:model-value="onOpenToggle"
            />
          </div>
        </SpCard>
      </template>

      <template #stats>
        <div class="sp-stat-grid sp-stat-grid--4 mb-4">
          <SpStatCard label="Today's orders" :value="liveStats.today_orders" icon="ri-shopping-bag-3-line" />
          <SpStatCard label="Today's revenue" :value="`₹${Number(liveStats.today_revenue || 0).toFixed(0)}`" icon="ri-money-rupee-circle-line" />
          <SpStatCard label="New orders" :value="liveStats.pending_orders" icon="ri-notification-badge-line" />
          <SpStatCard label="In kitchen" :value="liveStats.preparing_orders" icon="ri-fire-line" />
          <SpStatCard v-if="storePortal.canUsePos" label="POS orders today" :value="liveStats.today_pos_orders || 0" icon="ri-computer-line" />
          <SpStatCard v-if="storePortal.canUsePos" label="Online orders today" :value="liveStats.today_online_orders || 0" icon="ri-smartphone-line" />
        </div>
      </template>

      <template #actions>
        <SpCard>
          <template #header>
            <div>
              <div class="sp-section-title">Quick actions</div>
              <p class="sp-caption mb-0">Jump to common tasks for your branch</p>
            </div>
          </template>
          <div class="sp-quick-actions">
            <Link v-if="storePortal.canUsePos" href="/food-delivery/store/pos" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-computer-line" /></span>
              <span class="fw-semibold">Open POS</span>
            </Link>
            <Link v-if="storePortal.canManageOrders" href="/food-delivery/store/orders" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-shopping-bag-3-line" /></span>
              <span class="fw-semibold">View orders</span>
              <span v-if="liveStats.pending_orders > 0" class="sp-badge sp-badge--danger">{{ liveStats.pending_orders }} new</span>
            </Link>
            <Link v-if="storePortal.canManageMenu" href="/food-delivery/store/menu" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-restaurant-line" /></span>
              <span class="fw-semibold">Manage menu</span>
            </Link>
            <Link v-if="storePortal.canViewReports" href="/food-delivery/store/reports" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-bar-chart-line" /></span>
              <span class="fw-semibold">View reports</span>
            </Link>
            <Link href="/food-delivery/store/branches" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-store-2-line" /></span>
              <span class="fw-semibold">Switch branch</span>
            </Link>
            <Link href="/food-delivery/store/documents" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-file-list-3-line" /></span>
              <span class="fw-semibold">Documents</span>
            </Link>
          </div>
        </SpCard>
      </template>
    </SpDashboardTemplate>
  </StorePortalLayout>
</template>
