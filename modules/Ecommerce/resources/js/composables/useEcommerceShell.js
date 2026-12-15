import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { ecommerceApi, getLocation, hasLocation as hasStoredLocation, EcommerceApiError } from '../lib/ecommerceApi.js';

// Module-scoped so the header, the tab bar and every page read and write the SAME state: the badges move the moment a
// page adds to the cart or saves an item (the app keeps these in its shell for the same reason).
const cartItemCount = ref(0);
const wishlistIds = ref([]);
const ordersInProgress = ref(0);
const location = ref(getLocation());
const loginRequests = ref(0);
const locationRequests = ref(0);
const toast = ref(null);
let toastTimer = null;

export function useEcommerceShell() {
  const page = usePage();
  const hasLocation = computed(() => hasStoredLocation(location.value));
  const wishlistCount = computed(() => wishlistIds.value.length);
  const isAuthenticated = computed(() => Boolean(page.props.auth?.user));

  async function saveLocation(payload) {
    location.value = await ecommerceApi.saveLocation(payload);

    return location.value;
  }

  async function refreshCart() {
    const { data } = await ecommerceApi.get('/cart');
    cartItemCount.value = Number(data?.item_count || 0);

    return data;
  }

  async function refreshWishlist() {
    const { data } = await ecommerceApi.get('/wishlist/ids');
    wishlistIds.value = Array.isArray(data) ? data : [];
  }

  async function refreshOrdersInProgress() {
    const { meta } = await ecommerceApi.get('/orders', { 'status[]': 'on_the_way' });
    ordersInProgress.value = Number(meta?.total || 0);
  }

  /** Reload the three badges for a signed-in customer; a failure leaves the old number rather than breaking the page. */
  async function refreshBadges() {
    await Promise.allSettled([refreshCart(), refreshWishlist(), refreshOrdersInProgress()]);
  }

  function resetBadges() {
    cartItemCount.value = 0;
    wishlistIds.value = [];
    ordersInProgress.value = 0;
  }

  /** Ask the layout to open the sign-in dialog (the cart, wishlist and checkout need an account, browsing does not). */
  function requestLogin() {
    loginRequests.value += 1;
  }

  /** Ask the layout to open the delivery-location picker (e.g. from "we don't deliver here yet"). */
  function requestLocation() {
    locationRequests.value += 1;
  }

  function notify(message, kind = 'info', action = null) {
    toast.value = { message, kind, action, at: Date.now() };
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => (toast.value = null), 3500);
  }

  const isSaved = (productId) => wishlistIds.value.includes(Number(productId));

  /** Heart toggle: instant on screen, put back if the server refuses. Returns whether the product is saved now. */
  async function toggleWishlist(productId) {
    if (!isAuthenticated.value) {
      requestLogin();

      return isSaved(productId);
    }
    const id = Number(productId);
    const before = [...wishlistIds.value];
    const saving = !before.includes(id);
    wishlistIds.value = saving ? [...before, id] : before.filter((x) => x !== id);
    try {
      if (saving) {
        await ecommerceApi.post('/wishlist', { product_id: id });
      } else {
        await ecommerceApi.delete(`/wishlist/${id}`);
      }
    } catch (e) {
      wishlistIds.value = before;
      notify(e.message, 'error');
    }

    return saving ? wishlistIds.value.includes(id) : false;
  }

  /** Add one variant to the cart; null on a refusal (the reason is shown in a toast). */
  async function addToCart(variantId, quantity = 1) {
    if (!isAuthenticated.value) {
      requestLogin();

      return null;
    }
    try {
      const { data } = await ecommerceApi.post('/cart/items', { variant_id: variantId, quantity });
      cartItemCount.value = Number(data?.item_count || 0);

      return data;
    } catch (e) {
      if (e.unauthenticated) {
        requestLogin();
      } else {
        notify(e.message, 'error');
      }

      return null;
    }
  }

  return {
    location,
    hasLocation,
    isAuthenticated,
    saveLocation,
    cartItemCount,
    wishlistIds,
    wishlistCount,
    ordersInProgress,
    isSaved,
    toggleWishlist,
    addToCart,
    refreshCart,
    refreshWishlist,
    refreshOrdersInProgress,
    refreshBadges,
    resetBadges,
    loginRequests,
    requestLogin,
    locationRequests,
    requestLocation,
    toast,
    notify,
    EcommerceApiError,
  };
}
