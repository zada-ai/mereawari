<script>
import { ref } from 'vue';

export default {
  props: {
    googleMapKey: String,
    asModal: {
      type: Boolean,
      default: false,
    },
    title: {
      type: String,
      default: 'Where should we deliver?',
    },
    subtitle: {
      type: String,
      default: 'Set your location to discover nearby options.',
    },
  },
  emits: ['location-set', 'close'],
  setup(props, { emit }) {
    const address = ref('');
    const suggestions = ref([]);
    const loading = ref(false);
    const error = ref('');
    const locating = ref(false);

    const fetchSuggestions = async (search) => {
      if (!props.googleMapKey || search.length < 3) {
        suggestions.value = [];
        return;
      }

      try {
        const response = await fetch('https://places.googleapis.com/v1/places:autocomplete', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Goog-Api-Key': props.googleMapKey,
            'X-Goog-FieldMask': 'suggestions.placePrediction.placeId,suggestions.placePrediction.text',
          },
          body: JSON.stringify({ input: search }),
        });
        const data = await response.json();
        suggestions.value = (data.suggestions || [])
          .filter((item) => item.placePrediction)
          .map((item) => ({
            placeId: item.placePrediction.placeId,
            formattedAddress: item.placePrediction.text?.text || '',
          }));
      } catch (e) {
        console.error(e);
        suggestions.value = [];
      }
    };

    const onInput = () => {
      clearTimeout(window.__locationPickerDebounce);
      window.__locationPickerDebounce = setTimeout(() => fetchSuggestions(address.value), 300);
    };

    const selectSuggestion = async (suggestion) => {
      loading.value = true;
      error.value = '';

      try {
        const response = await fetch(
          `https://places.googleapis.com/v1/places/${suggestion.placeId}?fields=location`,
          {
            headers: {
              'X-Goog-Api-Key': props.googleMapKey,
              'X-Goog-FieldMask': 'location',
            },
          }
        );
        const data = await response.json();
        emit('location-set', {
          lat: data.location.latitude,
          lng: data.location.longitude,
          address: suggestion.formattedAddress,
          place_id: suggestion.placeId,
        });
        suggestions.value = [];
        address.value = suggestion.formattedAddress;
      } catch (e) {
        error.value = 'Could not resolve that address. Try again.';
      } finally {
        loading.value = false;
      }
    };

    const useCurrentLocation = () => {
      if (!navigator.geolocation) {
        error.value = 'Geolocation is not supported in this browser.';
        return;
      }

      locating.value = true;
      error.value = '';

      navigator.geolocation.getCurrentPosition(
        (position) => {
          locating.value = false;
          emit('location-set', {
            lat: position.coords.latitude,
            lng: position.coords.longitude,
            address: 'Current location',
            place_id: null,
          });
        },
        () => {
          locating.value = false;
          error.value = 'Unable to access your location. Enter an address instead.';
        },
        { enableHighAccuracy: true, timeout: 10000 }
      );
    };

    return {
      address,
      suggestions,
      loading,
      error,
      locating,
      onInput,
      selectSuggestion,
      useCurrentLocation,
      close: () => emit('close'),
    };
  },
};
</script>

<template>
  <div :class="asModal ? 'location-picker-modal-backdrop' : 'location-picker-gate'">
    <div :class="asModal ? 'location-picker-modal' : 'location-picker-gate__card'">
      <div class="location-picker__body">
        <div v-if="asModal" class="location-picker__header">
          <h2>Change delivery location</h2>
          <button type="button" class="location-picker__close" aria-label="Close" @click="close">
            <i class="ri-close-line"></i>
          </button>
        </div>
        <template v-else>
          <div class="location-picker__icon">
            <i class="ri-map-pin-2-fill"></i>
          </div>
          <h1 class="location-picker__title">{{ title }}</h1>
          <p class="location-picker__subtitle">{{ subtitle }}</p>
        </template>

        <button
          type="button"
          class="location-picker__gps-btn"
          :disabled="locating"
          @click="useCurrentLocation"
        >
          <i class="ri-crosshair-2-line"></i>
          {{ locating ? 'Detecting location…' : 'Use current location' }}
        </button>

        <div class="location-picker__divider">
          <span>or search for an area</span>
        </div>

        <div class="location-picker__search">
          <i class="ri-search-line"></i>
          <input
            v-model="address"
            type="text"
            placeholder="Search area, street, landmark…"
            autocomplete="off"
            @input="onInput"
          />
          <ul v-if="suggestions.length" class="location-picker-suggestions">
            <li
              v-for="item in suggestions"
              :key="item.placeId"
              @click="selectSuggestion(item)"
            >
              <i class="ri-map-pin-line"></i>
              <span>{{ item.formattedAddress }}</span>
            </li>
          </ul>
        </div>

        <p v-if="error" class="location-picker__error">{{ error }}</p>
        <p v-if="loading" class="location-picker__loading">Saving location…</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.location-picker-gate {
  min-height: 70vh;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.5rem;
}

