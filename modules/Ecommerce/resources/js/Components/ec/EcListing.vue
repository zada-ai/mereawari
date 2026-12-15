<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import EcProductGrid from './EcProductGrid.vue';
import EcSkeleton from './EcSkeleton.vue';
import EcEmpty from './EcEmpty.vue';
import { ecommerceApi } from '../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../composables/useEcommerceShell.js';

/**
 * Filterable product list shared by the products/search page, the category pages and the seller page.
 * `fixed` pins parameters the visitor cannot change here (a seller, a category). Everything else lives in the URL
 * (q, category_id, brand_id, min_price, max_price, in_stock, on_sale, sort) so a filtered list can be shared.
 */
const props = defineProps({
  fixed: { type: Object, default: () => ({}) },
  syncUrl: { type: Boolean, default: true },
  showCategoryFilter: { type: Boolean, default: true },
  emptyTitle: { type: String, default: 'No products found' },
});

const SORTS = [
  { value: 'relevance', label: 'Relevance' },
  { value: 'newest', label: 'Newest' },
  { value: 'price_asc', label: 'Price: low to high' },
  { value: 'price_desc', label: 'Price: high to low' },
  { value: 'discount', label: 'Discount' },
];

const { hasLocation, requestLocation } = useEcommerceShell();

const query = reactive({ q: '', category_id: '', brand_id: '', min_price: '', max_price: '', in_stock: false, on_sale: false, sort: 'relevance' });
const draft = reactive({ ...query });
const items = ref([]);
const page = ref(1);
const hasMore = ref(false);
const total = ref(0);
const loading = ref(false);
const error = ref('');
const serviceable = ref(true);
const filterOptions = ref(null);
const showFilters = ref(false);
const sentinel = ref(null);
let seq = 0;
let observer = null;

const flatCategories = computed(() => {
  const out = [];
  const walk = (nodes, depth) => (nodes || []).forEach((c) => {
    out.push({ id: c.id, name: `${'— '.repeat(depth)}${c.name}` });
    walk(c.children, depth + 1);
  });
  walk(filterOptions.value?.categories, 0);

  return out;
});

const activeChips = computed(() => {
  const chips = [];
  if (query.q) chips.push({ key: 'q', label: `"${query.q}"` });
  if (props.showCategoryFilter && query.category_id) chips.push({ key: 'category_id', label: flatCategories.value.find((c) => String(c.id) === String(query.category_id))?.name.replace(/^[— ]+/, '') || 'Category' });
  if (query.brand_id) chips.push({ key: 'brand_id', label: (filterOptions.value?.brands || []).find((b) => String(b.id) === String(query.brand_id))?.name || 'Brand' });
  if (query.min_price !== '' || query.max_price !== '') chips.push({ key: 'price', label: `Price ${query.min_price || 0} – ${query.max_price || 'any'}` });
  if (query.in_stock) chips.push({ key: 'in_stock', label: 'In stock' });
  if (query.on_sale) chips.push({ key: 'on_sale', label: 'On sale' });

  return chips;
});

function readUrl() {
  const p = new URLSearchParams(window.location.search);
  query.q = p.get('q') || '';
  query.category_id = p.get('category_id') || '';
  query.brand_id = p.get('brand_id') || '';
  query.min_price = p.get('min_price') || '';
  query.max_price = p.get('max_price') || '';
  query.in_stock = p.get('in_stock') === '1';
  query.on_sale = p.get('on_sale') === '1';
  query.sort = SORTS.some((s) => s.value === p.get('sort')) ? p.get('sort') : query.q ? 'relevance' : 'newest';
}

function params() {
  const out = { ...props.fixed };
  if (query.q.trim()) out.q = query.q.trim();
  if (query.category_id && !out.category_id) out.category_id = query.category_id;
  if (query.brand_id) out.brand_id = query.brand_id;
  if (query.min_price !== '') out.min_price = query.min_price;
  if (query.max_price !== '') out.max_price = query.max_price;
  if (query.in_stock) out.in_stock = 1;
  if (query.on_sale) out.on_sale = 1;
  if (query.sort && query.sort !== 'relevance') out.sort = query.sort;

  return out;
}

function writeUrl() {
  if (!props.syncUrl) return;
  const own = { ...params() };
  Object.keys(props.fixed).forEach((k) => delete own[k]);
  const qs = new URLSearchParams(own).toString();
  window.history.replaceState(window.history.state, '', `${window.location.pathname}${qs ? `?${qs}` : ''}`);
}

