import axios from 'axios';

export function useGroceryOrderRating() {
  async function fetchRatingForm(orderId) {
    const response = await axios.get(`/api/v1/grocery/orders/${orderId}/rating-form`, {
      withCredentials: true,
    });

    return response.data?.data ?? null;
  }

  async function submitRating(orderId, payload) {
    const response = await axios.post(`/api/v1/grocery/orders/${orderId}/rating`, payload, {
      withCredentials: true,
    });

    return response.data?.data ?? null;
  }

  async function skipRating(orderId) {
    return submitRating(orderId, { skip: true });
  }

  return {
    fetchRatingForm,
    submitRating,
    skipRating,
  };
}