.location-picker-gate__card,
.location-picker-modal {
  width: 100%;
  max-width: 480px;
  background: var(--storefront-surface, #fff);
  border-radius: var(--storefront-radius-lg, 20px);
  box-shadow: var(--storefront-shadow-lg);
  border: 1px solid var(--storefront-border, rgba(15, 23, 42, 0.08));
  overflow: hidden;
}

.location-picker-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.5);
  backdrop-filter: blur(4px);
  z-index: 1050;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}

.location-picker__body {
  padding: 2rem 1.75rem;
}

.location-picker__icon {
  width: 64px;
  height: 64px;
  border-radius: 50%;
  background: var(--storefront-primary-soft, rgba(59, 75, 122, 0.1));
  color: var(--storefront-primary, #3b4b7a);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.75rem;
  margin-bottom: 1.25rem;
}

.location-picker__title {
  font-size: 1.5rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  margin: 0 0 0.5rem;
}

.location-picker__subtitle {
  color: var(--storefront-text-muted, #6b7280);
  margin: 0 0 1.5rem;
  font-size: 0.95rem;
}

.location-picker__header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1.25rem;
}

.location-picker__header h2 {
  font-size: 1.125rem;
  font-weight: 700;
  margin: 0;
}

.location-picker__close {
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 50%;
  background: var(--storefront-bg, #f8f9fc);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.1rem;
}

.location-picker__gps-btn {
  width: 100%;
  padding: 0.85rem;
  border: none;
  border-radius: var(--storefront-radius-pill);
  background: var(--storefront-primary, #3b4b7a);
  color: #fff;
  font-weight: 600;
  font-size: 0.95rem;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.5rem;
  transition: background 0.15s ease;
}

.location-picker__gps-btn:hover:not(:disabled) {
  background: var(--storefront-primary-dark, #2c3a61);
}

.location-picker__gps-btn:disabled {
  opacity: 0.7;
  cursor: not-allowed;
}

.location-picker__divider {
  display: flex;
  align-items: center;
  gap: 1rem;
  margin: 1.25rem 0;
  color: var(--storefront-text-muted, #6b7280);
  font-size: 0.8rem;
}

.location-picker__divider::before,
.location-picker__divider::after {
  content: '';
  flex: 1;
  height: 1px;
  background: var(--storefront-border, rgba(15, 23, 42, 0.08));
}

.location-picker__search {
  position: relative;
  display: flex;
  align-items: center;
  background: var(--storefront-bg, #f8f9fc);
  border: 1px solid var(--storefront-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--storefront-radius-md, 14px);
  padding: 0 1rem;
  transition: border-color 0.15s ease;
}

.location-picker__search:focus-within {
  border-color: var(--storefront-primary-soft, rgba(59, 75, 122, 0.35));
}

.location-picker__search i {
  color: var(--storefront-text-muted, #6b7280);
  flex-shrink: 0;
}

.location-picker__search input {
  flex: 1;
  border: none;
  outline: none;
  background: transparent;
  padding: 0.85rem 0.75rem;
  font-size: 0.95rem;
}

.location-picker-suggestions {
  position: absolute;
  top: calc(100% + 6px);
  left: 0;
  right: 0;
  z-index: 10;
  max-height: 240px;
  overflow: auto;
  list-style: none;
  padding: 0.5rem;
  margin: 0;
  background: var(--storefront-surface, #fff);
  border-radius: var(--storefront-radius-md, 14px);
  box-shadow: var(--storefront-shadow-lg);
  border: 1px solid var(--storefront-border, rgba(15, 23, 42, 0.08));
}

.location-picker-suggestions li {
  display: flex;
  align-items: flex-start;
  gap: 0.6rem;
  padding: 0.7rem 0.75rem;
  border-radius: var(--storefront-radius-sm, 10px);
  cursor: pointer;
  font-size: 0.875rem;
  transition: background 0.12s ease;
}

.location-picker-suggestions li:hover {
  background: var(--storefront-primary-soft, rgba(59, 75, 122, 0.1));
}

.location-picker-suggestions li i {
  color: var(--storefront-primary, #3b4b7a);
  margin-top: 2px;
  flex-shrink: 0;
}

.location-picker__error {
  color: var(--storefront-primary, #3b4b7a);
  font-size: 0.85rem;
  margin: 1rem 0 0;
}

.location-picker__loading {
  color: var(--storefront-text-muted, #6b7280);
  font-size: 0.85rem;
  margin: 1rem 0 0;
}
</style>
