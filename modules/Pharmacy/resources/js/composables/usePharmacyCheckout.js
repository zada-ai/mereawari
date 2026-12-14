import axios from 'axios';

export function usePharmacyCheckout() {
  async function fetchPaymentGateways() {
    const response = await axios.get('/api/v1/pharmacy/payment-gateways', { withCredentials: true });

    return response.data?.data ?? [];
  }

  async function quote(params = {}) {
    const response = await axios.get('/api/v1/pharmacy/checkout/quote', {
      params,
      withCredentials: true,
    });

    return response.data?.data ?? null;
  }

  async function placeOrder(payload) {
    const response = await axios.post('/api/v1/pharmacy/checkout', payload, {
      withCredentials: true,
      headers: payload.idempotency_key ? { 'Idempotency-Key': payload.idempotency_key } : {},
    });

    return response.data?.data ?? null;
  }

  async function applyPromo(code) {
    const response = await axios.post(
      '/api/v1/pharmacy/promos/apply',
      { promo_code: code },
      { withCredentials: true }
    );

    return response.data?.data ?? null;
  }

  async function listPromos() {
    const response = await axios.get('/api/v1/pharmacy/promos', { withCredentials: true });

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
