<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcStatusChip from '../../../Components/ec/EcStatusChip.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money, shortDate } from '../../../lib/format.js';
import { buyAgain, copyText, isTrackable } from '../../../lib/orderActions.js';
import { usePolling } from '../../../composables/usePolling.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String });
const shell = useEcommerceShell();
const { isAuthenticated, requestLogin, refreshOrdersInProgress } = shell;

const orders = ref([]);
const total = ref(0);
const totalAll = ref(0);
const page = ref(1);
const hasMore = ref(false);
const loading = ref(false);
const error = ref('');
const q = ref('');
const statuses = ref([]);
const period = ref('');
let stale = 0;
let debounce = null;

const STATUS_FILTERS = [
  { key: 'on_the_way', label: 'On the way' },
  { key: 'delivered', label: 'Delivered' },
  { key: 'cancelled', label: 'Cancelled' },
  { key: 'returned', label: 'Returned' },
];
const year = new Date().getFullYear();
const PERIODS = [
  { key: '', label: 'Any time' },
  { key: 'last_30_days', label: 'Last 30 days' },
  { key: `year:${year}`, label: String(year) },
  { key: `year:${year - 1}`, label: String(year - 1) },
  { key: `older:${year - 1}`, label: `Older than ${year - 1}` },
];
const filtered = computed(() => Boolean(q.value.trim() || statuses.value.length || period.value));

const params = () => {
  const p = { page: page.value };
  if (q.value.trim()) p.q = q.value.trim();
  if (statuses.value.length) p['status[]'] = statuses.value;
  if (period.value) p['period[]'] = [period.value];

  return p;
};

async function load(more = false, silent = false) {
  if (!isAuthenticated.value) return;
  const mine = ++stale;
  if (!silent) loading.value = true;
  try {
    const { data, meta } = await ecommerceApi.get('/orders', params());
    if (mine !== stale) return;
    orders.value = more ? [...orders.value, ...data] : data;
    total.value = Number(meta.total || 0);
    totalAll.value = Number(meta.total_all ?? meta.total ?? 0);
    hasMore.value = Boolean(meta.has_more ?? (meta.current_page < meta.last_page));
    error.value = '';
  } catch (e) {
    if (mine !== stale || silent) return;
    error.value = e.message;
  } finally {
    if (mine === stale) loading.value = false;
  }
}

function refilter() { page.value = 1; load(); }
function toggleStatus(key) {
  statuses.value = statuses.value.includes(key) ? statuses.value.filter((k) => k !== key) : [...statuses.value, key];
  refilter();
}
function clearFilters() { q.value = ''; statuses.value = []; period.value = ''; refilter(); }
watch(q, () => { clearTimeout(debounce); debounce = setTimeout(refilter, 350); });

const itemsOf = (o) => o.sub_orders.flatMap((s) => s.items || []);
const trackTarget = (o) => o.sub_orders.find(isTrackable);
const refundLabel = (o) => {
  const subs = o.sub_orders.map((s) => s.refund).filter(Boolean);
  if (!subs.length) return '';

  return subs.some((r) => r.status === 'requested') ? 'Refund pending' : subs.every((r) => r.status === 'declined') ? '' : 'Refunded';
};

// New status on the server shows up here without a reload (the app does this through its Firebase feed).
usePolling(() => { if (page.value === 1 && isAuthenticated.value) { load(false, true); refreshOrdersInProgress().catch(() => {}); } }, 20);
watch(isAuthenticated, (v) => v && load());
onMounted(() => load());
</script>

