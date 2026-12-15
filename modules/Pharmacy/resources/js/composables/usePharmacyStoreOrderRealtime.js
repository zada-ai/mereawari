import { reactive } from 'vue';
import axios from 'axios';
import { useSharedState } from '@/composables/useSharedState.js';

const FIREBASE_APP_NAME = 'pharmacyStorePortal';
const WARMUP_MS = 1200;
const ALERT_SOUND_INTERVAL_MS = 8000;
const ALERT_TICK_MS = 1000;

const normalizeOrderStatus = (status) => {
  if (status && typeof status === 'object') {
    return String(status.value || status.name || '').toLowerCase();
  }

  return String(status || '').toLowerCase();
};

const state = reactive({
  stats: {
    pending_orders: 0,
    awaiting_rx_orders: 0,
    dispensing_orders: 0,
  },
  notifications: [],
  unreadCount: 0,
  toast: null,
  lastOrderEvent: null,
  connected: false,
  realtimeUnavailable: false,
  panelOpen: false,
  orderAutoCancelMins: 15,
  pendingNewOrders: [],
  alertClock: Date.now(),
});

let activeStoreId = null;
let listeners = [];
let warmupTimer = null;
let soundTimer = null;
let tickTimer = null;
let expireProcessTimer = null;
let orderCallbacks = [];
let notificationCallbacks = [];
let alertAudio = null;
let permissionDenied = false;

const isPermissionDeniedError = (error) => {
  const message = String(error?.message || error?.code || error || '').toLowerCase();

  return message.includes('permission_denied') || message.includes('permission denied');
};

export function formatCountdownSeconds(totalSeconds) {
  const safeSeconds = Math.max(0, totalSeconds);
  const minutes = Math.floor(safeSeconds / 60);
  const seconds = safeSeconds % 60;

  return `${minutes}:${String(seconds).padStart(2, '0')}`;
}

