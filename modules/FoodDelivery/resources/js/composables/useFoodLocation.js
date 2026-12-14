import { computed, ref } from 'vue';
import axios from 'axios';

const STORAGE_KEY = 'food_delivery_location';

export function useFoodLocation(initialLocation = null) {
  const location = ref(initialLocation || readStoredLocation());

  const hasLocation = computed(() => {
    const lat = location.value?.lat;
    const lng = location.value?.lng;

    return lat !== null && lat !== undefined && lng !== null && lng !== undefined && lat !== '' && lng !== '';
  });

  function readStoredLocation() {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  }

  function persistLocation(payload) {
    location.value = payload;
    localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
  }

  async function saveLocation(payload) {
    const response = await axios.post('/api/v1/food/location', payload, {
      withCredentials: true,
    });
    const saved = response.data?.data ?? payload;
    persistLocation(saved);

    return saved;
  }

  function locationParams() {
    if (!hasLocation.value) {
      return {};
    }

    return {
      lat: location.value.lat,
      lng: location.value.lng,
    };
  }

  function locationHeaders() {
    if (!hasLocation.value) {
      return {};
    }

    return {
      'X-Food-Lat': String(location.value.lat),
      'X-Food-Lng': String(location.value.lng),
    };
  }

  async function foodGet(path, params = {}) {
    return axios.get(path, {
      params: { ...locationParams(), ...params },
      headers: locationHeaders(),
      withCredentials: true,
    });
  }

  return {
    location,
    hasLocation,
    saveLocation,
    persistLocation,
    locationParams,
    locationHeaders,
    foodGet,
  };
}
