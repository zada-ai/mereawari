<script setup>
import { onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcStatusChip from '../../../Components/ec/EcStatusChip.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { money, shortDate } from '../../../lib/format.js';
import { usePolling } from '../../../composables/usePolling.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String });
const { isAuthenticated, requestLogin } = useEcommerceShell();
const rows = ref([]);
const page = ref(1);
const hasMore = ref(false);
const loading = ref(false);
const error = ref('');

async function load(more = false, silent = false) {
  if (!isAuthenticated.value) return;
  if (!silent) loading.value = true;
  try {
    const { data, meta } = await ecommerceApi.get('/returns', { page: page.value });
    rows.value = more ? [...rows.value, ...data] : data;
    hasMore.value = Boolean(meta.has_more ?? (meta.current_page < meta.last_page));
    error.value = '';
  } catch (e) {
    if (!silent) error.value = e.message;
  } finally {
    loading.value = false;
  }
}
usePolling(() => { if (page.value === 1) load(false, true); }, 30);
watch(isAuthenticated, (v) => v && load());
onMounted(() => load());
</script>

<template>
  <EcommerceCustomerLayout title="My returns" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders">
    <Head title="My returns" />
    <div class="container py-3 py-lg-4" style="max-width: 760px">
      <nav class="small mb-2"><Link href="/ecommerce/orders" class="text-decoration-none"><i class="ri-arrow-left-s-line"></i> My orders</Link></nav>
      <div class="ec-page-hero"><h1 class="ec-page-hero__title">My returns</h1></div>
      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to see your returns."><button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button></EcEmpty>
      <div v-else-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button></div>
      <div v-else-if="loading && !rows.length" class="text-center text-muted py-5">Loading…</div>
      <EcEmpty v-else-if="!rows.length" icon="ri-arrow-go-back-line" title="No returns" message="Returns you request from delivered orders will show up here."><Link href="/ecommerce/orders" class="btn btn-primary rounded-pill px-4">My orders</Link></EcEmpty>
      <template v-else>
        <Link v-for="r in rows" :key="r.id" :href="`/ecommerce/returns/${r.id}`" class="ec-card ec-rr">
          <div class="d-flex justify-content-between gap-2"><div><strong>{{ r.return_no }}</strong><div class="small text-muted">Package {{ r.sub_order_no }} · {{ shortDate(r.created_at) }}</div></div><EcStatusChip :status="r.status" :label="r.status_label" /></div>
          <div class="d-flex align-items-center gap-2 mt-2"><span v-for="l in r.items.slice(0, 4)" :key="l.item_id" class="ec-rr__img"><EcImage :src="l.image_url" :alt="l.name" /></span><span class="ms-auto text-end"><span class="small text-muted d-block">Refund</span><strong>{{ money(r.refund.total, currency || '₹') }}</strong></span></div>
        </Link>
        <div v-if="hasMore" class="text-center py-3"><button type="button" class="btn btn-outline-primary rounded-pill px-4" :disabled="loading" @click="page++; load(true)">Load more</button></div>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-rr { display: block; padding: 1rem 1.1rem; margin-bottom: 0.8rem; color: var(--ec-text); text-decoration: none; }
.ec-rr__img { width: 48px; height: 48px; border-radius: 10px; overflow: hidden; }
</style>
