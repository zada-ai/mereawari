<script>
import '../../../../FoodDelivery/resources/css/store-portal-theme.css';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { onMounted, onUnmounted, ref, watch } from 'vue';
import { usePharmacyStoreOrderRealtime } from '../composables/usePharmacyStoreOrderRealtime.js';
import { switchActivePharmacyStoreBranch } from '../composables/pharmacyBranchSwitch.js';
import StorePortalPreferences from '../../../../FoodDelivery/resources/js/Components/StorePortalPreferences.vue';
import SpAppShell from '../../../../FoodDelivery/resources/js/Components/store-ui/SpAppShell.vue';

export default {
  components: { Head, Link, StorePortalPreferences, SpAppShell },
  props: {
    title: { type: String, default: 'Pharmacy Portal' },
    storePortal: { type: Object, default: () => ({}) },
    app_for: String,
    firebaseConfig: { type: Object, default: () => ({}) },
  },
  setup(props) {
    const page = usePage();
    const notifyWrapRef = ref(null);
    const portalDark = ref(false);
    const {
      state: realtime,
      subscribeStore,
      unsubscribeStore,
      dismissToast,
      togglePanel,
      closePanel,
      clearAllNotifications,
      openNotification,
      syncPendingFromOrders,
      acknowledgeOrder,
      getCountdownSeconds,
      getShortestPendingCountdown,
      formatCountdownSeconds,
    } = usePharmacyStoreOrderRealtime();

    const startRealtime = async () => {
      const portal = props.storePortal || page.props.storePortal || {};
      const storeId = portal.currentStore?.id;
      const config = props.firebaseConfig?.apiKey ? props.firebaseConfig : page.props.firebaseConfig;

      if (!portal.canManageOrders || !storeId || !config?.apiKey) {
        return;
      }

      subscribeStore(storeId, config, {
        orderAutoCancelMins: portal.orderAutoCancelMins || 15,
        onNotification(notification) {
          if (['new_order', 'status_updated', 'order_cancelled'].includes(notification.type)) {
            window.dispatchEvent(new CustomEvent('pharmacy-store-orders-changed', { detail: notification }));
          }
        },
        onOrderUpdate() {
          window.dispatchEvent(new CustomEvent('pharmacy-store-orders-changed'));
        },
      }).catch((error) => {
        console.warn('[pharmacy-store-realtime] Failed to subscribe', error);
      });

      try {
        const [statsResponse, ordersResponse] = await Promise.all([
          axios.get('/pharmacy-delivery/store/dashboard/stats'),
          axios.get('/pharmacy-delivery/store/orders/list', { params: { status: 'placed', per_page: 50 } }),
        ]);
        const stats = statsResponse.data?.stats;

        if (stats) {
          realtime.stats.pending_orders = stats.pending_orders ?? 0;
          realtime.stats.awaiting_rx_orders = stats.awaiting_rx_orders ?? 0;
          realtime.stats.dispensing_orders = stats.dispensing_orders ?? 0;
        }

        syncPendingFromOrders(ordersResponse.data?.orders || []);
      } catch (error) {
        // Fallback to RTDB listener only.
      }
    };

    const handleDocumentClick = (event) => {
      if (!realtime.panelOpen) {
        return;
      }

      const wrap = notifyWrapRef.value;

      if (!wrap || typeof wrap.contains !== 'function') {
        return;
      }

      if (!wrap.contains(event.target)) {
        closePanel();
      }
    };

    const handleBellClick = () => {
      togglePanel();
    };

    onMounted(() => {
      startRealtime();
      document.addEventListener('click', handleDocumentClick);
    });

    watch(
      () => [
        props.storePortal?.currentStore?.id,
        page.props.storePortal?.currentStore?.id,
        props.firebaseConfig?.apiKey,
      ],
      () => {
        startRealtime();
      },
    );

    onUnmounted(() => {
      unsubscribeStore();
      document.removeEventListener('click', handleDocumentClick);
    });

    return {
      page,
      realtime,
      notifyWrapRef,
      portalDark,
      dismissToast,
      togglePanel,
      closePanel,
      clearAllNotifications,
      openNotification,
      handleBellClick,
      getCountdownSeconds,
      getShortestPendingCountdown,
      formatCountdownSeconds,
    };
  },
  computed: {
    portal() {
      return this.storePortal || this.page.props.storePortal || {};
    },
    currentStore() {
      return this.portal.currentStore;
    },
    branches() {
      return this.portal.branches || [];
    },
    canManageInventory() {
      return Boolean(this.portal.canManageInventory);
    },
    canManagePromos() {
      return Boolean(this.portal.canManagePromos);
    },
    canManageOrders() {
      return Boolean(this.portal.canManageOrders);
    },
    canUsePos() {
      return Boolean(this.portal.canUsePos);
    },
    canManageStaff() {
      return Boolean(this.portal.canManageStaff);
    },
    canViewReports() {
      return Boolean(this.portal.canViewReports);
    },
    canManageBranchProfile() {
      return Boolean(this.portal.canManageBranchProfile);
    },
    canEditPayout() {
      return Boolean(this.portal.canEditPayout);
    },
    canManageOwnerDocuments() {
      return Boolean(this.portal.canManageOwnerDocuments);
    },
    canManageBranchDocuments() {
      return Boolean(this.portal.canManageBranchDocuments);
    },
    canVerifyPrescriptions() {
      return Boolean(this.portal.canVerifyPrescriptions);
    },
    roleLabel() {
      return this.portal.roleLabel || 'Store owner';
    },
    userName() {
      return this.page.props.auth?.user?.name || 'Store owner';
    },
    userInitials() {
      const name = this.userName.trim();
      if (!name) return 'SO';
      const parts = name.split(/\s+/);
      if (parts.length >= 2) {
        return (parts[0][0] + parts[1][0]).toUpperCase();
      }
      return name.slice(0, 2).toUpperCase();
    },
    pendingOrdersBadge() {
      return this.realtime.stats.pending_orders || 0;
    },
    navItems() {
      return [
        { href: '/pharmacy-delivery/store/dashboard', label: 'Dashboard', icon: 'ri-dashboard-line', enabled: true },
        { href: '/pharmacy-delivery/store/orders', label: 'Orders', icon: 'ri-shopping-bag-3-line', enabled: this.canManageOrders, badge: this.pendingOrdersBadge },
        { href: '/pharmacy-delivery/store/prescriptions', label: 'Prescriptions', icon: 'ri-file-list-3-line', enabled: this.canVerifyPrescriptions },
        { href: '/pharmacy-delivery/store/catalog', label: 'Catalog', icon: 'ri-store-2-line', enabled: this.canManageInventory },
        { href: '/pharmacy-delivery/store/promo-codes', label: 'Promo Codes', icon: 'ri-coupon-3-line', enabled: this.canManagePromos },
        { href: '/pharmacy-delivery/store/offers', label: 'Offers', icon: 'ri-gift-line', enabled: this.canManagePromos },
        { href: '/pharmacy-delivery/store/pos', label: 'POS', icon: 'ri-computer-line', enabled: this.canUsePos },
        { href: '/pharmacy-delivery/store/refunds', label: 'Refunds', icon: 'ri-refund-line', enabled: this.canManageInventory },
        { href: '/pharmacy-delivery/store/reports', label: 'Reports', icon: 'ri-bar-chart-line', enabled: this.canViewReports },
        { href: '/pharmacy-delivery/store/branches', label: 'Branches', icon: 'ri-git-branch-line', enabled: this.branches.length > 1 },
        { href: '/pharmacy-delivery/store/profile', label: 'Profile', icon: 'ri-settings-3-line', enabled: this.canManageBranchProfile && Boolean(this.currentStore) },
        { href: '/pharmacy-delivery/store/payout', label: 'Payout', icon: 'ri-bank-card-line', enabled: this.canEditPayout },
        { href: '/pharmacy-delivery/store/documents', label: 'Documents', icon: 'ri-file-list-3-line', enabled: this.canManageOwnerDocuments || this.canManageBranchDocuments },
        { href: '/pharmacy-delivery/store/team', label: 'Team', icon: 'ri-team-line', enabled: this.canManageStaff },
        { href: '/jadid-khata-connections', label: 'Jadid Khata POS', icon: 'ri-links-line', enabled: true },
      ];
    },
    mobileNavItems() {
      return this.navItems.filter((item) => item.enabled).map((item) => ({ ...item }));
    },
    firebaseConfigResolved() {
      return this.firebaseConfig?.apiKey ? this.firebaseConfig : this.page.props.firebaseConfig;
    },
    toastVariant() {
      const type = this.realtime.toast?.type;

      return {
        new_order: 'new',
        order_cancelled: 'cancelled',
        status_updated: 'update',
      }[type] || 'info';
    },
    toastIcon() {
      return {
        new: 'ri-shopping-bag-3-line',
        cancelled: 'ri-close-circle-line',
        update: 'ri-refresh-line',
        info: 'ri-notification-3-line',
      }[this.toastVariant];
    },
    toastActionLabel() {
      return this.toastVariant === 'new' ? 'View order' : 'Open orders';
    },
    toastCountdownLabel() {
      if (this.toastVariant !== 'new' || !this.realtime.toast?.order_id) {
        return '';
      }

      const seconds = this.getCountdownSeconds(
        this.realtime.toast.order_id,
        this.realtime.toast.placed_at,
      );

      return this.formatCountdownSeconds(seconds);
    },
    toastCountdownUrgent() {
      if (this.toastVariant !== 'new') {
        return false;
      }

      return this.getCountdownSeconds(this.realtime.toast?.order_id, this.realtime.toast?.placed_at) <= 120;
    },
    pendingNewOrderCount() {
      return this.realtime.pendingNewOrders.length;
    },
    pendingAlertCountdownLabel() {
      if (!this.pendingNewOrderCount) {
        return '';
      }

      return this.formatCountdownSeconds(this.getShortestPendingCountdown());
    },
    pendingAlertUrgent() {
      return this.getShortestPendingCountdown() <= 120;
    },
  },
  methods: {
    notifyPanelIcon(type) {
      return {
        new_order: 'ri-shopping-bag-3-line',
        order_cancelled: 'ri-close-circle-line',
        status_updated: 'ri-refresh-line',
      }[type] || 'ri-notification-3-line';
    },
    notifyPanelVariant(type) {
      return {
        new_order: 'new',
        order_cancelled: 'cancelled',
        status_updated: 'update',
      }[type] || 'info';
    },
    isActive(href) {
      return this.page.url.startsWith(href);
    },
    async switchBranch(event) {
      const storeId = Number(event.target.value);
      const previousId = this.currentStore?.id;

      if (!storeId || storeId === previousId) {
        return;
      }

      try {
        await switchActivePharmacyStoreBranch(storeId);
      } catch (error) {
        event.target.value = previousId || '';
      }
    },
    logout() {
      router.post('/pharmacy-delivery/store/logout');
    },
    handleNotificationClick(notification) {
      this.openNotification(notification);
      this.closePanel();
    },
    async handleClearNotifications() {
      await this.clearAllNotifications();
    },
    handleThemeChange(isDark) {
      this.portalDark = isDark;
    },
  },
};
</script>

