<script>
import '../../css/grocery-customer-theme.css';
import { router, usePage } from '@inertiajs/vue3';
import StorefrontLayout from '@/Components/StorefrontLayout.vue';
import LocationPicker from '@/Components/LocationPicker.vue';
import LoginGateModal from '@/Components/LoginGateModal.vue';
import { refreshCsrfToken, seedCsrfToken, setCsrfEndpoint } from '@/lib/webHttp.js';
import GrocerySearchBar from './GrocerySearchBar.vue';
import { useGroceryCart } from '../composables/useGroceryCart.js';

export default {
  components: {
    StorefrontLayout,
    LocationPicker,
    LoginGateModal,
    GrocerySearchBar,
  },
  props: {
    title: {
      type: String,
      default: 'Grocery',
    },
    moduleName: {
      type: String,
      default: 'Grocery',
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
    const { cartItemCount, fetchCart, resetCartBadge } = useGroceryCart();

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
    setCsrfEndpoint('/grocery-delivery/auth/csrf-token');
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
    module-icon="ri-shopping-basket-2-fill"
    theme-class="grocery-customer-layout"
    brand-href="/grocery-delivery"
    profile-href="/grocery-delivery/profile"
    orders-href="/grocery-delivery/orders"
    cart-href="/grocery-delivery/cart"
    logout-action="/grocery-delivery/auth/logout"
    :cart-item-count="cartItemCount"
    :google-map-key="googleMapKey"
    :saved-location="savedLocation"
    :show-location-gate="showLocationGate"
    @open-location-modal="showLocationModal = true"
    @sign-in-requested="showLoginGate = true"
  >
    <template #header-search="{ compact }">
      <GrocerySearchBar v-model="headerSearchQuery" :compact="compact ?? true" />
    </template>

    <template #location-gate>
      <LocationPicker
        :google-map-key="googleMapKey"
        subtitle="Set your location to discover grocery stores near you."
        @location-set="onLocationSet"
      />
    </template>

    <template #modals>
      <LocationPicker
        v-if="showLocationModal"
        :google-map-key="googleMapKey"
        :as-modal="true"
        subtitle="Set your location to discover grocery stores near you."
        @close="showLocationModal = false"
        @location-set="onLocationSet"
      />

      <LoginGateModal
        v-if="showLoginGate"
        login-endpoint="/grocery-delivery/auth/login"
        register-endpoint="/grocery-delivery/auth/register"
        redirect-path="/grocery-delivery"
        login-return-path="/grocery-delivery/login"
        recaptcha-container-id="grocery-recaptcha-container"
        @close="showLoginGate = false"
        @authenticated="onAuthenticated"
      />
    </template>

    <slot />
  </StorefrontLayout>
</template>
