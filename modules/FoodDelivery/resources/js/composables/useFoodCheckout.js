import axios from 'axios';

export function useFoodCheckout() {
  async function fetchPaymentGateways() {
    const response = await axios.get('/api/v1/food/payment-gateways', { withCredentials: true });

    return response.data?.data ?? [];
  }

  async function placeOrder(payload) {
    const response = await axios.post('/api/v1/food/checkout', payload, { withCredentials: true });

    return response.data?.data ?? null;
  }

  async function fetchOrder(orderId) {
    const response = await axios.get(`/api/v1/food/orders/${orderId}`, { withCredentials: true });

    return response.data?.data ?? null;
  }

  async function getCancellationReasons(actor = 'customer') {
    const response = await axios.get('/api/v1/food/cancellation-reasons', {
      params: { actor },
      withCredentials: true,
    });

    return response.data?.data ?? [];
  }

  async function getCancellationQuote(orderId, reasonCode = null) {
    const response = await axios.post(
      `/api/v1/food/orders/${orderId}/cancellation-quote`,
      reasonCode ? { reason_code: reasonCode } : {},
      { withCredentials: true }
    );

    return response.data?.data ?? null;
  }

  async function cancelOrder(orderIdOrPayload, reason = '') {
    // Backward compatible: cancelOrder(id, reasonString) or cancelOrder({ orderId, ... })
    if (typeof orderIdOrPayload === 'object' && orderIdOrPayload !== null) {
      const {
        orderId,
        reason: reasonText,
        reasonCode,
        idempotencyKey,
      } = orderIdOrPayload;

      const response = await axios.post(
        `/api/v1/food/orders/${orderId}/cancel`,
        {
          reason: reasonText || undefined,
          reason_code: reasonCode || undefined,
          idempotency_key: idempotencyKey || undefined,
        },
        { withCredentials: true }
      );

      return response.data?.data ?? null;
    }

    const response = await axios.post(
      `/api/v1/food/orders/${orderIdOrPayload}/cancel`,
      { reason },
      { withCredentials: true }
    );

    return response.data?.data ?? null;
  }

  return {
    fetchPaymentGateways,
    placeOrder,
    fetchOrder,
    getCancellationReasons,
    getCancellationQuote,
    cancelOrder,
  };
}
