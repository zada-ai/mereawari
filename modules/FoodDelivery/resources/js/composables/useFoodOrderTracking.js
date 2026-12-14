import { reactive, ref } from 'vue';
import axios from 'axios';
import { getApps, initializeApp } from 'firebase/app';
import { getAuth, onAuthStateChanged } from 'firebase/auth';
import { getDatabase, onChildChanged, onValue, ref as dbRef } from 'firebase/database';

const TERMINAL_STATUSES = new Set([
  'delivered',
  'rated',
  'cancelled_by_user',
  'cancelled_by_store',
  'cancelled_by_driver',
  'cancelled_by_admin',
  'auto_cancelled',
  'failed_delivery',
]);

const DRIVER_PHASE_STATUSES = new Set([
  'driver_assigned',
  'picked_up',
]);

const ACTIVE_POLL_STATUSES = new Set([
  'pending_payment',
  'placed',
  'store_accepted',
  'preparing',
  'ready_for_pickup',
  'driver_assigned',
  'picked_up',
]);

const VEHICLE_ICON_ALIASES = {
  bike: 'motor_bike',
  motorbike: 'motor_bike',
};

const mapIconUrl = (name) => `/image/map/${name}.png`;

const resolveVehicleIconName = (iconName) => {
  const key = String(iconName || 'car').toLowerCase().trim();
  return VEHICLE_ICON_ALIASES[key] || key || 'car';
};

