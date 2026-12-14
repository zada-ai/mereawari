import axios from 'axios';

export function usePharmacyStoreTags() {
  async function fetchTags() {
    const response = await axios.get('/api/v1/pharmacy/tags', { withCredentials: true });

    return response.data?.data ?? [];
  }

  return { fetchTags };
}