async function load(reset = true) {
  const mine = ++seq;
  if (reset) {
    page.value = 1;
    items.value = [];
  }
  loading.value = true;
  error.value = '';
  try {
    const { data, meta } = await ecommerceApi.get('/products', { ...params(), page: page.value, per_page: 20 });
    if (mine !== seq) return; // an older answer arriving late must not replace a newer one
    items.value = reset ? data || [] : [...items.value, ...(data || [])];
    hasMore.value = Boolean(meta.has_more);
    total.value = Number(meta.total || items.value.length);
    serviceable.value = meta.serviceable !== false;
  } catch (e) {
    if (mine === seq) error.value = e.message;
  } finally {
    if (mine === seq) loading.value = false;
  }
}

async function loadMore() {
  if (loading.value || !hasMore.value) return;
  page.value += 1;
  await load(false);
}

function apply() {
  Object.assign(query, draft);
  showFilters.value = false;
  writeUrl();
  load();
}

function clearChip(key) {
  if (key === 'price') {
    query.min_price = '';
    query.max_price = '';
  } else if (typeof query[key] === 'boolean') {
    query[key] = false;
  } else {
    query[key] = '';
  }
  Object.assign(draft, query);
  writeUrl();
  load();
}

function clearAll() {
  Object.assign(query, { q: '', category_id: '', brand_id: '', min_price: '', max_price: '', in_stock: false, on_sale: false, sort: 'relevance' });
  Object.assign(draft, query);
  writeUrl();
  load();
}

function setSort(value) {
  query.sort = value;
  draft.sort = value;
  writeUrl();
  load();
}

async function loadFilters() {
  try {
    const { data } = await ecommerceApi.get('/filters');
    filterOptions.value = data;
  } catch {
    filterOptions.value = null;
  }
}

watch(() => props.fixed, () => load(), { deep: true });

onMounted(async () => {
  if (props.syncUrl) readUrl();
  Object.assign(draft, query);
  loadFilters();
  if (hasLocation.value) load();
  observer = new IntersectionObserver((entries) => entries.some((e) => e.isIntersecting) && loadMore(), { rootMargin: '400px' });
  if (sentinel.value) observer.observe(sentinel.value);
});
// The page above sets the location after the first paint; list as soon as there is one.
watch(hasLocation, (has) => has && load());
onBeforeUnmount(() => observer?.disconnect());

defineExpose({ reload: load, total });
</script>

