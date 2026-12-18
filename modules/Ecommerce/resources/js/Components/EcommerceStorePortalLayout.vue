<script>
import '../../../../FoodDelivery/resources/css/store-portal-theme.css';
import { Head, router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { switchActiveEcommerceStoreBranch } from '../composables/ecommerceBranchSwitch.js';
import StorePortalPreferences from '../../../../FoodDelivery/resources/js/Components/StorePortalPreferences.vue';
import SpAppShell from '../../../../FoodDelivery/resources/js/Components/store-ui/SpAppShell.vue';

/**
 * Seller portal shell: navigation, branch switcher, theme and logout. Order notifications join
 * the topbar once orders exist.
 */
export default {
  components: { Head, StorePortalPreferences, SpAppShell },
  props: {
    title: { type: String, default: 'Seller Portal' },
    storePortal: { type: Object, default: () => ({}) },
    app_for: String,
  },
  setup() {
    return { page: usePage(), portalDark: ref(false) };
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
    roleLabel() {
      return this.portal.roleLabel || 'Seller';
    },
    userName() {
      return this.page.props.auth?.user?.name || 'Seller';
    },
    userInitials() {
      const parts = this.userName.trim().split(/\s+/).filter(Boolean);
      if (!parts.length) return 'SE';
      return (parts.length >= 2 ? parts[0][0] + parts[1][0] : parts[0].slice(0, 2)).toUpperCase();
    },
    navItems() {
      const p = this.portal;

      return [
        { href: '/ecommerce/store/dashboard', label: 'Dashboard', icon: 'ri-dashboard-line', enabled: true },
        { href: '/ecommerce/store/catalog', label: 'Catalog', icon: 'ri-t-shirt-line', enabled: Boolean(p.canManageInventory) },
        { href: '/ecommerce/store/orders', label: 'Orders', icon: 'ri-shopping-bag-3-line', enabled: Boolean(p.canManageOrders) },
        { href: '/ecommerce/store/returns', label: 'Returns', icon: 'ri-arrow-go-back-line', enabled: Boolean(p.canManageOrders) },
        { href: '/ecommerce/store/reviews', label: 'Reviews', icon: 'ri-star-line', enabled: Boolean(p.canManageOrders) },
        { href: '/ecommerce/store/promo-codes', label: 'Promo codes', icon: 'ri-coupon-3-line', enabled: Boolean(p.canManagePromos) },
        { href: '/ecommerce/store/earnings', label: 'Earnings', icon: 'ri-wallet-3-line', enabled: Boolean(p.canViewReports) },
        { href: '/ecommerce/store/branches', label: 'Branches', icon: 'ri-git-branch-line', enabled: this.branches.length > 1 },
        { href: '/ecommerce/store/profile', label: 'Profile', icon: 'ri-settings-3-line', enabled: Boolean(p.canManageBranchProfile) && Boolean(this.currentStore) },
        { href: '/ecommerce/store/payout', label: 'Payout', icon: 'ri-bank-card-line', enabled: Boolean(p.canEditPayout) },
        { href: '/ecommerce/store/documents', label: 'Documents', icon: 'ri-file-list-3-line', enabled: Boolean(p.canManageOwnerDocuments || p.canManageBranchDocuments) },
        { href: '/ecommerce/store/team', label: 'Team', icon: 'ri-team-line', enabled: Boolean(p.canManageStaff) },
        { href: '/jadid-khata-connections', label: 'Jadid Khata POS', icon: 'ri-links-line', enabled: true },
      ];
    },
    mobileNavItems() {
      return this.navItems.filter((item) => item.enabled).map((item) => ({ ...item }));
    },
  },
  methods: {
    isActive(href) {
      return this.page.url.startsWith(href);
    },
    async switchBranch(event) {
      const storeId = Number(event.target.value);
      const previousId = this.currentStore?.id;

      if (!storeId || storeId === previousId) return;

      try {
        await switchActiveEcommerceStoreBranch(storeId);
      } catch (error) {
        event.target.value = previousId || '';
      }
    },
    logout() {
      router.post('/ecommerce/store/logout');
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
      :company-name="portal.owner?.company_name || 'Seller management'"
      :nav-items="navItems"
      :mobile-nav-items="mobileNavItems"
      :page-title="title"
      :page-subtitle="currentStore?.name || ''"
      :is-active="isActive"
      brand-icon="ri-store-3-line"
      brand-title="Seller Portal"
      @logout="logout"
    >
      <template #topbar-actions>
        <StorePortalPreferences @theme-change="handleThemeChange" />
        <div v-if="branches.length > 1" class="d-flex align-items-center gap-2">
          <label class="sp-caption mb-0">Branch</label>
          <select
            class="sp-select"
            style="min-height:36px;padding:0.35rem 0.75rem;font-size:0.8125rem;max-width:180px"
            :value="currentStore?.id"
            @change="switchBranch"
          >
            <option v-for="branch in branches" :key="branch.id" :value="branch.id">{{ branch.name }}</option>
          </select>
        </div>
      </template>

      <slot />
    </SpAppShell>
  </div>
</template>
