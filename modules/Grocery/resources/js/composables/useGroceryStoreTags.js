import axios from 'axios';

export function useGroceryStoreTags() {
  async function fetchTags() {
    const response = await axios.get('/api/v1/grocery/tags', { withCredentials: true });

    return response.data?.data ?? [];
  }

  return { fetchTags };
}
