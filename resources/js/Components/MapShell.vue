<template>
  <div ref="root" class="map-shell" :style="{ width: '100%', height }"></div>
</template>

<script>
import { onMounted, onBeforeUnmount, ref, watch } from 'vue';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

/**
 * Provider-aware map shell for admin/web.
 * - google_map → Google Maps JS (expects window.google)
 * - open_street_map / mapbox → Leaflet + tile URL from map_config
 */
export default {
  name: 'MapShell',
  props: {
    mapConfig: { type: Object, required: true },
    center: {
      type: Object,
      default: () => ({ lat: 0, lng: 0 }),
    },
    zoom: { type: Number, default: 13 },
    height: { type: String, default: '400px' },
    markers: { type: Array, default: () => [] },
  },
  emits: ['ready', 'click'],
  setup(props, { emit }) {
    const root = ref(null);
    let map = null;
    let leafletLayer = null;
    let googleMap = null;
    let googleMarkers = [];
    let leafletMarkers = [];

    const provider = () =>
      (props.mapConfig?.provider || props.mapConfig?.map_type || 'google_map').toString();

    const clearMarkers = () => {
      googleMarkers.forEach((m) => m.setMap && m.setMap(null));
      googleMarkers = [];
      leafletMarkers.forEach((m) => map && map.removeLayer(m));
      leafletMarkers = [];
    };

    const renderMarkers = () => {
      clearMarkers();
      (props.markers || []).forEach((m) => {
        const lat = Number(m.lat);
        const lng = Number(m.lng);
        if (Number.isNaN(lat) || Number.isNaN(lng)) return;

        if (provider() === 'google_map' && googleMap && window.google?.maps) {
          const marker = new window.google.maps.Marker({
            map: googleMap,
            position: { lat, lng },
            title: m.title || '',
          });
          googleMarkers.push(marker);
        } else if (map) {
          const marker = L.marker([lat, lng]);
          if (m.title) marker.bindPopup(m.title);
          marker.addTo(map);
          leafletMarkers.push(marker);
        }
      });
    };

    const initGoogle = () => {
      if (!window.google?.maps || !root.value) return false;
      googleMap = new window.google.maps.Map(root.value, {
        center: { lat: Number(props.center.lat), lng: Number(props.center.lng) },
        zoom: props.zoom,
      });
      googleMap.addListener('click', (e) => {
        emit('click', { lat: e.latLng.lat(), lng: e.latLng.lng() });
      });
      emit('ready', { provider: 'google_map', map: googleMap });
      renderMarkers();
      return true;
    };

    const initLeaflet = () => {
      if (!root.value) return;
      map = L.map(root.value).setView(
        [Number(props.center.lat), Number(props.center.lng)],
        props.zoom
      );
      const url =
        props.mapConfig?.tile_url_template ||
        'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
      const attribution =
        props.mapConfig?.tile_attribution || '&copy; OpenStreetMap';
      leafletLayer = L.tileLayer(url, { attribution, maxZoom: 20 }).addTo(map);
      map.on('click', (e) => {
        emit('click', { lat: e.latlng.lat, lng: e.latlng.lng });
      });
      emit('ready', { provider: provider(), map });
      renderMarkers();
    };

    const boot = () => {
      destroy();
      if (provider() === 'google_map') {
        if (!initGoogle()) {
          // Fallback if Maps JS not loaded yet
          initLeaflet();
        }
      } else {
        initLeaflet();
      }
    };

    const destroy = () => {
      clearMarkers();
      if (map) {
        map.remove();
        map = null;
        leafletLayer = null;
      }
      googleMap = null;
      if (root.value) root.value.innerHTML = '';
    };

    onMounted(boot);
    onBeforeUnmount(destroy);

    watch(
      () => [props.mapConfig?.provider, props.mapConfig?.tile_url_template, props.markers],
      () => {
        boot();
      },
      { deep: true }
    );

    return { root };
  },
};
</script>

<style scoped>
.map-shell {
  min-height: 200px;
  border-radius: 8px;
  overflow: hidden;
}
</style>
