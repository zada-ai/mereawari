import axios from 'axios';

export function usePharmacyOrders() {
  async function listOrders(page = 1) {
    const response = await axios.get('/api/v1/pharmacy/orders', {
      params: { page, per_page: 15 },
      withCredentials: true,
    });

    return { data: response.data?.data ?? [], meta: response.data?.meta ?? {} };
  }

  async function fetchOrder(orderId) {
    const response = await axios.get(`/api/v1/pharmacy/orders/${orderId}`, { withCredentials: true });

    return response.data?.data ?? null;
  }

  async function cancellationReasons() {
    const response = await axios.get('/api/v1/pharmacy/cancellation-reasons', {
      params: { actor: 'customer' },
      withCredentials: true,
    });

    return response.data?.data ?? [];
  }

  async function cancellationQuote(orderId, reasonCode) {
    const response = await axios.post(
      `/api/v1/pharmacy/orders/${orderId}/cancellation-quote`,
      { reason_code: reasonCode },
      { withCredentials: true }
    );

    return response.data?.data ?? null;
  }

  async function cancelOrder(orderId, reason, reasonCode) {
    const response = await axios.post(
      `/api/v1/pharmacy/orders/${orderId}/cancel`,
      { reason, reason_code: reasonCode },
      { withCredentials: true }
    );

    return response.data?.data ?? null;
  }

  return {
    listOrders,
    fetchOrder,
    cancellationReasons,
    cancellationQuote,
    cancelOrder,
  };
}
