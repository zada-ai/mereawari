import { ref } from 'vue';
import axios from 'axios';

// Module-scoped (shared) so every component using this composable — the header
// badge in FoodCustomerLayout and any page that adds/removes items — reads and
// writes the SAME reactive count. That's what makes the badge update live,
// instead of only being correct after the next full page load.
const cartItemCount = ref(0);

function applyCart(cart) {
  cartItemCount.value = Number(cart?.item_count || 0);

  return cart;
}

export function useFoodCart() {
  async function fetchCart() {
    const response = await axios.get('/api/v1/food/cart', { withCredentials: true });

    return applyCart(response.data?.data ?? null);
  }

  async function addCartItem(payload) {
    const response = await axios.post('/api/v1/food/cart/items', payload, { withCredentials: true });

    return applyCart(response.data?.data ?? null);
  }

  async function updateCartItem(id, quantity) {
    const response = await axios.patch(`/api/v1/food/cart/items/${id}`, { quantity }, { withCredentials: true });

    return applyCart(response.data?.data ?? null);
  }

  async function removeCartItem(id) {
    const response = await axios.delete(`/api/v1/food/cart/items/${id}`, { withCredentials: true });

    return applyCart(response.data?.data ?? null);
  }

  async function clearCart() {
    const response = await axios.post('/api/v1/food/cart/clear', {}, { withCredentials: true });

    return applyCart(response.data?.data ?? null);
  }

  async function applyPromo(code) {
    const response = await axios.post(
      '/api/v1/food/promos/apply',
      { promo_code: code },
      { withCredentials: true }
    );

    // Returns { promo_code, discount_amount, message }
    return response.data?.data ?? null;
  }

  async function listPromos() {
    const response = await axios.get('/api/v1/food/promos', { withCredentials: true });

    return response.data?.data?.promos ?? [];
  }

  function resetCartBadge() {
    cartItemCount.value = 0;
  }

  return {
    cartItemCount,
    fetchCart,
    addCartItem,
    updateCartItem,
    removeCartItem,
    clearCart,
    applyPromo,
    listPromos,
    resetCartBadge,
  };
}
