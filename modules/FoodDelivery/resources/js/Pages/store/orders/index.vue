<script>
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { useStoreOrderRealtime } from '../../../composables/useStoreOrderRealtime.js';
import SpWorkspaceTemplate from '../../../Components/store-ui/SpWorkspaceTemplate.vue';
import SpTabs from '../../../Components/store-ui/SpTabs.vue';
import SpFilterBar from '../../../Components/store-ui/SpFilterBar.vue';
import SpSpinner from '../../../Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../Components/store-ui/SpEmptyState.vue';
import SpAlert from '../../../Components/store-ui/SpAlert.vue';
import SpButton from '../../../Components/store-ui/SpButton.vue';

const tabs = [
  { key: 'placed', label: 'New' },
  { key: 'store_accepted', label: 'Accepted' },
  { key: 'preparing', label: 'Preparing' },
  { key: 'ready_for_pickup', label: 'Ready' },
  { key: 'delivered', label: 'Completed' },
];

const channelFilters = [
  { key: '', label: 'All channels' },
  { key: 'online', label: 'Online' },
  { key: 'pos', label: 'POS' },
];

/** App checkout offers cash / wallet / online (gateway = card + UPI). POS adds card + UPI if enabled. */

const normalizeOrderStatus = (status) => {
  if (status && typeof status === 'object') {
    return String(status.value || status.name || '').toLowerCase();
  }

  return String(status || '').toLowerCase();
};

const actionConfirmText = {
  accept: 'Accept this order?',
  reject: 'Reject this order?',
  preparing: 'Mark as preparing?',
  ready: 'Mark ready for pickup?',
  complete: 'Mark order complete?',
};

