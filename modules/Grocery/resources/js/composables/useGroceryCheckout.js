import axios from 'axios';

export function useGroceryCheckout() {
  async function fetchPaymentGateways() {
    const response = await axios.get('/api/v1/grocery/payment-gateways', { withCredentials: true });

    return response.data?.data ?? [];
  }

  async function quote(params = {}) {
    const response = await axios.get('/api/v1/grocery/checkout/quote', {
      params,
      withCredentials: true,
    });

    return response.data?.data ?? null;
  }

  async function placeOrder(payload) {
    const response = await axios.post('/api/v1/grocery/checkout', payload, {
      withCredentials: true,
      headers: payload.idempotency_key ? { 'Idempotency-Key': payload.idempotency_key } : {},
    });

    return response.data?.data ?? null;
  }

  async function applyPromo(code) {
    const response = await axios.post(
      '/api/v1/grocery/promos/apply',
      { promo_code: code },
      { withCredentials: true }
    );

    return response.data?.data ?? null;
  }

  async function listPromos() {
    const response = await axios.get('/api/v1/grocery/promos', { withCredentials: true });

    return response.data?.data?.promos ?? [];
  }

  return {
    fetchPaymentGateways,
    quote,
    placeOrder,
    applyPromo,
    listPromos,
  };
}
