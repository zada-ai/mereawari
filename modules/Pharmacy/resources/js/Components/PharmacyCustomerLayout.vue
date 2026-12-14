<script>
import '../../css/pharmacy-customer-theme.css';
import { router, usePage } from '@inertiajs/vue3';
import StorefrontLayout from '@/Components/StorefrontLayout.vue';
import LocationPicker from '@/Components/LocationPicker.vue';
import LoginGateModal from '@/Components/LoginGateModal.vue';
import { refreshCsrfToken, seedCsrfToken, setCsrfEndpoint } from '@/lib/webHttp.js';
import PharmacySearchBar from './PharmacySearchBar.vue';
import { usePharmacyCart } from '../composables/usePharmacyCart.js';

export default {
  components: {
    StorefrontLayout,
    LocationPicker,
    LoginGateModal,
    PharmacySearchBar,
  },
  props: {
    title: {
      type: String,
      default: 'Pharmacy',
    },
    moduleName: {
      type: String,
      default: 'Pharmacy',
    },
    googleMapKey: String,
    savedLocation: {
      type: Object,
      default: null,
    },
    showLocationGate: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['location-set'],
  setup() {
    const page = usePage();
    const { cartItemCount, fetchCart, resetCartBadge } = usePharmacyCart();

    return { page, cartItemCount, fetchCart, resetCartBadge };
  },
  data() {
    return {
      showLocationModal: false,
      showLoginGate: false,
      removeInertiaListener: null,
      headerSearchQuery: '',
    };
  },
  computed: {
    isAuthenticated() {
      return Boolean(this.page.props.auth?.user);
    },
  },
  mounted() {
    setCsrfEndpoint('/pharmacy-delivery/auth/csrf-token');
    seedCsrfToken(this.page.props.csrf_token);

    if (this.isAuthenticated) {
      this.loadCartCount();
    }

    this.removeInertiaListener = router.on('success', (event) => {
      seedCsrfToken(event.detail.page.props.csrf_token);

      if (event.detail.page.props.auth?.user) {
        this.loadCartCount();
      } else {
        this.resetCartBadge();
      }
    });
  },
  beforeUnmount() {
    if (this.removeInertiaListener) {
      this.removeInertiaListener();
    }
  },
  methods: {
    onLocationSet(location) {
      this.showLocationModal = false;
      this.$emit('location-set', location);
    },
    onAuthenticated() {
      this.showLoginGate = false;
      this.loadCartCount();
    },
    async loadCartCount() {
      if (!this.isAuthenticated) {
        this.resetCartBadge();
        return;
      }

      try {
        await this.fetchCart();
      } catch (e) {
        this.resetCartBadge();
      }
    },
  },
};
</script>

<template>
  <StorefrontLayout
    :title="title"
    :module-name="moduleName"
    module-icon="ri-capsule-fill"
    theme-class="pharmacy-customer-layout"
    brand-href="/pharmacy-delivery"
    profile-href="/pharmacy-delivery/profile"
    orders-href="/pharmacy-delivery/orders"
    cart-href="/pharmacy-delivery/cart"
    logout-action="/pharmacy-delivery/auth/logout"
    :cart-item-count="cartItemCount"
    :google-map-key="googleMapKey"
    :saved-location="savedLocation"
    :show-location-gate="showLocationGate"
    @open-location-modal="showLocationModal = true"
    @sign-in-requested="showLoginGate = true"
  >
    <template #header-search="{ compact }">
      <PharmacySearchBar v-model="headerSearchQuery" :compact="compact ?? true" />
    </template>

    <template #location-gate>
      <LocationPicker
        :google-map-key="googleMapKey"
        subtitle="Set your location to discover pharmacy stores near you."
        @location-set="onLocationSet"
      />
    </template>

    <template #modals>
      <LocationPicker
        v-if="showLocationModal"
        :google-map-key="googleMapKey"
        :as-modal="true"
        subtitle="Set your location to discover pharmacy stores near you."
        @close="showLocationModal = false"
        @location-set="onLocationSet"
      />

      <LoginGateModal
        v-if="showLoginGate"
        login-endpoint="/pharmacy-delivery/auth/login"
        register-endpoint="/pharmacy-delivery/auth/register"
        redirect-path="/pharmacy-delivery"
        login-return-path="/pharmacy-delivery/login"
        recaptcha-container-id="pharmacy-recaptcha-container"
        @close="showLoginGate = false"
        @authenticated="onAuthenticated"
      />
    </template>

    <slot />
  </StorefrontLayout>
</template>
