import axios from 'axios';

export function useEcommerceStoreTags() {
  async function fetchTags() {
    const response = await axios.get('/api/v1/ecommerce/tags', { withCredentials: true });

    return response.data?.data ?? [];
  }

  return { fetchTags };
}
