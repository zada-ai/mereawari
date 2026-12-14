<script>
import '../../css/ecommerce-customer-theme.css';
import { Link, router, usePage } from '@inertiajs/vue3';
import StorefrontLayout from '@/Components/StorefrontLayout.vue';
import LocationPicker from '@/Components/LocationPicker.vue';
import LoginGateModal from '@/Components/LoginGateModal.vue';
import { seedCsrfToken, setCsrfEndpoint } from '@/lib/webHttp.js';
import EcSearchBar from './ec/EcSearchBar.vue';
import { useEcommerceShell } from '../composables/useEcommerceShell.js';
import { BUILT } from '../lib/builtPages.js';
import { pinLightTheme, releaseThemeSoon } from '../lib/theme.js';

// The four tabs of the app's shell. `built` flips to true as each phase of ECOMMERCE_WEB_PLAN.md lands, so the site
// never links to a page that does not exist yet.
const TABS = [
  { key: 'home', href: '/ecommerce', label: 'Home', icon: 'ri-home-5-line', activeIcon: 'ri-home-5-fill', built: true },
  { key: 'categories', href: '/ecommerce/categories', label: 'Categories', icon: 'ri-layout-grid-line', activeIcon: 'ri-layout-grid-fill', built: BUILT.categories },
  { key: 'orders', href: '/ecommerce/orders', label: 'Orders', icon: 'ri-file-list-3-line', activeIcon: 'ri-file-list-3-fill', built: BUILT.orders, badge: 'orders' },
  { key: 'wishlist', href: '/ecommerce/wishlist', label: 'Wishlist', icon: 'ri-heart-line', activeIcon: 'ri-heart-fill', built: BUILT.wishlist, badge: 'wishlist' },
];

export default {
  components: { Link, StorefrontLayout, LocationPicker, LoginGateModal, EcSearchBar },
  props: {
    title: { type: String, default: 'Marketplace' },
    moduleName: { type: String, default: 'Marketplace' },
    googleMapKey: String,
    savedLocation: { type: Object, default: null },
    // Which tab is highlighted (home | categories | orders | wishlist); empty for pages outside the tabs.
    activeTab: { type: String, default: '' },
    // Ask for a location before showing the page (browse pages need one).
    requireLocation: { type: Boolean, default: false },
    // Cart / checkout / payment: a task with its own sticky bar, so the phone tab bar steps aside (as in the app).
    focused: { type: Boolean, default: false },
  },
  emits: ['location-set'],
  setup() {
    const page = usePage();
    const shell = useEcommerceShell();

    return { page, ...shell };
  },
  data() {
    return {
      showLocationModal: false,
      showLoginGate: false,
      removeInertiaListener: null,
      headerSearch: '',
    };
  },
  computed: {
    isAuthenticated() {
      return Boolean(this.page.props.auth?.user);
    },
    tabs() {
      return TABS.filter((tab) => tab.built).map((tab) => ({
        ...tab,
        count: tab.badge === 'orders' ? this.ordersInProgress : tab.badge === 'wishlist' ? this.wishlistCount : 0,
      }));
    },
    // The server already knows the session location; a first visit from another device has none, so the browser's copy
    // (localStorage) or the page prop fills in.
    effectiveLocation() {
      return this.hasLocation ? this.location : this.savedLocation;
    },
    cartHref() {
      return BUILT.cart ? '/ecommerce/cart' : null;
    },
    ordersHref() {
      return BUILT.orders ? '/ecommerce/orders' : null;
    },
    showLocationGate() {
      return this.requireLocation && !this.hasLocation && !this.savedLocation?.lat;
    },
  },
  watch: {
    // Any page can ask for sign-in (a heart or add-to-cart tapped by a guest).
    loginRequests() {
      this.showLoginGate = true;
    },
    locationRequests() {
      this.showLocationModal = true;
    },
  },
  mounted() {
    pinLightTheme();
    setCsrfEndpoint('/ecommerce/auth/csrf-token');
    seedCsrfToken(this.page.props.csrf_token);

    // Adopt the session's location when this browser has none yet, so the headers match what the server holds.
    if (!this.hasLocation && this.savedLocation?.lat) {
      this.location = { ...this.savedLocation };
    }

    this.syncBadges();
    this.removeInertiaListener = router.on('success', (event) => {
      seedCsrfToken(event.detail.page.props.csrf_token);
      this.syncBadges(Boolean(event.detail.page.props.auth?.user));
    });
  },
  beforeUnmount() {
    this.removeInertiaListener?.();
    // Only give the admin theme back when leaving the marketplace, not between its own pages (the next one pins it again).
    releaseThemeSoon();
  },
  methods: {
    syncBadges(authenticated = this.isAuthenticated) {
      if (authenticated) {
        this.refreshBadges();
      } else {
        this.resetBadges();
      }
    },
    async onLocationSet(payload) {
      this.showLocationModal = false;
      try {
        await this.saveLocation(payload);
        this.$emit('location-set', this.location);
      } catch {
        this.$emit('location-set', null);
      }
    },
    onAuthenticated() {
      this.showLoginGate = false;
      this.refreshBadges();
    },
    tabActive(tab) {
      return this.activeTab === tab.key;
    },
  },
};
</script>

