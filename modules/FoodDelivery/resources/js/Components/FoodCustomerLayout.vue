<script>
import '../../css/food-customer-theme.css';
import { router, usePage } from '@inertiajs/vue3';
import StorefrontLayout from '@/Components/StorefrontLayout.vue';
import LocationPicker from '@/Components/LocationPicker.vue';
import LoginGateModal from '@/Components/LoginGateModal.vue';
import { refreshCsrfToken, seedCsrfToken, setCsrfEndpoint } from '@/lib/webHttp.js';
import FoodSearchBar from './FoodSearchBar.vue';
import { useFoodCart } from '../composables/useFoodCart.js';

export default {
  components: {
    StorefrontLayout,
    FoodSearchBar,
    LocationPicker,
    LoginGateModal,
  },
  props: {
    title: {
      type: String,
      default: 'Food Delivery',
    },
    moduleName: {
      type: String,
      default: 'Food Delivery',
    },
    googleMapKey: String,
    savedLocation: {
      type: Object,
      default: null,
    },
    requireLocation: {
      type: Boolean,
      default: false,
    },
    showLocationGate: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['location-set'],
  setup() {
    const page = usePage();
    const { cartItemCount, fetchCart, resetCartBadge } = useFoodCart();

    return { page, cartItemCount, fetchCart, resetCartBadge };
  },
  data() {
    return {
      showLocationModal: false,
      showLoginGate: false,
      headerSearchQuery: '',
      removeInertiaListener: null,
    };
  },
  computed: {
    isAuthenticated() {
      return Boolean(this.page.props.auth?.user);
    },
  },
  mounted() {
    setCsrfEndpoint('/food-delivery/auth/csrf-token');
    seedCsrfToken(this.page.props.csrf_token);

    if (this.isAuthenticated) {
      this.loadCartCount();
    } else {
      this.openLoginGateForSocialReturn();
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
    openLoginGateForSocialReturn() {
      const params = new URLSearchParams(window.location.search || '');

      if (
        params.get('social_signup') === '1' ||
        params.get('social_mobile_otp') === '1' ||
        this.page.props.flash?.error
      ) {
        router.visit(`/food-delivery/login${window.location.search}`);
        return;
      }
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
    module-icon="ri-restaurant-2-fill"
    theme-class="food-customer-layout"
    brand-href="/food-delivery"
    profile-href="/food-delivery/profile"
    orders-href="/food-delivery/orders"
    cart-href="/food-delivery/order/cart"
    logout-action="/food-delivery/auth/logout"
    :cart-item-count="cartItemCount"
    :google-map-key="googleMapKey"
    :saved-location="savedLocation"
    :show-location-gate="showLocationGate"
    @open-location-modal="showLocationModal = true"
    @sign-in-requested="showLoginGate = true"
  >
    <template #header-search="{ compact }">
      <FoodSearchBar v-model="headerSearchQuery" :compact="compact ?? true" />
    </template>

    <template #location-gate>
      <LocationPicker
        :google-map-key="googleMapKey"
        subtitle="Set your location to discover restaurants and menus near you."
        @location-set="onLocationSet"
      />
    </template>

    <template #modals>
      <LocationPicker
        v-if="showLocationModal"
        :google-map-key="googleMapKey"
        :as-modal="true"
        subtitle="Set your location to discover restaurants and menus near you."
        @close="showLocationModal = false"
        @location-set="onLocationSet"
      />

      <LoginGateModal
        v-if="showLoginGate"
        login-endpoint="/food-delivery/auth/login"
        register-endpoint="/food-delivery/auth/register"
        redirect-path="/food-delivery"
        login-return-path="/food-delivery/login"
        recaptcha-container-id="food-recaptcha-container"
        @close="showLoginGate = false"
        @authenticated="onAuthenticated"
      />
    </template>

    <slot />
  </StorefrontLayout>
</template>