<template>
  <EcommerceCustomerLayout title="My orders" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders">
    <Head title="My orders" />
    <div class="container py-3 py-lg-4" style="max-width: 900px">
      <div class="ec-page-hero d-flex align-items-center justify-content-between flex-wrap gap-2">
        <h1 class="ec-page-hero__title mb-0">My orders <small v-if="totalAll" class="text-muted fs-6">({{ totalAll }} total purchases)</small></h1>
        <span class="d-flex gap-2"><Link href="/ecommerce/returns" class="btn btn-outline-primary rounded-pill btn-sm">My returns</Link><Link href="/ecommerce/reviews" class="btn btn-outline-primary rounded-pill btn-sm">My reviews</Link></span>
      </div>

      <EcEmpty v-if="!isAuthenticated" icon="ri-file-list-3-line" title="Sign in to see your orders" message="Your orders, tracking and returns are on your account.">
        <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button>
      </EcEmpty>
      <template v-else>
        <div class="ec-filters">
          <div class="position-relative"><i class="ri-search-line ec-filters__icon"></i><input v-model="q" type="search" class="form-control ec-filters__input" placeholder="Search by order number, product or seller" aria-label="Search orders" /></div>
          <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
            <button v-for="f in STATUS_FILTERS" :key="f.key" type="button" class="btn btn-sm rounded-pill" :class="statuses.includes(f.key) ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="statuses.includes(f.key)" @click="toggleStatus(f.key)">{{ f.label }}</button>
            <select v-model="period" class="form-select form-select-sm w-auto rounded-pill" aria-label="Period" @change="refilter"><option v-for="p in PERIODS" :key="p.key" :value="p.key">{{ p.label }}</option></select>
            <button v-if="filtered" type="button" class="btn btn-sm btn-link text-decoration-none" @click="clearFilters">Clear filters</button>
          </div>
        </div>

        <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button></div>
        <div v-else-if="loading && !orders.length" class="text-center text-muted py-5">Loading your orders…</div>
        <EcEmpty v-else-if="!orders.length" icon="ri-file-list-3-line" :title="filtered ? 'No orders match' : 'No orders yet'" :message="filtered ? 'Try different filters.' : 'When you place an order it will show up here.'">
          <button v-if="filtered" type="button" class="btn btn-primary rounded-pill px-4" @click="clearFilters">Clear filters</button>
          <Link v-else href="/ecommerce" class="btn btn-primary rounded-pill px-4">Start shopping</Link>
        </EcEmpty>

        <template v-else>
          <p class="small text-muted">{{ total }} {{ total === 1 ? 'order' : 'orders' }}</p>
          <article v-for="o in orders" :key="o.id" class="ec-card ec-ord">
            <header class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
              <div>
                <Link :href="`/ecommerce/orders/${o.id}`" class="ec-ord__no">{{ o.order_no }}</Link>
                <button type="button" class="btn btn-sm btn-link p-0 ms-1 text-muted" :aria-label="`Copy order ID ${o.order_no}`" @click="copyText(shell, o.order_no)"><i class="ri-file-copy-line"></i></button>
                <div class="small text-muted">Placed {{ shortDate(o.placed_at) }} · {{ o.sub_orders.length }} {{ o.sub_orders.length === 1 ? 'seller' : 'sellers' }}</div>
              </div>
              <div class="text-end"><EcStatusChip :status="o.status" :label="o.status_label" /><div v-if="refundLabel(o)" class="small text-success fw-semibold mt-1">{{ refundLabel(o) }}</div></div>
            </header>
            <Link :href="`/ecommerce/orders/${o.id}`" class="ec-ord__thumbs" :aria-label="`Open order ${o.order_no}`">
              <span v-for="it in itemsOf(o).slice(0, 5)" :key="it.id" class="ec-ord__thumb"><EcImage :src="it.image_url" :alt="it.name" /></span>
              <span v-if="itemsOf(o).length > 5" class="ec-ord__more">+{{ itemsOf(o).length - 5 }}</span>
              <span class="ms-auto text-end"><span class="small text-muted d-block">Total</span><strong>{{ money(o.grand_total, currency || '₹') }}</strong></span>
            </Link>
            <footer class="d-flex flex-wrap gap-2 mt-2">
              <Link v-if="o.payment_due" :href="`/ecommerce/orders/${o.id}/pay`" class="btn btn-sm btn-primary rounded-pill">Pay now</Link>
              <Link v-if="trackTarget(o)" :href="`/ecommerce/orders/${o.id}/packages/${trackTarget(o).id}/track`" class="btn btn-sm btn-primary rounded-pill">Track order</Link>
              <Link :href="`/ecommerce/orders/${o.id}`" class="btn btn-sm btn-outline-primary rounded-pill">View details</Link>
              <button v-if="o.status !== 'awaiting_payment'" type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="buyAgain(shell, o.id)">Buy again</button>
            </footer>
          </article>
          <div v-if="hasMore" class="text-center py-3"><button type="button" class="btn btn-outline-primary rounded-pill px-4" :disabled="loading" @click="page++; load(true)">Load more</button></div>
        </template>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-filters { margin-bottom: 1rem; }
.ec-filters__input { padding-inline-start: 2.75rem; }
.ec-filters__icon { position: absolute; inset-inline-start: 1rem; top: 50%; transform: translateY(-50%); color: var(--ec-text-muted); }
.ec-ord { padding: 1rem 1.1rem; margin-bottom: 0.9rem; }
.ec-ord__no { font-weight: 800; color: var(--ec-text); text-decoration: none; }
.ec-ord__thumbs { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.8rem; color: var(--ec-text); text-decoration: none; }
.ec-ord__thumb { width: 54px; height: 54px; border-radius: 10px; overflow: hidden; flex: 0 0 54px; }
.ec-ord__more { color: var(--ec-text-muted); font-weight: 700; }
</style>