export default {
  components: {
    StorePortalLayout,
    Link,
    SpWorkspaceTemplate,
    SpTabs,
    SpFilterBar,
    SpSpinner,
    SpEmptyState,
    SpAlert,
    SpButton,
  },
  props: {
    storePortal: Object,
    app_for: String,
    initialStatus: { type: String, default: 'placed' },
  },
  setup(props) {
    const activeTab = ref(props.initialStatus);
    const channelFilter = ref('');
    const paymentFilter = ref('');
    const dateFrom = ref('');
    const dateTo = ref('');
    const orders = ref([]);
    const loading = ref(false);
    const updatingId = ref(null);
    const meta = ref({});
    const statusCounts = ref({});
    const newOrdersHint = ref(false);
    const { state: realtime, syncPendingFromOrders, acknowledgeOrder, getCountdownSeconds, formatCountdownSeconds } = useStoreOrderRealtime();
    let fetchTimer = null;
    let pollTimer = null;

    const paymentFilters = computed(() => {
      const options = [
        { key: '', label: 'All payments' },
        { key: 'online', label: 'Online (Card / UPI)' },
        { key: 'cash', label: 'Cash / COD' },
        { key: 'wallet', label: 'Wallet' },
      ];

      // POS-only tender types — only when this branch can take POS orders.
      if (props.storePortal?.canUsePos) {
        options.push(
          { key: 'card', label: 'Card (POS)' },
          { key: 'upi', label: 'UPI (POS)' },
        );
      }

      return options;
    });

    const fetchOrders = async () => {
      loading.value = true;
      newOrdersHint.value = false;

      try {
        const response = await axios.get('/food-delivery/store/orders/list', {
          params: {
            status: activeTab.value,
            channel: channelFilter.value || undefined,
            payment: paymentFilter.value || undefined,
            date_from: dateFrom.value || undefined,
            date_to: dateTo.value || undefined,
            per_page: 20,
          },
        });
        orders.value = response.data.orders || [];
        meta.value = response.data.meta || {};
        statusCounts.value = response.data.meta?.status_counts || {};

        if (activeTab.value === 'placed') {
          syncPendingFromOrders(orders.value);
        }
      } catch (error) {
        Swal.fire(
          'Error',
          error.response?.data?.message
            || error.response?.data?.alertMessage
            || 'Unable to load orders.',
          'error',
        );
      } finally {
        loading.value = false;
      }
    };

    const matchesChannel = (channel) => {
      if (!channelFilter.value) {
        return true;
      }

      return channel === channelFilter.value;
    };

    const snapshotToRow = (event) => ({
      id: event.orderId || event.order_id,
      order_no: event.order_no,
      status: event.status,
      total_price: event.total_price,
      order_channel: event.channel,
      user: {
        name: event.customer_name,
        mobile: event.customer_mobile,
      },
      items: Array.from({ length: event.items_count || 0 }),
    });

    const scheduleFetch = () => {
      if (fetchTimer) {
        window.clearTimeout(fetchTimer);
      }

      fetchTimer = window.setTimeout(() => {
        fetchOrders();
      }, 400);
    };

    const applyOrderEvent = (event) => {
      if (!event?.orderId && !event?.order_id) {
        return;
      }

      const orderId = event.orderId || event.order_id;

      if (event.event_type === 'order_cancelled') {
        orders.value = orders.value.filter((order) => order.id !== orderId);
        return;
      }

      const status = normalizeOrderStatus(event.status);
      const channel = event.channel;
      const matchesTab = activeTab.value === status;

      if (!matchesTab) {
        orders.value = orders.value.filter((order) => order.id !== orderId);

        if (event.event_type === 'new_order' && activeTab.value === 'placed') {
          newOrdersHint.value = true;
        }

        return;
      }

      if (!matchesChannel(channel)) {
        orders.value = orders.value.filter((order) => order.id !== orderId);
        return;
      }

      const row = snapshotToRow(event);
      const index = orders.value.findIndex((order) => order.id === orderId);

      if (index >= 0) {
        orders.value[index] = { ...orders.value[index], ...row };
      } else {
        orders.value = [row, ...orders.value];
      }
    };

    watch(
      () => realtime.lastOrderEvent,
      (event) => {
        if (event) {
          applyOrderEvent(event);
        }
      },
    );

    watch(
      () => realtime.toast,
      (toast) => {
        if (toast?.type === 'new_order' && activeTab.value === 'placed') {
          scheduleFetch();
        }
      },
    );

    const onOrdersChanged = () => {
      scheduleFetch();
    };

    watch(
      () => props.storePortal?.currentStore?.id,
      (storeId, previousId) => {
        if (storeId && previousId && storeId !== previousId) {
          // Drop POS-only filters if the new branch cannot use POS.
          const allowed = new Set(paymentFilters.value.map((f) => f.key));
          if (paymentFilter.value && !allowed.has(paymentFilter.value)) {
            paymentFilter.value = '';
          }
          fetchOrders();
        }
      },
    );

    const onBranchChanged = () => {
      fetchOrders();
    };

    const exportCsv = () => {
      const params = new URLSearchParams();
      if (activeTab.value) params.set('status', activeTab.value);
      if (channelFilter.value) params.set('channel', channelFilter.value);
      if (paymentFilter.value) params.set('payment', paymentFilter.value);
      if (dateFrom.value) params.set('date_from', dateFrom.value);
      if (dateTo.value) params.set('date_to', dateTo.value);
      window.location.href = `/food-delivery/store/orders/export?${params.toString()}`;
    };

    const applyFilters = () => fetchOrders();

    onMounted(() => {
      fetchOrders();
      window.addEventListener('food-store-orders-changed', onOrdersChanged);
      window.addEventListener('food-store-branch-changed', onBranchChanged);

      pollTimer = window.setInterval(() => {
        if (activeTab.value === 'placed' && document.visibilityState === 'visible') {
          fetchOrders();
        }
      }, 30000);
    });

    onUnmounted(() => {
      window.removeEventListener('food-store-orders-changed', onOrdersChanged);
      window.removeEventListener('food-store-branch-changed', onBranchChanged);

      if (fetchTimer) {
        window.clearTimeout(fetchTimer);
      }

      if (pollTimer) {
        window.clearInterval(pollTimer);
      }
    });

    const orderStatus = (order) => normalizeOrderStatus(order?.status);

    const statusLabel = (status) => normalizeOrderStatus(status).replaceAll('_', ' ');

    const channelBadge = (order) => {
      const channel = order.order_channel?.value || order.order_channel;
      if (channel === 'pos') return { class: 'bg-primary', text: 'POS' };
      return { class: 'bg-secondary', text: 'Online' };
    };

    const typeLabel = (order) => {
      const type = order.order_type?.value || order.order_type;
      return String(type || '').replaceAll('_', ' ');
    };

    const isPos = (order) => (order.order_channel?.value || order.order_channel) === 'pos';

    const actionsFor = (order) => {
      const status = orderStatus(order);
      const actions = [];

      if (status === 'placed') {
        actions.push({ key: 'accept', label: 'Accept', class: 'btn-success' });
        actions.push({ key: 'reject', label: 'Reject', class: 'btn-outline-danger' });
      }
      if (status === 'store_accepted') {
        actions.push({ key: 'preparing', label: 'Preparing', class: 'btn-primary' });
        actions.push({ key: 'ready', label: 'Ready', class: 'btn-warning' });
      }
      if (status === 'preparing') {
        actions.push({ key: 'ready', label: 'Ready', class: 'btn-warning' });
      }
      if (status === 'ready_for_pickup') {
        actions.push({ key: 'complete', label: 'Complete', class: 'btn-success' });
      }

      return actions;
    };

    const orderCountdownLabel = (order) => {
      if (orderStatus(order) !== 'placed') {
        return '';
      }

      const placedAt = order.created_at ? new Date(order.created_at).getTime() : null;

      return formatCountdownSeconds(getCountdownSeconds(order.id, placedAt));
    };

    const orderCountdownUrgent = (order) => {
      if (orderStatus(order) !== 'placed') {
        return false;
      }

      const placedAt = order.created_at ? new Date(order.created_at).getTime() : null;

      return getCountdownSeconds(order.id, placedAt) <= 120;
    };

    const changeTab = async (key) => {
      activeTab.value = key;
      await fetchOrders();
    };

    const changeChannel = async (key) => {
      channelFilter.value = key;
      await fetchOrders();
    };

    const performAction = async (order, actionKey) => {
      if (!order?.id) {
        Swal.fire('Error', 'Order id is missing. Refresh the page and try again.', 'error');
        return;
      }

      const result = await Swal.fire({
        title: actionConfirmText[actionKey] || 'Update order status?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes',
        cancelButtonText: 'Cancel',
      });

      if (!result.isConfirmed) {
        return;
      }

      updatingId.value = order.id;

      try {
        await axios.post(`/food-delivery/store/orders/${order.id}/${actionKey}`);

        if (['accept', 'reject'].includes(actionKey)) {
          await acknowledgeOrder(order.id);
        }

        await Swal.fire({
          title: 'Updated',
          text: 'Order status updated.',
          icon: 'success',
          timer: 1200,
          showConfirmButton: false,
        });
        await fetchOrders();
      } catch (error) {
        Swal.fire(
          'Error',
          error.response?.data?.message
            || error.response?.data?.alertMessage
            || 'Unable to update order status.',
          'error',
        );
      } finally {
        updatingId.value = null;
      }
    };

    const tabsWithCounts = computed(() => tabs.map((tab) => ({
      ...tab,
      count: Number(statusCounts.value?.[tab.key] || 0),
    })));

    return {
      tabs: tabsWithCounts,
      channelFilters,
      paymentFilters,
      activeTab,
      channelFilter,
      paymentFilter,
      dateFrom,
      dateTo,
      orders,
      loading,
      updatingId,
      meta,
      newOrdersHint,
      fetchOrders,
      applyFilters,
      exportCsv,
      realtime,
      orderStatus,
      statusLabel,
      channelBadge,
      typeLabel,
      isPos,
      actionsFor,
      orderCountdownLabel,
      orderCountdownUrgent,
      changeTab,
      changeChannel,
      performAction,
    };
  },
};
</script>