export function usePharmacyStoreOrderRealtime() {
  const { playAudioOnce } = useSharedState();

  const ensureAlertAudio = () => {
    if (typeof window === 'undefined') {
      return null;
    }

    if (!alertAudio) {
      alertAudio = new Audio('/audio/notification.mp3');
    }

    return alertAudio;
  };

  const playAlertChime = () => {
    const audio = ensureAlertAudio();

    if (!audio || document.visibilityState !== 'visible') {
      return;
    }

    audio.currentTime = 0;
    audio.play().catch(() => {});
  };

  const pruneExpiredPendingOrders = () => {
    const now = state.alertClock;
    const hadExpired = state.pendingNewOrders.some((order) => order.expiresAt <= now);

    state.pendingNewOrders = state.pendingNewOrders.filter((order) => order.expiresAt > now);

    if (hadExpired) {
      scheduleExpireProcess();
    }
  };

  const scheduleExpireProcess = () => {
    if (expireProcessTimer) {
      return;
    }

    expireProcessTimer = window.setTimeout(async () => {
      expireProcessTimer = null;

      try {
        const response = await axios.post('/pharmacy-delivery/store/orders/process-expired');

        if ((response.data?.cancelled || 0) > 0) {
          window.dispatchEvent(new CustomEvent('pharmacy-store-orders-changed'));
        }
      } catch (error) {
        console.error('Failed to auto-cancel expired store orders', error);
      }
    }, 400);
  };

  const stopAlertLoop = () => {
    if (soundTimer) {
      window.clearInterval(soundTimer);
      soundTimer = null;
    }

    if (tickTimer) {
      window.clearInterval(tickTimer);
      tickTimer = null;
    }
  };

  const ensureAlertLoop = () => {
    pruneExpiredPendingOrders();

    if (!state.pendingNewOrders.length) {
      stopAlertLoop();

      return;
    }

    if (!tickTimer) {
      tickTimer = window.setInterval(() => {
        state.alertClock = Date.now();
        pruneExpiredPendingOrders();

        if (!state.pendingNewOrders.length) {
          stopAlertLoop();
        }
      }, ALERT_TICK_MS);
    }

    if (!soundTimer) {
      playAlertChime();
      soundTimer = window.setInterval(() => {
        if (state.pendingNewOrders.length) {
          playAlertChime();
        }
      }, ALERT_SOUND_INTERVAL_MS);
    }
  };

  const registerPendingNewOrder = ({ orderId, orderNo, placedAt }) => {
    if (!orderId) {
      return;
    }

    const normalizedId = String(orderId);
    const placedMs = Number(placedAt) || Date.now();
    const expiresAt = placedMs + state.orderAutoCancelMins * 60 * 1000;

    if (state.pendingNewOrders.some((order) => order.orderId === normalizedId)) {
      return;
    }

    state.pendingNewOrders.push({
      orderId: normalizedId,
      orderNo: orderNo || '',
      placedAt: placedMs,
      expiresAt,
    });

    state.alertClock = Date.now();
    ensureAlertLoop();
  };

  const clearPendingNewOrder = (orderId) => {
    if (!orderId) {
      return;
    }

    const normalizedId = String(orderId);
    state.pendingNewOrders = state.pendingNewOrders.filter((order) => order.orderId !== normalizedId);

    if (!state.pendingNewOrders.length) {
      stopAlertLoop();
    }
  };

  const acknowledgeOrderLocal = (orderId) => {
    if (!orderId) {
      return;
    }

    const normalizedId = String(orderId);

    clearPendingNewOrder(normalizedId);

    if (state.toast?.order_id && String(state.toast.order_id) === normalizedId) {
      dismissToast();
    }

    state.notifications = state.notifications.filter(
      (notification) => String(notification.order_id) !== normalizedId,
    );
    syncUnreadCount();
  };

  const acknowledgeOrder = async (orderId) => {
    if (!orderId) {
      return;
    }

    const normalizedId = String(orderId);
    const relatedNotifications = state.notifications.filter(
      (notification) => String(notification.order_id) === normalizedId,
    );

    acknowledgeOrderLocal(orderId);

    await Promise.all(
      relatedNotifications.map((notification) => markNotificationRead(notification.id)),
    );
  };

  const normalizeNotification = (value, id) => ({
    id,
    title: value.title || 'Order update',
    body: value.body || '',
    type: value.type || 'info',
    url: value.url || null,
    order_id: value.order_id || null,
    order_no: value.order_no || null,
    placed_at: value.placed_at || value.updated_at || Date.now(),
    updated_at: value.updated_at || Date.now(),
    read: false,
  });

  const ensureFirebase = (firebaseConfig) => {
    if (!firebaseConfig?.apiKey || !firebaseConfig?.databaseURL || typeof window.firebase === 'undefined') {
      console.warn('[pharmacy-store-realtime] Firebase config or SDK missing', {
        hasApiKey: Boolean(firebaseConfig?.apiKey),
        hasDatabaseURL: Boolean(firebaseConfig?.databaseURL),
        hasSdk: typeof window.firebase !== 'undefined',
      });

      return null;
    }

    let app;

    try {
      app = window.firebase.app(FIREBASE_APP_NAME);
    } catch {
      app = window.firebase.initializeApp(firebaseConfig, FIREBASE_APP_NAME);
    }

    return app.database();
  };

  const ensureAuthenticatedFirebase = async (firebaseConfig) => {
    const database = ensureFirebase(firebaseConfig);

    if (!database) {
      return null;
    }

    if (typeof window.firebase === 'undefined') {
      return database;
    }

    let app;

    try {
      app = window.firebase.app(FIREBASE_APP_NAME);
    } catch {
      return database;
    }

    if (typeof app.auth !== 'function') {
      console.warn('[pharmacy-store-realtime] firebase-auth SDK not loaded');
      return database;
    }

    try {
      const response = await axios.get('/pharmacy-delivery/store/firebase/token');
      const token = response.data?.token;

      if (!token) {
        throw new Error('Missing Firebase custom token');
      }

      await app.auth().signInWithCustomToken(token);

      return database;
    } catch (error) {
      console.warn('[pharmacy-store-realtime] Firebase sign-in failed', error);
      state.realtimeUnavailable = true;

      return database;
    }
  };

  const handleFirebaseAccessError = (error, path) => {
    if (permissionDenied) {
      return;
    }

    if (!isPermissionDeniedError(error)) {
      console.error('[pharmacy-store-realtime] Firebase listener error at', path, error);

      return;
    }

    permissionDenied = true;
    state.realtimeUnavailable = true;
    state.connected = false;

    console.warn(
      '[pharmacy-store-realtime] Firebase permission denied at',
      path,
      '- merge rules from public/push-configurations/firebase-pharmacy-store-realtime.rules.json into your Firebase Realtime Database rules.',
    );

    listeners.forEach((off) => off());
    listeners = [];
  };

  const createAccessDeniedHandler = (path) => (error) => {
    handleFirebaseAccessError(error, path);
  };

  const isReadyForLiveEvents = () => state.connected && !permissionDenied;

  const handleOrderEvent = (event) => {
    const orderId = event.orderId || event.order_id;

    if (orderId) {
      if (event.event_type === 'order_cancelled' || (event.status && event.status !== 'placed')) {
        acknowledgeOrderLocal(orderId);
      } else if (event.status === 'placed' || event.event_type === 'new_order') {
        registerPendingNewOrder({
          orderId,
          orderNo: event.order_no,
          placedAt: event.placed_at || event.updated_at,
        });
      }
    }

    state.lastOrderEvent = { ...event, _ts: Date.now() };
    orderCallbacks.forEach((callback) => callback(state.lastOrderEvent));
  };

  const syncUnreadCount = () => {
    state.unreadCount = state.notifications.filter((item) => !item.read).length;
  };

  const handleNotification = (notification) => {
    if (notification.type === 'status_updated' && notification.order_id) {
      acknowledgeOrderLocal(notification.order_id);
      notificationCallbacks.forEach((callback) => callback(notification));

      return;
    }

    if (notification.type === 'order_cancelled' && notification.order_id) {
      acknowledgeOrderLocal(notification.order_id);
    }

    state.notifications = [notification, ...state.notifications.filter((item) => item.id !== notification.id)].slice(0, 20);
    syncUnreadCount();

    if (notification.type === 'new_order') {
      state.toast = notification;
      registerPendingNewOrder({
        orderId: notification.order_id,
        orderNo: notification.order_no,
        placedAt: notification.placed_at,
      });
    } else if (notification.type === 'order_cancelled') {
      state.toast = notification;
      playAudioOnce();
    } else {
      playAudioOnce();
    }

    notificationCallbacks.forEach((callback) => callback(notification));
  };

  const loadExistingNotifications = (notificationsRef, path) => {
    notificationsRef.once(
      'value',
      (snapshot) => {
        const items = [];

        snapshot.forEach((child) => {
          const value = child.val();

          if (!value || value.read) {
            return;
          }

          const notification = normalizeNotification(value, child.key);
          items.push(notification);
        });

        items.sort((a, b) => (b.updated_at || 0) - (a.updated_at || 0));
        state.notifications = items.slice(0, 20);
        syncUnreadCount();
      },
      createAccessDeniedHandler(path),
    );
  };

  const syncPendingFromOrders = (orders = []) => {
    const placedIds = new Set(
      orders
        .filter((order) => normalizeOrderStatus(order.status) === 'placed')
        .map((order) => String(order.id)),
    );

    state.pendingNewOrders = state.pendingNewOrders.filter((pending) => placedIds.has(pending.orderId));

    orders.forEach((order) => {
      if (normalizeOrderStatus(order.status) !== 'placed') {
        return;
      }

      registerPendingNewOrder({
        orderId: order.id,
        orderNo: order.order_no,
        placedAt: order.created_at ? new Date(order.created_at).getTime() : Date.now(),
      });
    });

    if (!state.pendingNewOrders.length) {
      stopAlertLoop();
    }
  };

  const getCountdownSeconds = (orderId, placedAt = null) => {
    const normalizedId = orderId ? String(orderId) : null;
    const pending = normalizedId
      ? state.pendingNewOrders.find((order) => order.orderId === normalizedId)
      : null;
    const expiresAt = pending?.expiresAt
      ?? ((Number(placedAt) || Date.now()) + state.orderAutoCancelMins * 60 * 1000);

    return Math.max(0, Math.ceil((expiresAt - state.alertClock) / 1000));
  };

  const getShortestPendingCountdown = () => {
    if (!state.pendingNewOrders.length) {
      return 0;
    }

    return Math.min(...state.pendingNewOrders.map((order) => getCountdownSeconds(order.orderId, order.placedAt)));
  };

  const subscribeStore = async (storeId, firebaseConfig, callbacks = {}) => {
    if (!storeId) {
      return;
    }

    unsubscribeStore();
    permissionDenied = false;
    state.realtimeUnavailable = false;

    if (callbacks.orderAutoCancelMins) {
      state.orderAutoCancelMins = Math.max(Number(callbacks.orderAutoCancelMins) || 15, 1);
    }

    if (callbacks.onOrderUpdate) {
      orderCallbacks.push(callbacks.onOrderUpdate);
    }

    if (callbacks.onNotification) {
      notificationCallbacks.push(callbacks.onNotification);
    }

    const database = await ensureAuthenticatedFirebase(firebaseConfig);

    if (!database) {
      return;
    }

    activeStoreId = storeId;
    state.connected = false;

    const notificationsPath = `pharmacy-store-notifications/${storeId}`;
    const ordersPath = `pharmacy-store-orders/${storeId}`;
    const statsPath = `pharmacy-store-stats/${storeId}`;

    const notificationsRef = database.ref(notificationsPath);
    const ordersRef = database.ref(ordersPath);
    const statsRef = database.ref(statsPath);

    warmupTimer = window.setTimeout(() => {
      if (!permissionDenied) {
        state.connected = true;
      }
    }, WARMUP_MS);

    const onNotificationAdded = notificationsRef.on(
      'child_added',
      (snapshot) => {
        if (!isReadyForLiveEvents()) {
          return;
        }

        const value = snapshot.val();

        if (!value || value.read) {
          return;
        }

        handleNotification(normalizeNotification(value, snapshot.key));
      },
      createAccessDeniedHandler(notificationsPath),
    );

    loadExistingNotifications(notificationsRef, notificationsPath);

    const onOrderChanged = ordersRef.on(
      'child_changed',
      (snapshot) => {
        if (!isReadyForLiveEvents()) {
          return;
        }

        const value = snapshot.val();

        if (!value) {
          return;
        }

        handleOrderEvent({ orderId: snapshot.key, ...value });
      },
      createAccessDeniedHandler(ordersPath),
    );

    const onOrderAdded = ordersRef.on(
      'child_added',
      (snapshot) => {
        if (!isReadyForLiveEvents()) {
          return;
        }

        const value = snapshot.val();

        if (!value) {
          return;
        }

        handleOrderEvent({ orderId: snapshot.key, ...value });
      },
      createAccessDeniedHandler(ordersPath),
    );

    const onOrderRemoved = ordersRef.on(
      'child_removed',
      (snapshot) => {
        if (!isReadyForLiveEvents()) {
          return;
        }

        handleOrderEvent({
          orderId: snapshot.key,
          event_type: 'order_cancelled',
        });
      },
      createAccessDeniedHandler(ordersPath),
    );

    const onStatsChanged = statsRef.on(
      'value',
      (snapshot) => {
        const value = snapshot.val();

        if (!value) {
          return;
        }

        state.stats.pending_orders = value.pending_orders ?? 0;
        state.stats.awaiting_rx_orders = value.awaiting_rx_orders ?? 0;
        state.stats.dispensing_orders = value.dispensing_orders ?? 0;
        callbacks.onStatsUpdate?.(state.stats);
      },
      createAccessDeniedHandler(statsPath),
    );

    listeners = [
      () => notificationsRef.off('child_added', onNotificationAdded),
      () => ordersRef.off('child_changed', onOrderChanged),
      () => ordersRef.off('child_added', onOrderAdded),
      () => ordersRef.off('child_removed', onOrderRemoved),
      () => statsRef.off('value', onStatsChanged),
    ];
  };

  const unsubscribeStore = () => {
    listeners.forEach((off) => off());
    listeners = [];
    orderCallbacks = [];
    notificationCallbacks = [];

    if (warmupTimer) {
      window.clearTimeout(warmupTimer);
      warmupTimer = null;
    }

    stopAlertLoop();

    if (expireProcessTimer) {
      window.clearTimeout(expireProcessTimer);
      expireProcessTimer = null;
    }

    state.pendingNewOrders = [];
    activeStoreId = null;
    state.connected = false;
    state.realtimeUnavailable = false;
    state.panelOpen = false;
    permissionDenied = false;
  };

  const togglePanel = () => {
    state.panelOpen = !state.panelOpen;
  };

  const closePanel = () => {
    state.panelOpen = false;
  };

  const dismissToast = () => {
    state.toast = null;
  };

  const markNotificationRead = async (notificationId) => {
    if (!notificationId) {
      return;
    }

    try {
      await axios.delete(`/pharmacy-delivery/store/notifications/${encodeURIComponent(notificationId)}`);
    } catch (error) {
      console.error('Failed to clear store notification', error);
    }

    state.notifications = state.notifications.filter((item) => item.id !== notificationId);
    syncUnreadCount();

    if (!state.notifications.length) {
      state.panelOpen = false;
    }
  };

  const clearAllNotifications = async () => {
    try {
      await axios.post('/pharmacy-delivery/store/notifications/clear');
    } catch (error) {
      console.error('Failed to clear store notifications', error);

      return false;
    }

    state.notifications = [];
    syncUnreadCount();
    state.panelOpen = false;
    dismissToast();

    return true;
  };

  const openNotification = async (notification) => {
    if (!notification) {
      return;
    }

    await markNotificationRead(notification.id);
    dismissToast();

    if (notification.url) {
      window.location.href = notification.url;
    }
  };

  return {
    state,
    subscribeStore,
    unsubscribeStore,
    dismissToast,
    togglePanel,
    closePanel,
    markNotificationRead,
    clearAllNotifications,
    openNotification,
    acknowledgeOrder,
    syncPendingFromOrders,
    getCountdownSeconds,
    getShortestPendingCountdown,
    formatCountdownSeconds,
  };
}
