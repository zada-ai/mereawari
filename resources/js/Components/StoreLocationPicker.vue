<template>
  <div class="store-location-picker">
    <div class="autocomplete-container">
      <input
        type="text"
        class="form-control"
        v-model="search"
        :placeholder="placeholder"
        autocomplete="off"
        @input="onSearchInput"
      />
      <div v-if="suggestions.length" class="autocomplete-results">
        <div
          v-for="suggestion in suggestions"
          :key="suggestion.placeId"
          class="autocomplete-item"
          @click="selectSuggestion(suggestion)"
        >
          {{ suggestion.formattedAddress }}
        </div>
      </div>
    </div>
    <small class="text-muted d-block mt-1 mb-2">
      Search an address above, or click/drag the pin on the map — the address updates to match.
    </small>
    <div ref="mapEl" class="store-location-picker__map" :style="{ height }"></div>
  </div>
</template>

<script>
import { loadGoogleMaps } from './googleMapsLoader';

const DEFAULT_CENTER = { lat: 20.5937, lng: 78.9629 }; // India, used only when no coordinates exist yet

export default {
  name: 'StoreLocationPicker',
  props: {
    googleMapKey: { type: String, default: '' },
    latitude: { type: [Number, String], default: null },
    longitude: { type: [Number, String], default: null },
    height: { type: String, default: '260px' },
    placeholder: { type: String, default: 'Search for an address…' },
  },
  emits: ['update:latitude', 'update:longitude', 'place-selected'],
  data() {
    return {
      search: '',
      suggestions: [],
      debounceTimer: null,
    };
  },
  computed: {
    hasCoords() {
      return this.latitude !== null && this.latitude !== '' && this.longitude !== null && this.longitude !== '';
    },
  },
  mounted() {
    if (!this.googleMapKey) {
      return;
    }
    loadGoogleMaps(this.googleMapKey).then(() => this.initMap());
  },
  methods: {
    initMap() {
      const center = this.hasCoords
        ? { lat: parseFloat(this.latitude), lng: parseFloat(this.longitude) }
        : DEFAULT_CENTER;

      this.map = new google.maps.Map(this.$refs.mapEl, {
        center,
        zoom: this.hasCoords ? 16 : 5,
      });

      this.marker = new google.maps.Marker({
        position: center,
        map: this.map,
        draggable: true,
        visible: this.hasCoords,
      });

      this.geocoder = new google.maps.Geocoder();

      this.marker.addListener('dragend', () => {
        const position = this.marker.getPosition();
        this.emitCoords(position.lat(), position.lng());
        this.reverseGeocode(position.lat(), position.lng());
      });

      this.map.addListener('click', (event) => {
        this.marker.setPosition(event.latLng);
        this.marker.setVisible(true);
        this.emitCoords(event.latLng.lat(), event.latLng.lng());
        this.reverseGeocode(event.latLng.lat(), event.latLng.lng());
      });
    },
    reverseGeocode(lat, lng) {
      this.geocoder.geocode({ location: { lat, lng } }, (results, status) => {
        if (status !== 'OK' || !results?.length) {
          return;
        }

        const result = results[0];
        this.$emit('place-selected', {
          address: result.formatted_address || '',
          city: this.extractLegacyComponent(result.address_components, 'locality'),
          postalCode: this.extractLegacyComponent(result.address_components, 'postal_code'),
          latitude: lat,
          longitude: lng,
        });
      });
    },
    emitCoords(lat, lng) {
      this.$emit('update:latitude', lat);
      this.$emit('update:longitude', lng);
    },
    onSearchInput() {
      clearTimeout(this.debounceTimer);
      if (this.search.trim().length < 3) {
        this.suggestions = [];
        return;
      }
      this.debounceTimer = setTimeout(() => this.fetchAutocompleteResults(this.search), 300);
    },
    fetchAutocompleteResults(search) {
      fetch('https://places.googleapis.com/v1/places:autocomplete', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-Goog-Api-Key': this.googleMapKey,
          'X-Goog-FieldMask': 'suggestions.placePrediction.placeId,suggestions.placePrediction.text',
        },
        body: JSON.stringify({ input: search }),
      })
        .then((response) => response.json())
        .then((data) => {
          this.suggestions = (data.suggestions || [])
            .filter((suggestion) => suggestion.placePrediction)
            .map((suggestion) => ({
              placeId: suggestion.placePrediction.placeId,
              formattedAddress: suggestion.placePrediction.text.text,
            }));
        })
        .catch((error) => {
          console.error('Error fetching autocomplete results:', error);
        });
    },
    selectSuggestion(suggestion) {
      fetch(`https://places.googleapis.com/v1/places/${suggestion.placeId}`, {
        headers: {
          'X-Goog-Api-Key': this.googleMapKey,
          'X-Goog-FieldMask': 'formattedAddress,location,addressComponents',
        },
      })
        .then((response) => response.json())
        .then((data) => {
          this.search = '';
          this.suggestions = [];

          const lat = data.location.latitude;
          const lng = data.location.longitude;
          const position = { lat, lng };

          if (this.map && this.marker) {
            this.map.setCenter(position);
            this.map.setZoom(16);
            this.marker.setPosition(position);
            this.marker.setVisible(true);
          }

          this.emitCoords(lat, lng);
          this.$emit('place-selected', {
            address: data.formattedAddress || '',
            city: this.extractComponent(data.addressComponents, 'locality'),
            postalCode: this.extractComponent(data.addressComponents, 'postal_code'),
            latitude: lat,
            longitude: lng,
          });
        })
        .catch((error) => {
          console.error('Error fetching place details:', error);
        });
    },
    extractComponent(components, type) {
      const match = (components || []).find((component) => (component.types || []).includes(type));
      return match ? match.longText : '';
    },
    // Classic Geocoder results use address_components/long_name, not the New Places
    // API's addressComponents/longText shape used by extractComponent() above.
    extractLegacyComponent(components, type) {
      const match = (components || []).find((component) => (component.types || []).includes(type));
      return match ? match.long_name : '';
    },
  },
};
</script>

<style scoped>
.store-location-picker__map {
  width: 100%;
  border-radius: 6px;
  border: 1px solid var(--vz-border-color, #ccc);
}
.autocomplete-container {
  position: relative;
}
.autocomplete-results {
  border: 1px solid #ccc;
  max-height: 200px;
  overflow-y: auto;
  position: absolute;
  width: 100%;
  background-color: white;
  z-index: 1000;
}
.autocomplete-item {
  padding: 5px 8px;
  cursor: pointer;
}
.autocomplete-item:hover {
  background-color: #f0f0f0;
}
</style>
