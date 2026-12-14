<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { money } from '../../lib/format.js';

const props = defineProps({
  price: { type: Number, required: true },
  maxPrice: { type: Number, default: null },
  compareAt: { type: Number, default: null },
  discountPercent: { type: Number, default: 0 },
  large: Boolean,
  showDiscount: { type: Boolean, default: true },
});
const page = usePage();
const cur = computed(() => page.props.currency || '₹');
const isRange = computed(() => props.maxPrice !== null && props.maxPrice > props.price);
</script>

<template>
  <span class="ec-price" :class="{ 'ec-price--lg': large }">
    <span v-if="isRange" class="ec-price__from">From</span>
    <strong class="ec-price__now">{{ money(price, cur) }}</strong>
    <s v-if="compareAt && compareAt > price" class="ec-price__was">{{ money(compareAt, cur) }}</s>
    <span v-if="showDiscount && discountPercent > 0" class="ec-price__off">{{ discountPercent }}% off</span>
  </span>
</template>

<style scoped>
.ec-price { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0.35rem; }
.ec-price__now { font-size: 1.05rem; font-weight: 800; letter-spacing: -0.2px; color: var(--ec-text); }
.ec-price--lg .ec-price__now { font-size: 1.7rem; }
.ec-price__from, .ec-price__was { color: var(--ec-text-muted); font-size: 0.8rem; }
.ec-price__off { color: var(--ec-deal); font-weight: 700; font-size: 0.82rem; }
</style>