<template>
  <div class="fd-store-portal" :class="{ 'fd-store-portal--dark': portalDark }">
    <Head :title="title" />
    <SpAppShell
      :user-name="userName"
      :user-initials="userInitials"
      :role-label="roleLabel"
      :company-name="portal.owner?.company_name || 'Store management'"
      :nav-items="navItems"
      :mobile-nav-items="mobileNavItems"
      :page-title="title"
      :page-subtitle="currentStore?.name || ''"
      :is-active="isActive"
      brand-icon="ri-capsule-line"
      brand-title="Pharmacy Portal"
      @logout="logout"
    >
      <template #topbar-actions>
        <StorePortalPreferences @theme-change="handleThemeChange" />
        <div v-if="canManageOrders" ref="notifyWrapRef" class="fd-store-notify-wrap">
          <button
            type="button"
            class="fd-store-notify-btn sp-icon-btn"
            :class="{ 'fd-store-notify-btn--active': realtime.panelOpen }"
            aria-label="Order notifications"
            :aria-expanded="realtime.panelOpen"
            @click.stop="handleBellClick"
          >
            <i class="ri-notification-3-line" />
            <span v-if="realtime.unreadCount > 0" class="fd-store-notify-btn__badge">{{ realtime.unreadCount }}</span>
          </button>
          <div v-if="realtime.panelOpen" class="fd-store-notify-dropdown" @click.stop>
            <div class="fd-store-notify-dropdown__header">
              <span>Order alerts</span>
              <button
                v-if="realtime.notifications.length"
                type="button"
                class="fd-store-notify-dropdown__clear"
                @click="handleClearNotifications"
              >
                Clear all
              </button>
            </div>
            <div v-if="!realtime.notifications.length" class="fd-store-notify-dropdown__empty">
              No new order alerts
            </div>
            <button
              v-for="(notification, index) in realtime.notifications"
              :key="notification.id || `notify-${index}`"
              type="button"
              class="fd-store-notify-item"
              :class="`fd-store-notify-item--${notifyPanelVariant(notification.type)}`"
              @click="handleNotificationClick(notification)"
            >
              <span class="fd-store-notify-item__icon" aria-hidden="true">
                <i :class="notifyPanelIcon(notification.type)" />
              </span>
              <span class="fd-store-notify-item__text">
                <strong>{{ notification.title }}</strong>
                <span>{{ notification.body }}</span>
              </span>
            </button>
          </div>
        </div>
        <div v-if="branches.length > 1" class="d-flex align-items-center gap-2">
          <label class="sp-caption mb-0">Branch</label>
          <select
            class="sp-select"
            style="min-height:36px;padding:0.35rem 0.75rem;font-size:0.8125rem;max-width:180px"
            :value="currentStore?.id"
            @change="switchBranch"
          >
            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
              {{ branch.name }}
            </option>
          </select>
        </div>
      </template>

      <template #alerts>
        <div
          v-if="canManageOrders && pendingNewOrderCount"
          class="fd-store-new-order-alert-bar"
          role="status"
          aria-live="assertive"
        >
          <span class="fd-store-new-order-alert-bar__icon" aria-hidden="true">
            <i class="ri-alarm-warning-line" />
          </span>
          <div class="fd-store-new-order-alert-bar__text">
            <strong>{{ pendingNewOrderCount }} new order{{ pendingNewOrderCount > 1 ? 's' : '' }} waiting for acceptance</strong>
            <span>Sound will repeat until you accept or reject</span>
          </div>
          <span
            class="fd-store-new-order-alert-bar__timer"
            :class="{ 'fd-store-new-order-alert-bar__timer--urgent': pendingAlertUrgent }"
          >
            {{ pendingAlertCountdownLabel }}
          </span>
          <Link href="/pharmacy-delivery/store/orders?status=placed" class="fd-store-new-order-alert-bar__cta">
            View orders
          </Link>
        </div>

        <Transition name="fd-store-banner">
          <div
            v-if="realtime.toast"
            class="fd-store-order-banner"
            :class="`fd-store-order-banner--${toastVariant}`"
            role="status"
            aria-live="polite"
          >
            <div class="fd-store-order-banner__icon" aria-hidden="true">
              <i :class="toastIcon" />
            </div>
            <div class="fd-store-order-banner__content">
              <p class="fd-store-order-banner__title">{{ realtime.toast.title }}</p>
              <p class="fd-store-order-banner__body">{{ realtime.toast.body }}</p>
              <p
                v-if="toastCountdownLabel"
                class="fd-store-order-banner__timer"
                :class="{ 'fd-store-order-banner__timer--urgent': toastCountdownUrgent }"
              >
                <i class="ri-timer-line" aria-hidden="true" />
                Accept within {{ toastCountdownLabel }}
              </p>
            </div>
            <div class="fd-store-order-banner__actions">
              <button
                type="button"
                class="fd-store-order-banner__cta"
                @click="handleNotificationClick(realtime.toast)"
              >
                {{ toastActionLabel }}
              </button>
              <button
                type="button"
                class="fd-store-order-banner__dismiss"
                aria-label="Dismiss notification"
                @click="dismissToast"
              >
                <i class="ri-close-line" />
              </button>
            </div>
          </div>
        </Transition>
      </template>

      <slot />
    </SpAppShell>
  </div>
</template>

<style scoped>
.fd-store-nav-badge,
.fd-store-notify-btn__badge {
  margin-left: auto;
  min-width: 1.25rem;
  height: 1.25rem;
  padding: 0 0.35rem;
  border-radius: 999px;
  background: #e23744;
  color: #fff;
  font-size: 0.7rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.fd-store-notify-btn__badge {
  position: absolute;
  top: -0.2rem;
  right: -0.2rem;
  margin-left: 0;
}
</style>
