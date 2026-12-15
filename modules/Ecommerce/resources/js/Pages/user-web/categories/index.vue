<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcListing from '../../../Components/ec/EcListing.vue';
import EcImage from '../../../Components/ec/EcImage.vue';
import EcEmpty from '../../../Components/ec/EcEmpty.vue';
import EcSkeleton from '../../../Components/ec/EcSkeleton.vue';
import { ecommerceApi } from '../../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../../composables/useEcommerceShell.js';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object });
const { hasLocation } = useEcommerceShell();

const tree = ref([]);
const loading = ref(false);
const error = ref('');
const topId = ref(null);
const subId = ref(null);

const top = computed(() => tree.value.find((c) => c.id === topId.value) || null);
const children = computed(() => top.value?.children || []);
// Products shown: the chosen sub-category, else the whole top category.
const fixed = computed(() => (topId.value ? { category_id: subId.value || topId.value } : {}));

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const { data } = await ecommerceApi.get('/filters');
    tree.value = (data?.categories || []).filter((c) => c.product_count > 0 || (c.children || []).length);
    const wanted = Number(new URLSearchParams(window.location.search).get('c'));
    topId.value = tree.value.find((c) => c.id === wanted)?.id ?? tree.value[0]?.id ?? null;
  } catch (e) {
    error.value = e.message;
  } finally {
    loading.value = false;
  }
}

function pickTop(id) {
  topId.value = id;
  subId.value = null;
}

watch(topId, (id) => {
  if (id) window.history.replaceState(window.history.state, '', `${window.location.pathname}?c=${id}`);
});
watch(hasLocation, (has) => has && !tree.value.length && load());
onMounted(() => hasLocation.value && load());
</script>

<template>
  <EcommerceCustomerLayout title="Categories" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="categories" require-location>
    <Head title="Categories" />
    <div class="container py-3 py-lg-4">
      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm">{{ error }} <button type="button" class="btn btn-sm btn-outline-primary ms-2" @click="load">Try again</button></div>
      <EcSkeleton v-else-if="loading && !tree.length" :count="8" />
      <EcEmpty v-else-if="!tree.length" title="No categories yet" message="Sellers near you haven't listed anything. Check back soon." />

      <div v-else class="ec-cat">
        <nav class="ec-cat__rail" aria-label="Categories">
          <button v-for="c in tree" :key="c.id" type="button" class="ec-cat__rail-item" :class="{ 'is-on': c.id === topId }" :aria-current="c.id === topId" @click="pickTop(c.id)">
            <span class="ec-cat__rail-img"><EcImage :src="c.image_url" :alt="c.name" /></span>
            <span>{{ c.name }}</span>
          </button>
        </nav>
        <div class="ec-cat__main">
          <div v-if="children.length" class="ec-cat__subs">
            <button type="button" class="ec-cat__sub" :class="{ 'is-on': !subId }" @click="subId = null"><span class="ec-cat__sub-img"><EcImage :src="top?.image_url" :alt="top?.name" /></span><span>All</span></button>
            <button v-for="c in children" :key="c.id" type="button" class="ec-cat__sub" :class="{ 'is-on': subId === c.id }" @click="subId = c.id"><span class="ec-cat__sub-img"><EcImage :src="c.image_url" :alt="c.name" /></span><span>{{ c.name }}</span></button>
          </div>
          <EcListing :fixed="fixed" :sync-url="false" :show-category-filter="false" />
        </div>
      </div>
    </div>
  </EcommerceCustomerLayout>
</template>

<style scoped>
.ec-cat { display: grid; grid-template-columns: 92px minmax(0, 1fr); gap: 1rem; align-items: start; }
@media (min-width: 768px) { .ec-cat { grid-template-columns: 200px minmax(0, 1fr); } }
.ec-cat__rail { display: flex; flex-direction: column; gap: 0.35rem; position: sticky; top: calc(var(--sf-header-h, 64px) + 52px); max-height: calc(100vh - 140px); overflow-y: auto; }
.ec-cat__rail-item { display: flex; flex-direction: column; align-items: center; gap: 0.3rem; text-align: center; padding: 0.55rem 0.3rem; border: 0; border-inline-start: 3px solid transparent; background: none; font-size: 0.74rem; font-weight: 600; cursor: pointer; border-radius: 0 var(--ec-radius-sm) var(--ec-radius-sm) 0; }
.ec-cat__rail-item.is-on { background: var(--ec-primary-soft); border-inline-start-color: var(--ec-primary); color: var(--ec-primary); }
.ec-cat__rail-img { width: 44px; height: 44px; border-radius: 50%; overflow: hidden; display: block; }
@media (min-width: 768px) { .ec-cat__rail-item { flex-direction: row; font-size: 0.9rem; text-align: start; padding: 0.55rem 0.75rem; } }
.ec-cat__subs { display: flex; gap: 0.9rem; overflow-x: auto; padding-bottom: 0.75rem; margin-bottom: 0.5rem; }
.ec-cat__sub { flex: 0 0 76px; display: flex; flex-direction: column; align-items: center; gap: 0.3rem; border: 0; background: none; font-size: 0.74rem; font-weight: 600; text-align: center; cursor: pointer; }
.ec-cat__sub-img { width: 60px; height: 60px; border-radius: 50%; overflow: hidden; border: 2px solid transparent; display: block; }
.ec-cat__sub.is-on .ec-cat__sub-img { border-color: var(--ec-primary); }
.ec-cat__sub.is-on { color: var(--ec-primary); }
</style>
