<script setup>
import EcProductCard from './EcProductCard.vue';

defineProps({ products: { type: Array, required: true } });
</script>

<template>
  <div class="ec-grid">
    <div v-for="p in products" :key="p.id"><EcProductCard :product="p" /></div>
  </div>
</template>

<style scoped>
.ec-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
@media (min-width: 640px) { .ec-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (min-width: 992px) { .ec-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 1rem; } }
@media (min-width: 1200px) { .ec-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
</style>
