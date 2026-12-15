<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcStarInput from '../../../Components/ec/EcStarInput.vue';
import EcPhotoPicker from '../../../Components/ec/EcPhotoPicker.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, currency: String, itemId: Number });
const { isAuthenticated, requestLogin, notify } = useEcommerceShell();

// Review one delivered item. Only items the server lists as reviewable are offered; one review per item.
const item = ref(null);
const status = ref('loading'); // loading | ready | error | gone
const error = ref('');
const rating = ref(0);
const title = ref('');
const body = ref('');
const photos = ref([]);
const sending = ref(false);
const formError = ref('');
const LABELS = ['', 'Poor', 'Fair', 'Good', 'Very good', 'Excellent'];
const hint = computed(() => LABELS[rating.value]);

async function load() {
  if (!isAuthenticated.value) return;
  try {
    const { data } = await ecommerceApi.get('/reviews/eligible');
    item.value = (data || []).find((i) => i.item_id === props.itemId) || null;
    status.value = item.value ? 'ready' : 'gone';
  } catch (e) {
    error.value = e.message;
    status.value = 'error';
  }
}

async function submit() {
  formError.value = '';
  if (!rating.value) { formError.value = 'Choose a star rating.'; return; }
  sending.value = true;
  const form = new FormData();
  form.append('rating', rating.value);
  if (title.value.trim()) form.append('title', title.value.trim());
  if (body.value.trim()) form.append('body', body.value.trim());
  photos.value.forEach((f) => form.append('photos[]', f, f.name));
  try {
    await ecommerceApi.post(`/order-items/${props.itemId}/review`, form);
    notify('Thanks for your review', 'success');
    router.visit('/ecommerce/reviews');
  } catch (e) {
    formError.value = e.message;
    sending.value = false;
  }
}
watch(isAuthenticated, (v) => v && load());
onMounted(load);
</script>

<template>
  <EcommerceCustomerLayout title="Write a review" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="orders" focused>
    <Head title="Write a review" />
    <div class="container py-3 py-lg-4" style="max-width: 640px">
      <nav class="small mb-2"><Link href="/ecommerce/reviews" class="text-decoration-none"><i class="ri-arrow-left-s-line"></i> My reviews</Link></nav>
      <div class="ec-page-hero"><h1 class="ec-page-hero__title">Write a review</h1></div>
      <EcEmpty v-if="!isAuthenticated" icon="ri-lock-line" title="Sign in required" message="Sign in to review your purchases."><button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLogin">Sign in</button></EcEmpty>
      <div v-else-if="status === 'loading'" class="text-center text-muted py-5">Loading…</div>
      <div v-else-if="status === 'error'" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>
      <EcEmpty v-else-if="status === 'gone'" icon="ri-chat-check-line" title="Nothing to review here" message="This item has already been reviewed, or it hasn't been delivered yet."><Link href="/ecommerce/reviews" class="btn btn-primary rounded-pill px-4">My reviews</Link></EcEmpty>
      <template v-else-if="item">
        <section class="ec-card p-3 mb-3 d-flex gap-3 align-items-center"><span class="ec-img"><EcImage :src="item.image_url" :alt="item.name" /></span><div><strong>{{ item.name }}</strong><div class="small text-muted">{{ item.label }}</div></div></section>
        <section class="ec-card p-3">
          <div class="text-center mb-3"><EcStarInput v-model="rating" label="Rating" /><div class="small text-muted" style="min-height: 1.2em">{{ hint }}</div></div>
          <input v-model="title" type="text" class="form-control mb-2" maxlength="120" placeholder="Title (optional)" aria-label="Title" />
          <textarea v-model="body" class="form-control mb-3" rows="4" maxlength="2000" placeholder="What did you like or dislike? (optional)" aria-label="Review"></textarea>
          <div class="small fw-semibold mb-1">Photos <span class="text-muted">(optional, up to 3)</span></div>
          <EcPhotoPicker v-model="photos" :max="3" />
          <div v-if="formError" class="alert alert-danger mt-3 mb-0" role="alert">{{ formError }}</div>
          <button type="button" class="btn btn-primary btn-lg rounded-pill w-100 mt-3" :disabled="sending" @click="submit">{{ sending ? 'Sending…' : 'Submit review' }}</button>
        </section>
      </template>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-img { flex: 0 0 64px; width: 64px; height: 64px; border-radius: 12px; overflow: hidden; }
</style>