export function useFoodOrderTracking() {
  const state = reactive({
    driverPosition: null,
    tripArrived: false,
    tripStarted: false,
    isCancelled: false,
    connected: false,
    realtimeUnavailable: false,
    lastUpdatedAt: null,
  });

  let pollTimer = null;
  let requestUnsub = null;
  let driverUnsub = null;
  let authUnsub = null;
  let mapInstance = null;
  let storeMarker = null;
  let dropMarker = null;
  let driverMarker = null;
  let lastVehicleIcon = 'car';
  const mapReady = ref(false);

  const createMarkerIcon = (iconName, size = 30) => {
    if (!window.google?.maps) return undefined;
    const resolved = resolveVehicleIconName(iconName);
    return {
      url: mapIconUrl(resolved),
      scaledSize: new window.google.maps.Size(size, size),
      anchor: new window.google.maps.Point(size / 2, size / 2),
    };
  };

  const fitMapToMarkers = () => {
    if (!mapInstance || !window.google?.maps) return;
    const bounds = new window.google.maps.LatLngBounds();
    let hasPoint = false;
    [storeMarker, dropMarker, driverMarker].forEach((marker) => {
      if (marker?.getPosition) {
        bounds.extend(marker.getPosition());
        hasPoint = true;
      }
    });
    if (hasPoint) {
      mapInstance.fitBounds(bounds, 72);
    }
  };

  const mergeOrder = (current, incoming) => {
    if (!incoming) return current;
    return {
      ...current,
      ...incoming,
      store: { ...(current?.store || {}), ...(incoming?.store || {}) },
      tracking: incoming.tracking ?? current?.tracking ?? null,
    };
  };

  const fetchTracking = async (orderId) => {
    const response = await axios.get(`/api/v1/food/orders/${orderId}/tracking`, {
      withCredentials: true,
    });
    return response.data?.data ?? null;
  };

  const fetchOrder = async (orderId) => {
    const response = await axios.get(`/api/v1/food/orders/${orderId}`, {
      withCredentials: true,
    });
    return response.data?.data ?? null;
  };

  const ensureFirebaseApp = (firebaseConfig) => {
    if (!firebaseConfig?.apiKey) return null;
    const existing = getApps().find((app) => app.name === 'foodCustomerTracking');
    if (existing) return existing;
    return initializeApp(firebaseConfig, 'foodCustomerTracking');
  };

  const teardownRealtime = () => {
    if (requestUnsub) {
      requestUnsub();
      requestUnsub = null;
    }
    if (driverUnsub) {
      driverUnsub();
      driverUnsub = null;
    }
    if (authUnsub) {
      authUnsub();
      authUnsub = null;
    }
    state.connected = false;
  };

  const updateDriverMarker = (position, iconName = 'car') => {
    if (!mapInstance || !window.google?.maps) return;
    const lat = Number(position?.lat);
    const lng = Number(position?.lng);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;

    lastVehicleIcon = resolveVehicleIconName(iconName);
    const latLng = new window.google.maps.LatLng(lat, lng);
    const icon = createMarkerIcon(lastVehicleIcon, 30);

    if (!driverMarker) {
      driverMarker = new window.google.maps.Marker({
        position: latLng,
        map: mapInstance,
        icon,
        title: 'Delivery partner',
        zIndex: 999,
        optimized: false,
      });
    } else {
      driverMarker.setMap(mapInstance);
      driverMarker.setPosition(latLng);
      if (icon) {
        driverMarker.setIcon(icon);
      }
    }

    fitMapToMarkers();
  };

  const renderStaticMarkers = (order) => {
    if (!mapInstance || !window.google?.maps) return;
    const store = order?.store;
    const dropLat = order?.delivery_lat ?? order?.tracking?.drop_lat;
    const dropLng = order?.delivery_lng ?? order?.tracking?.drop_lng;
    const pickLat = store?.latitude ?? order?.tracking?.pick_lat;
    const pickLng = store?.longitude ?? order?.tracking?.pick_lng;

    if (pickLat != null && pickLng != null) {
      const pos = new window.google.maps.LatLng(Number(pickLat), Number(pickLng));
      if (!storeMarker) {
        storeMarker = new window.google.maps.Marker({
          position: pos,
          map: mapInstance,
          icon: {
            url: mapIconUrl('pickup'),
            scaledSize: new window.google.maps.Size(32, 32),
            anchor: new window.google.maps.Point(16, 32),
          },
          title: store?.name || 'Restaurant',
          zIndex: 1,
        });
      } else {
        storeMarker.setMap(mapInstance);
        storeMarker.setPosition(pos);
      }
    }

    if (dropLat != null && dropLng != null) {
      const pos = new window.google.maps.LatLng(Number(dropLat), Number(dropLng));
      if (!dropMarker) {
        dropMarker = new window.google.maps.Marker({
          position: pos,
          map: mapInstance,
          icon: {
            url: mapIconUrl('drop'),
            scaledSize: new window.google.maps.Size(32, 32),
            anchor: new window.google.maps.Point(16, 32),
          },
          title: 'Delivery address',
          zIndex: 2,
        });
      } else {
        dropMarker.setMap(mapInstance);
        dropMarker.setPosition(pos);
      }
    }

    fitMapToMarkers();
  };

  const loadGoogleMaps = (apiKey) => new Promise((resolve, reject) => {
    if (window.google?.maps) {
      resolve(window.google.maps);
      return;
    }
    const scriptId = 'food-google-maps-sdk';
    if (document.getElementById(scriptId)) {
      const wait = setInterval(() => {
        if (window.google?.maps) {
          clearInterval(wait);
          resolve(window.google.maps);
        }
      }, 120);
      return;
    }
    const script = document.createElement('script');
    script.id = scriptId;
    script.src = `https://maps.googleapis.com/maps/api/js?key=${apiKey}`;
    script.async = true;
    script.defer = true;
    script.onload = () => resolve(window.google.maps);
    script.onerror = reject;
    document.head.appendChild(script);
  });

  const initMap = async ({ mapElement, googleMapKey, order }) => {
    if (!mapElement || !googleMapKey) return;
    await loadGoogleMaps(googleMapKey);

    if (driverMarker) {
      driverMarker.setMap(null);
      driverMarker = null;
    }
    if (storeMarker) {
      storeMarker.setMap(null);
      storeMarker = null;
    }
    if (dropMarker) {
      dropMarker.setMap(null);
      dropMarker = null;
    }

    const center = {
      lat: Number(order?.delivery_lat || order?.store?.latitude || 20.5937),
      lng: Number(order?.delivery_lng || order?.store?.longitude || 78.9629),
    };
    mapInstance = new window.google.maps.Map(mapElement, {
      center,
      zoom: 14,
      disableDefaultUI: true,
      zoomControl: true,
      gestureHandling: 'greedy',
    });
    renderStaticMarkers(order);
    if (state.driverPosition) {
      updateDriverMarker(
        state.driverPosition,
        state.driverPosition.vehicleTypeIcon || order?.tracking?.vehicle_type_icon || lastVehicleIcon,
      );
    }
    mapReady.value = true;
  };

  const subscribeRealtime = ({ firebaseConfig, order, onOrderPatch }) => {
    teardownRealtime();
    const tracking = order?.tracking;
    if (!tracking?.request_id || !firebaseConfig?.apiKey) {
      state.realtimeUnavailable = true;
      return;
    }

    const app = ensureFirebaseApp(firebaseConfig);
    if (!app) {
      state.realtimeUnavailable = true;
      return;
    }

    const auth = getAuth(app);
    const startListeners = () => {
      const database = getDatabase(app);
      const requestRef = dbRef(database, `requests/${tracking.request_id}`);
      requestUnsub = onChildChanged(requestRef, async (snapshot) => {
        const key = snapshot.key;
        const value = snapshot.val();
        if (key === 'trip_arrived') state.tripArrived = value == 1;
        if (key === 'trip_start') state.tripStarted = value == 1;
        if (key === 'is_cancelled' || key === 'is_cancel') state.isCancelled = value == 1;
        if (['modified_by_driver', 'trip_arrived', 'trip_start', 'is_cancelled', 'is_cancel', 'driver_id'].includes(key)) {
          try {
            const fresh = await fetchTracking(order.id);
            if (fresh) onOrderPatch?.(fresh);
          } catch (_) {
            /* polling fallback handles refresh */
          }
        }
        state.lastUpdatedAt = Date.now();
      });

      if (tracking.driver_id) {
        const driverRef = dbRef(database, `drivers/driver_${tracking.driver_id}`);
        driverUnsub = onValue(driverRef, (snapshot) => {
          const driverData = snapshot.val();
          if (driverData?.l?.[0] == null || driverData?.l?.[1] == null) {
            return;
          }

          const vehicleTypeIcon = driverData.vehicle_type_icon || tracking.vehicle_type_icon || 'car';
          state.driverPosition = {
            lat: Number(driverData.l[0]),
            lng: Number(driverData.l[1]),
            bearing: driverData.bearing ?? 0,
            vehicleTypeIcon,
          };
          updateDriverMarker(state.driverPosition, vehicleTypeIcon);
          state.connected = true;
          state.realtimeUnavailable = false;
          state.lastUpdatedAt = Date.now();
        }, (error) => {
          state.realtimeUnavailable = true;
          console.warn('Food tracking driver listener failed', error);
        });
      }
    };

    if (auth.currentUser) {
      startListeners();
      return;
    }

    authUnsub = onAuthStateChanged(auth, (user) => {
      if (user) {
        startListeners();
      } else {
        state.realtimeUnavailable = true;
      }
    });
  };

  const startPolling = ({ orderId, onOrderPatch, intervalMs = 20000 }) => {
    stopPolling();
    pollTimer = setInterval(async () => {
      try {
        const fresh = await fetchOrder(orderId);
        if (fresh) {
          onOrderPatch?.(fresh);
          state.lastUpdatedAt = Date.now();
          if (TERMINAL_STATUSES.has(String(fresh.status || '').toLowerCase())) {
            stopPolling();
            teardownRealtime();
          }
        }
      } catch (_) {
        /* silent fallback */
      }
    }, intervalMs);
  };

  const stopPolling = () => {
    if (pollTimer) {
      clearInterval(pollTimer);
      pollTimer = null;
    }
  };

  const startTracking = async ({
    order,
    firebaseConfig,
    googleMapKey,
    mapElement,
    onOrderPatch,
  }) => {
    if (!order?.id) return;
    const status = String(order.status || '').toLowerCase();
    if (!ACTIVE_POLL_STATUSES.has(status) && !TERMINAL_STATUSES.has(status)) return;

    if (mapElement && googleMapKey) {
      await initMap({ mapElement, googleMapKey, order });
    }

    const patchHandler = (incoming) => {
      const merged = mergeOrder(order, incoming);
      Object.assign(order, merged);
      renderStaticMarkers(order);
      if (state.driverPosition && mapInstance) {
        updateDriverMarker(
          state.driverPosition,
          state.driverPosition.vehicleTypeIcon || merged?.tracking?.vehicle_type_icon || lastVehicleIcon,
        );
      }
      onOrderPatch?.(merged);
      if (DRIVER_PHASE_STATUSES.has(String(merged.status || '').toLowerCase()) && merged.tracking?.request_id) {
        subscribeRealtime({ firebaseConfig, order: merged, onOrderPatch: patchHandler });
      }
    };

    startPolling({ orderId: order.id, onOrderPatch: patchHandler });

    if (DRIVER_PHASE_STATUSES.has(status) && order.tracking?.request_id) {
      subscribeRealtime({ firebaseConfig, order, onOrderPatch: patchHandler });
    }
  };

  const stopTracking = () => {
    stopPolling();
    teardownRealtime();
    mapInstance = null;
    storeMarker = null;
    dropMarker = null;
    driverMarker = null;
    lastVehicleIcon = 'car';
    mapReady.value = false;
    state.driverPosition = null;
    state.tripArrived = false;
    state.tripStarted = false;
    state.isCancelled = false;
    state.realtimeUnavailable = false;
    state.connected = false;
    state.lastUpdatedAt = null;
  };

  return {
    state,
    mapReady,
    fetchOrder,
    fetchTracking,
    mergeOrder,
    startTracking,
    stopTracking,
    initMap,
  };
}