<template>
  <div class="ec-list">
    <div class="ec-list__bar">
      <div class="ec-list__count">{{ loading && !items.length ? 'Searching…' : `${total} ${total === 1 ? 'result' : 'results'}` }}</div>
      <label class="ec-list__sort"><span class="visually-hidden">Sort by</span>
        <select class="form-select form-select-sm" :value="query.sort" @change="setSort($event.target.value)">
          <option v-for="s in SORTS" :key="s.value" :value="s.value">{{ s.label }}</option>
        </select>
      </label>
      <button type="button" class="btn btn-outline-primary btn-sm ec-list__filter" @click="showFilters = true"><i class="ri-equalizer-line"></i> Filters<span v-if="activeChips.length" class="ec-dot"></span></button>
    </div>

    <div v-if="activeChips.length" class="ec-list__chips">
      <button v-for="c in activeChips" :key="c.key" type="button" class="ec-chipx" @click="clearChip(c.key)">{{ c.label }} <i class="ri-close-line"></i></button>
      <button type="button" class="ec-chipx ec-chipx--clear" @click="clearAll">Clear all</button>
    </div>

    <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm d-flex justify-content-between align-items-center">{{ error }}<button type="button" class="btn btn-sm btn-outline-primary" @click="load()">Try again</button></div>

    <EcSkeleton v-else-if="loading && !items.length" :count="8" />

    <EcProductGrid v-else-if="items.length" :products="items" />

    <EcEmpty v-else-if="!serviceable" icon="ri-map-pin-line" title="We don't deliver here yet" message="Try a different delivery location.">
      <button type="button" class="btn btn-primary rounded-pill px-4" @click="requestLocation">Change location</button>
    </EcEmpty>

    <EcEmpty v-else icon="ri-search-line" :title="emptyTitle" message="Try different words or remove a filter.">
      <button v-if="activeChips.length" type="button" class="btn btn-outline-primary rounded-pill px-4" @click="clearAll">Clear filters</button>
    </EcEmpty>

    <div ref="sentinel" class="ec-list__sentinel" aria-hidden="true"></div>
    <div v-if="loading && items.length" class="text-center py-3"><span class="spinner-border spinner-border-sm text-primary" role="status"></span></div>
    <div v-else-if="hasMore" class="text-center py-3"><button type="button" class="btn btn-outline-primary rounded-pill px-4" @click="loadMore">Load more</button></div>

    <div v-if="showFilters" class="ec-sheet" role="dialog" aria-modal="true" aria-label="Filters" @click.self="showFilters = false">
      <div class="ec-sheet__panel">
        <div class="ec-sheet__head"><strong>Filters</strong><button type="button" class="btn-close" aria-label="Close" @click="showFilters = false"></button></div>
        <div class="ec-sheet__body">
          <label v-if="showCategoryFilter && !fixed.category_id" class="ec-sheet__field">Category
            <select v-model="draft.category_id" class="form-select"><option value="">All categories</option><option v-for="c in flatCategories" :key="c.id" :value="String(c.id)">{{ c.name }}</option></select>
          </label>
          <label class="ec-sheet__field">Brand
            <select v-model="draft.brand_id" class="form-select"><option value="">Any brand</option><option v-for="b in filterOptions?.brands || []" :key="b.id" :value="String(b.id)">{{ b.name }}</option></select>
          </label>
          <div class="ec-sheet__field">Price
            <div class="d-flex gap-2"><input v-model="draft.min_price" type="number" min="0" class="form-control" placeholder="Min" :aria-label="`Minimum price${filterOptions?.price_min != null ? `, from ${filterOptions.price_min}` : ''}`" /><input v-model="draft.max_price" type="number" min="0" class="form-control" placeholder="Max" aria-label="Maximum price" /></div>
          </div>
          <div class="form-check form-switch ec-sheet__switch"><input id="ec-f-stock" v-model="draft.in_stock" class="form-check-input" type="checkbox" /><label for="ec-f-stock" class="form-check-label">In stock only</label></div>
          <div class="form-check form-switch ec-sheet__switch"><input id="ec-f-sale" v-model="draft.on_sale" class="form-check-input" type="checkbox" /><label for="ec-f-sale" class="form-check-label">On sale only</label></div>
        </div>
        <div class="ec-sheet__foot"><button type="button" class="btn btn-outline-secondary" @click="clearAll(); showFilters = false">Clear</button><button type="button" class="btn btn-primary flex-grow-1" @click="apply">Apply filters</button></div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ec-list__bar { display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.75rem; flex-wrap: wrap; }
.ec-list__count { flex: 1; font-weight: 700; }
.ec-list__sort { width: 190px; }
.ec-list__filter { position: relative; }
.ec-dot { position: absolute; top: -3px; inset-inline-end: -3px; width: 10px; height: 10px; border-radius: 50%; background: var(--ec-sale); }
.ec-list__chips { display: flex; flex-wrap: wrap; gap: 0.4rem; margin-bottom: 0.75rem; }
.ec-chipx { border: 1px solid var(--ec-border); background: var(--ec-primary-soft); color: var(--ec-primary); border-radius: 999px; padding: 0.2rem 0.65rem; font-size: 0.8rem; font-weight: 600; cursor: pointer; }
.ec-chipx--clear { background: none; color: var(--ec-text-muted); }
.ec-list__sentinel { height: 1px; }
.ec-sheet { position: fixed; inset: 0; z-index: 1090; background: rgba(15, 23, 42, 0.45); display: flex; justify-content: flex-end; align-items: stretch; }
.ec-sheet__panel { background: var(--ec-surface); width: min(420px, 100%); display: flex; flex-direction: column; }
@media (max-width: 575.98px) { .ec-sheet { align-items: flex-end; } .ec-sheet__panel { width: 100%; max-height: 88vh; border-radius: 20px 20px 0 0; } }
.ec-sheet__head { display: flex; justify-content: space-between; align-items: center; padding: 1rem 1.25rem; border-bottom: 1px solid var(--ec-border); }
.ec-sheet__body { padding: 1.25rem; overflow-y: auto; display: grid; gap: 1rem; flex: 1; }
.ec-sheet__field { display: grid; gap: 0.35rem; font-weight: 600; font-size: 0.88rem; }
.ec-sheet__switch { font-weight: 600; }
.ec-sheet__foot { display: flex; gap: 0.75rem; padding: 1rem 1.25rem; border-top: 1px solid var(--ec-border); }
</style>