<template>
  <StorefrontLayout
    :title="title"
    :module-name="moduleName"
    module-icon="ri-store-3-fill"
    theme-class="ecommerce-customer-layout"
    brand-href="/ecommerce"
    profile-href="/ecommerce/profile"
    logout-action="/ecommerce/auth/logout"
    :cart-href="cartHref"
    :orders-href="ordersHref"
    :cart-item-count="cartItemCount"
    :google-map-key="googleMapKey"
    :saved-location="effectiveLocation"
    :show-location-gate="showLocationGate"
    @open-location-modal="showLocationModal = true"
    @sign-in-requested="showLoginGate = true"
  >
    <template #header-search="{ compact }">
      <EcSearchBar v-model="headerSearch" :compact="compact ?? true" />
    </template>

    <template #location-gate>
      <LocationPicker
        :google-map-key="googleMapKey"
        subtitle="Set your delivery location to see what the marketplace delivers to you."
        @location-set="onLocationSet"
      />
    </template>

    <template #modals>
      <LocationPicker
        v-if="showLocationModal"
        :google-map-key="googleMapKey"
        :as-modal="true"
        subtitle="Set your delivery location to see what the marketplace delivers to you."
        @close="showLocationModal = false"
        @location-set="onLocationSet"
      />

      <LoginGateModal
        v-if="showLoginGate"
        login-endpoint="/ecommerce/auth/login"
        register-endpoint="/ecommerce/auth/register"
        redirect-path="/ecommerce"
        login-return-path="/ecommerce/login"
        recaptcha-container-id="ecommerce-recaptcha-container"
        @close="showLoginGate = false"
        @authenticated="onAuthenticated"
      />
    </template>

    <nav v-if="tabs.length > 1 && !showLocationGate" class="ec-subnav" aria-label="Marketplace">
      <div class="container ec-subnav__inner">
        <Link v-for="tab in tabs" :key="tab.key" :href="tab.href" class="ec-subnav__link" :class="{ 'is-active': tabActive(tab) }">
          <i :class="tabActive(tab) ? tab.activeIcon : tab.icon"></i>
          {{ tab.label }}
          <span v-if="tab.count > 0" class="ec-badge">{{ tab.count > 99 ? '99+' : tab.count }}</span>
        </Link>
      </div>
    </nav>

    <slot />

    <div v-if="toast" class="ec-toast" :class="`ec-toast--${toast.kind}`" role="status" aria-live="polite">{{ toast.message }}<Link v-if="toast.action" :href="toast.action.href" class="ec-toast__action">{{ toast.action.label }}</Link></div>

    <nav v-if="tabs.length > 1 && !showLocationGate && !focused" class="ec-bottomnav" aria-label="Marketplace">
      <Link v-for="tab in tabs" :key="tab.key" :href="tab.href" class="ec-bottomnav__link" :class="{ 'is-active': tabActive(tab) }">
        <i :class="tabActive(tab) ? tab.activeIcon : tab.icon"></i>
        {{ tab.label }}
        <span v-if="tab.count > 0" class="ec-badge">{{ tab.count > 99 ? '99+' : tab.count }}</span>
      </Link>
    </nav>
  </StorefrontLayout>
</template>
