<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { ecommerceApi } from '../../lib/ecommerceApi.js';

const props = defineProps({ modelValue: { type: String, default: '' }, compact: { type: Boolean, default: true } });
const emit = defineEmits(['update:modelValue']);

const q = ref(props.modelValue);
const open = ref(false);
const suggestions = ref({ products: [], brands: [], categories: [] });
let timer = null;
let seq = 0;

watch(() => props.modelValue, (v) => (q.value = v));

// Suggestions after a short pause; a slow answer to an older word never replaces a newer one (the app guards the same).
function onInput() {
  emit('update:modelValue', q.value);
  clearTimeout(timer);
  if (q.value.trim().length < 2) {
    suggestions.value = { products: [], brands: [], categories: [] };
    open.value = false;

    return;
  }
  timer = setTimeout(async () => {
    const mine = ++seq;
    try {
      const { data } = await ecommerceApi.get('/products/suggest', { q: q.value.trim() });
      if (mine !== seq) return;
      suggestions.value = { products: data?.products || [], brands: data?.brands || [], categories: data?.categories || [] };
      open.value = true;
    } catch {
      open.value = false;
    }
  }, 250);
}

function go(url) {
  open.value = false;
  router.visit(url);
}

function submit() {
  const word = q.value.trim();
  open.value = false;
  if (word) router.visit(`/ecommerce/products?q=${encodeURIComponent(word)}`);
}

function close() {
  setTimeout(() => (open.value = false), 150);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
  <form class="ec-search" role="search" @submit.prevent="submit">
    <i class="ri-search-line ec-search__icon"></i>
    <input v-model="q" type="search" class="ec-search__input" placeholder="Search products, brands, categories" maxlength="100" aria-label="Search the marketplace" autocomplete="off" @input="onInput" @focus="open = q.trim().length >= 2" @blur="close" />
    <div v-if="open" class="ec-search__panel">
      <template v-if="suggestions.products.length || suggestions.brands.length || suggestions.categories.length">
        <button v-for="c in suggestions.categories" :key="`c${c.id}`" type="button" class="ec-search__item" @mousedown.prevent="go(`/ecommerce/c/${c.id}`)"><i class="ri-layout-grid-line"></i>{{ c.name }} <small>in categories</small></button>
        <button v-for="b in suggestions.brands" :key="`b${b.id}`" type="button" class="ec-search__item" @mousedown.prevent="go(`/ecommerce/products?brand_id=${b.id}`)"><i class="ri-price-tag-3-line"></i>{{ b.name }} <small>brand</small></button>
        <button v-for="p in suggestions.products" :key="`p${p.id}`" type="button" class="ec-search__item" @mousedown.prevent="go(`/ecommerce/p/${p.id}`)"><i class="ri-shopping-bag-3-line"></i>{{ p.name }}</button>
      </template>
      <div v-else class="ec-search__none">No suggestions. Press Enter to search.</div>
    </div>
  </form>
</template>

<style scoped>
.ec-search { position: relative; width: 100%; max-width: 560px; }
.ec-search__icon { position: absolute; inset-inline-start: 0.85rem; top: 50%; transform: translateY(-50%); color: var(--ec-text-muted); }
.ec-search__input { width: 100%; border: 1px solid var(--ec-border); background: var(--ec-bg); border-radius: 999px; padding: 0.55rem 1rem 0.55rem 2.4rem; font-size: 0.92rem; outline: none; }
.ec-search__input:focus { border-color: var(--ec-primary); background: #fff; box-shadow: 0 0 0 3px var(--ec-primary-soft); }
.ec-search__panel { position: absolute; z-index: 60; left: 0; right: 0; top: calc(100% + 6px); background: #fff; border: 1px solid var(--ec-border); border-radius: var(--ec-radius-md); box-shadow: var(--ec-shadow-lg); overflow: hidden; max-height: 70vh; overflow-y: auto; }
.ec-search__item { display: flex; align-items: center; gap: 0.6rem; width: 100%; text-align: start; border: 0; background: none; padding: 0.6rem 0.9rem; font-size: 0.9rem; cursor: pointer; }
.ec-search__item:hover { background: var(--ec-primary-soft); }
.ec-search__item small { margin-inline-start: auto; color: var(--ec-text-muted); }
.ec-search__none { padding: 0.8rem 0.9rem; color: var(--ec-text-muted); font-size: 0.88rem; }
</style>
