<script setup>
import { onMounted, ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcStarInput from '../../../Components/ec/EcStarInput.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { shortDate } from '../../../lib/format.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String });
const { isAuthenticated, requestLogin, notify } = useEcommerceShell();

// "Rate items": delivered items still waiting for a review, and the customer's own reviews (edit within the window, delete).
const eligible = ref([]);
const mine = ref([]);
const page = ref(1);
const hasMore = ref(false);
const loading = ref(false);
const error = ref('');
const editing = ref(null);
const draft = ref({ rating: 0, title: '', body: '' });
const confirmDelete = ref(null);
const busy = ref(false);

async function load(more = false) {
  if (!isAuthenticated.value) return;
  loading.value = true;
  try {
    const [el, rv] = await Promise.all([more ? Promise.resolve(null) : ecommerceApi.get('/reviews/eligible'), ecommerceApi.get('/reviews/mine', { page: page.value })]);
    if (el) eligible.value = el.data || [];
    mine.value = more ? [...mine.value, ...rv.data] : rv.data;
    hasMore.value = Boolean(rv.meta.has_more ?? (rv.meta.current_page < rv.meta.last_page));
    error.value = '';
  } catch (e) {
    error.value = e.message;
  } finally {
    loading.value = false;
  }
}
function edit(r) { editing.value = r.id; draft.value = { rating: r.rating, title: r.title || '', body: r.body || '' }; }
async function save(r) {
  if (!draft.value.rating) return;
  busy.value = true;
  try {
    const { data } = await ecommerceApi.put(`/reviews/${r.id}`, { rating: draft.value.rating, title: draft.value.title || null, body: draft.value.body || null });
    mine.value = mine.value.map((x) => (x.id === r.id ? data : x));
    editing.value = null;
    notify('Review updated', 'success');
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    busy.value = false;
  }
}
async function remove(r) {
  busy.value = true;
  try {
    await ecommerceApi.delete(`/reviews/${r.id}`);
    confirmDelete.value = null;
    notify('Review deleted', 'success');
    page.value = 1;
    await load();
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    busy.value = false;
  }
}
watch(isAuthenticated, (v) => v && load());
onMounted(() => load());
</script>

<template>
  <EcommerceCustomerLayout title="My reviews" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders">
    <Head title="My reviews" />
    <div class="container py-3 py-lg-4" style="max-width: 760px">
      <nav class="small mb-2"><Link href="/ecommerce/orders" class="text-decoration-none"><i class="ri-arrow-left-s-line"></i> My orders</Link></nav>
      <div class="ec-page-hero"><h1 class="ec-page-hero__title">Reviews</h1></div>
      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to review your purchases."><button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button></EcEmpty>
      <div v-else-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load()">Try again</button></div>
      <div v-else-if="loading && !mine.length && !eligible.length" class="text-center text-muted py-5">Loading…</div>
      <template v-else>
        <h2 class="h6 fw-bold">Waiting for your review</h2>
        <p v-if="!eligible.length" class="text-muted small">You've reviewed everything you received.</p>
        <Link v-for="i in eligible" :key="i.item_id" :href="`/ecommerce/reviews/new/${i.item_id}`" class="ec-card ec-el"><span class="ec-el__img"><EcImage :src="i.image_url" :alt="i.name" /></span><span class="flex-grow-1"><strong class="d-block">{{ i.name }}</strong><small class="text-muted">{{ i.label }} <template v-if="i.label">· </template>Delivered {{ shortDate(i.delivered_at) }}</small></span><span class="btn btn-sm btn-primary rounded-pill">Review</span></Link>

        <h2 class="h6 fw-bold mt-4">Your reviews</h2>
        <EcEmpty v-if="!mine.length" icon="ri-chat-3-line" title="No reviews yet" message="Reviews you write will show up here." />
        <article v-for="r in mine" :key="r.id" class="ec-card p-3 mb-3">
          <template v-if="editing === r.id">
            <EcStarInput v-model="draft.rating" label="Rating" />
            <input v-model="draft.title" class="form-control my-2" maxlength="120" placeholder="Title" aria-label="Title" />
            <textarea v-model="draft.body" class="form-control mb-2" rows="3" maxlength="2000" aria-label="Review"></textarea>
            <div class="d-flex gap-2"><button type="button" class="btn btn-primary btn-sm rounded-pill" :disabled="busy || !draft.rating" @click="save(r)">Save</button><button type="button" class="btn btn-outline-secondary btn-sm rounded-pill" @click="editing = null">Cancel</button></div>
          </template>
          <template v-else>
            <div class="d-flex justify-content-between gap-2"><Link :href="`/ecommerce/p/${r.product_id}`" class="fw-bold text-decoration-none">{{ r.product_name }}</Link><span class="small text-muted">{{ shortDate(r.created_at) }}<span v-if="r.edited"> · edited</span></span></div>
            <div class="text-warning" :aria-label="`${r.rating} of 5 stars`"><i v-for="n in 5" :key="n" :class="n <= r.rating ? 'ri-star-fill' : 'ri-star-line'"></i></div>
            <div v-if="r.title" class="fw-semibold">{{ r.title }}</div>
            <p v-if="r.body" class="mb-1">{{ r.body }}</p>
            <div v-if="r.photos?.length" class="d-flex gap-2 flex-wrap my-2"><a v-for="(p, i) in r.photos" :key="i" :href="p" target="_blank" rel="noopener" class="ec-el__img"><EcImage :src="p" alt="Review photo" /></a></div>
            <div v-if="r.status === 'flagged'" class="small text-warning-emphasis">Under review before it is shown</div>
            <div v-else-if="r.status === 'hidden'" class="small text-danger">Hidden by our team</div>
            <div v-if="r.reply" class="ec-reply"><strong>Seller reply</strong><div>{{ r.reply.body }}</div></div>
            <div class="d-flex gap-2 mt-2">
              <button v-if="r.can_edit" type="button" class="btn btn-sm btn-outline-primary rounded-pill" @click="edit(r)">Edit</button>
              <button v-if="confirmDelete !== r.id" type="button" class="btn btn-sm btn-outline-danger rounded-pill" @click="confirmDelete = r.id">Delete</button>
              <span v-else class="d-inline-flex gap-2 align-items-center"><span class="small fw-semibold">Delete this review?</span><button type="button" class="btn btn-sm btn-danger rounded-pill" :disabled="busy" @click="remove(r)">Yes, delete</button><button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" @click="confirmDelete = null">Keep</button></span>
            </div>
          </template>
        </article>
        <div v-if="hasMore" class="text-center py-3"><button type="button" class="btn btn-outline-primary rounded-pill px-4" :disabled="loading" @click="page++; load(true)">Load more</button></div>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-el { display: flex; align-items: center; gap: 0.8rem; padding: 0.8rem 1rem; margin-bottom: 0.7rem; color: var(--ec-text); text-decoration: none; }
.ec-el__img { display: block; flex: 0 0 56px; width: 56px; height: 56px; border-radius: 10px; overflow: hidden; }
.ec-reply { background: var(--ec-primary-soft); border-radius: var(--ec-radius-sm); padding: 0.55rem 0.8rem; font-size: 0.9rem; margin-top: 0.4rem; }
</style>
