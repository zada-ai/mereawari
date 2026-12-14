<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import { loadGoogleMaps } from '@/Components/googleMapsLoader.js';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { arrivalDate } from '../../../lib/format.js';
import { decodePolyline } from '../../../lib/polyline.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String, orderId: String, subOrderId: Number });
const { isAuthenticated, requestLogin } = useEcommerceShell();

// Where one package is. The page re-asks the API every `poll_seconds` (it names its own pace). The courier's live dot comes
// from Firebase in the app, which a browser without a Firebase login cannot read, so here the map shows the seller, the
// destination and the road route, and the panel says who is bringing it and when it should arrive.
const track = ref(null);
const status = ref('loading'); // loading | ready | error | notfound
const error = ref('');
const mapEl = ref(null);
const mapFailed = ref(false);
let map = null;
let overlays = [];
let timer = null;
let alive = true;

const STATES = {
  preparing: ['ri-store-2-line', 'The seller is preparing your package'],
  finding_courier: ['ri-search-eye-line', 'Finding a courier for your package'],
  to_seller: ['ri-riding-line', 'A courier is on the way to the seller'],
  to_customer: ['ri-truck-line', 'Your package is on its way to you'],
  delivered: ['ri-checkbox-circle-line', 'Delivered'],
  not_trackable: ['ri-information-line', 'This package is not being delivered'],
};
const info = computed(() => STATES[track.value?.state] || STATES.not_trackable);
const hasPoints = computed(() => track.value && (track.value.seller?.lat != null || track.value.destination?.lat != null));

async function load() {
  if (!isAuthenticated.value || !alive) return;
  try {
    track.value = (await ecommerceApi.get(`/orders/${props.orderId}/sub-orders/${props.subOrderId}/tracking`)).data;
    status.value = 'ready';
    await nextTick();
    draw();
  } catch (e) {
    if (status.value === 'ready') return;
    error.value = e.message;
    status.value = e.status === 404 ? 'notfound' : 'error';
  } finally {
    if (alive && track.value?.state !== 'delivered') {
      clearTimeout(timer);
      timer = setTimeout(load, Math.max(5, Number(track.value?.poll_seconds || 30)) * 1000);
    }
  }
}

async function draw() {
  if (!props.googleMapKey || !hasPoints.value || !mapEl.value || mapFailed.value) return;
  try {
    // A wrong or placeholder key still loads the script and then paints a blank grey box; Google reports that here.
    window.gm_authFailure = () => { mapFailed.value = true; map = null; };
    const google = await loadGoogleMaps(props.googleMapKey);
    const t = track.value;
    const pts = [];
    if (!map) map = new google.maps.Map(mapEl.value, { zoom: 13, center: { lat: t.seller.lat ?? t.destination.lat, lng: t.seller.lng ?? t.destination.lng }, disableDefaultUI: true, zoomControl: true });
    overlays.forEach((o) => o.setMap(null));
    overlays = [];
    const mark = (p, label, title) => {
      if (p?.lat == null) return;
      pts.push(p);
      overlays.push(new google.maps.Marker({ map, position: { lat: p.lat, lng: p.lng }, label, title }));
    };
    mark(t.seller, 'S', t.seller?.name || 'Seller');
    mark(t.destination, 'H', 'Your address');
    const path = t.route?.polyline ? decodePolyline(t.route.polyline) : (pts.length === 2 ? pts.map((p) => ({ lat: p.lat, lng: p.lng })) : []);
    if (path.length > 1) overlays.push(new google.maps.Polyline({ map, path, strokeColor: '#5038ed', strokeWeight: 4, strokeOpacity: t.route ? 0.9 : 0.5 }));
    const bounds = new google.maps.LatLngBounds();
    [...pts, ...path].forEach((p) => bounds.extend({ lat: p.lat, lng: p.lng }));
    if (pts.length) map.fitBounds(bounds, 48);
  } catch {
    mapFailed.value = true;
  }
}

watch(isAuthenticated, (v) => v && load());
onMounted(load);
onBeforeUnmount(() => { alive = false; clearTimeout(timer); overlays.forEach((o) => o.setMap(null)); });
</script>

<template>
  <EcommerceCustomerLayout title="Track package" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders">
    <Head title="Track package" />
    <div class="container py-3 py-lg-4" style="max-width: 900px">
      <nav class="small mb-2"><Link :href="`/ecommerce/orders/${orderId}`" class="text-decoration-none"><i class="ri-arrow-left-s-line"></i> Order details</Link></nav>

      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to track your package.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <div v-else-if="status === 'loading'" class="text-center text-muted py-5">Finding your package…</div>
      <EcEmpty v-else-if="status === 'notfound'" icon="ri-file-search-line" title="Package not found" message="We couldn't find this package on your account.">
        <Link href="/ecommerce/orders" class="btn btn-primary rounded-pill px-4">My orders</Link>
      </EcEmpty>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>

      <template v-else-if="track">
        <div v-if="googleMapKey && hasPoints && !mapFailed" ref="mapEl" class="ec-map" role="img" aria-label="Map with the seller, your address and the delivery route"></div>
        <div v-else-if="hasPoints" class="ec-card p-3 mb-3 small text-muted">The map isn't available right now. The details below still update on their own.</div>

        <section class="ec-card ec-trk">
          <div class="d-flex align-items-center gap-3">
            <i :class="info[0]" class="ec-trk__icon"></i>
            <div class="flex-grow-1"><h1 class="h5 fw-bold mb-0">{{ info[1] }}</h1><div class="small text-muted">{{ track.status_label }} · {{ track.seller?.name }}</div></div>
          </div>
          <dl class="ec-trk__facts">
            <template v-if="track.estimated_delivery_at && track.state !== 'delivered'"><dt>Arriving by</dt><dd>{{ arrivalDate(track.estimated_delivery_at) }}<span v-if="track.running_late" class="text-danger"> · running late</span></dd></template>
            <template v-if="track.route && track.state !== 'delivered'"><dt>Distance left</dt><dd>{{ (track.route.distance_m / 1000).toFixed(1) }} km · about {{ Math.max(1, Math.round(track.route.duration_s / 60)) }} min</dd></template>
            <template v-if="track.courier"><dt>Courier</dt><dd>{{ track.courier.first_name || 'On the way' }}</dd></template>
            <template v-if="track.destination?.address"><dt>Delivering to</dt><dd>{{ track.destination.address }}</dd></template>
          </dl>
          <div v-if="track.delivery_code" class="ec-code"><span>Delivery code</span><strong>{{ track.delivery_code }}</strong><small>Give this code to the courier when your order arrives</small></div>
          <p v-if="track.trackable" class="small text-muted mt-3 mb-0">Updates automatically every {{ track.poll_seconds }} seconds.</p>
        </section>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-map { height: 320px; border-radius: var(--ec-radius-lg); overflow: hidden; margin-bottom: 1rem; background: var(--ec-primary-soft); }
.ec-trk { padding: 1.1rem 1.2rem; }
.ec-trk__icon { font-size: 2.2rem; color: var(--ec-primary); }
.ec-trk__facts { display: grid; grid-template-columns: auto 1fr; gap: 0.35rem 1rem; margin: 1rem 0 0; }
.ec-trk__facts dt { color: var(--ec-text-muted); font-weight: 500; }
.ec-trk__facts dd { margin: 0; }
.ec-code { background: var(--ec-primary-soft); border-radius: var(--ec-radius-sm); padding: 0.6rem 0.9rem; display: grid; margin-top: 1rem; }
.ec-code strong { font-size: 1.5rem; letter-spacing: 6px; color: var(--ec-primary-dark); }
</style>