<template>
  <StorePortalLayout title="Orders" :store-portal="storePortal" :app_for="app_for">
    <SpWorkspaceTemplate>
      <SpAlert v-if="!storePortal.canManageOrders" variant="warning" title="Orders unavailable">
        Orders unlock when your active branch is approved and live.
      </SpAlert>

      <template v-else>
        <SpAlert v-if="newOrdersHint" variant="warning" title="New orders arrived">
          Switch to the New tab or refresh.
          <template #actions>
            <SpButton variant="primary" size="sm" @click="changeTab('placed')">View new</SpButton>
          </template>
        </SpAlert>

        <SpTabs v-model="activeTab" :tabs="tabs" class="mb-3" @update:model-value="changeTab" />
        <SpTabs
          :model-value="channelFilter || 'all'"
          :tabs="channelFilters.map((f) => ({ key: f.key || 'all', label: f.label }))"
          class="mb-4"
          @update:model-value="(k) => changeChannel(k === 'all' ? '' : k)"
        />

        <SpFilterBar>
          <div class="sp-filter-bar__field">
            <label>From date</label>
            <input v-model="dateFrom" type="date" class="sp-input" />
          </div>
          <div class="sp-filter-bar__field">
            <label>To date</label>
            <input v-model="dateTo" type="date" class="sp-input" />
          </div>
          <div class="sp-filter-bar__field">
            <label>Payment</label>
            <select v-model="paymentFilter" class="sp-select">
              <option v-for="filter in paymentFilters" :key="filter.key || 'all'" :value="filter.key">{{ filter.label }}</option>
            </select>
          </div>
          <SpButton variant="primary" size="sm" @click="applyFilters">Apply filters</SpButton>
          <SpButton variant="secondary" size="sm" @click="exportCsv">
            <i class="ri-download-line" /> Export CSV
          </SpButton>
        </SpFilterBar>

        <SpSpinner v-if="loading" large />

        <SpEmptyState
          v-else-if="!orders.length"
          icon="ri-shopping-bag-3-line"
          title="No orders in this tab"
          description="Orders matching your filters will appear here."
        />

        <div v-else class="sp-order-grid">
          <article
            v-for="order in orders"
            :key="order.id"
            class="sp-order-card"
          >
            <div class="sp-order-card__header">
              <div>
                <strong>#{{ order.order_no }}</strong>
                <div class="sp-order-card__meta">
                  {{ order.customer_name || order.user?.name || order.user?.mobile || 'Customer' }}
                  <span v-if="order.table_number"> · Table {{ order.table_number }}</span>
                  · ₹{{ Number(order.total_price).toFixed(2) }}
                  <span v-if="order.items?.length"> · {{ order.items.length }} item(s)</span>
                </div>
              </div>
              <div class="d-flex flex-wrap gap-2">
                <span
                  v-if="orderStatus(order) === 'placed' && orderCountdownLabel(order)"
                  class="sp-badge"
                  :class="orderCountdownUrgent(order) ? 'sp-badge--danger' : 'sp-badge--warning'"
                >
                  {{ orderCountdownLabel(order) }}
                </span>
                <span class="sp-badge sp-badge--primary">{{ channelBadge(order).text }}</span>
                <span class="sp-badge sp-badge--neutral text-capitalize">{{ statusLabel(order.status) }}</span>
              </div>
            </div>

            <div class="sp-order-card__actions">
              <SpButton
                v-for="action in actionsFor(order)"
                :key="action.key"
                size="sm"
                :variant="action.key === 'reject' ? 'danger' : 'primary'"
                :disabled="updatingId === order.id"
                @click.stop="performAction(order, action.key)"
              >
                {{ updatingId === order.id ? '…' : action.label }}
              </SpButton>
              <Link
                v-if="isPos(order)"
                :href="`/food-delivery/store/pos/orders/${order.id}/receipt`"
                class="sp-btn sp-btn--secondary sp-btn--sm"
              >
                Receipt
              </Link>
              <Link :href="`/food-delivery/store/orders/${order.id}`" class="sp-btn sp-btn--ghost sp-btn--sm">
                Details
              </Link>
            </div>
          </article>
        </div>
      </template>
    </SpWorkspaceTemplate>
  </StorePortalLayout>
</template>
