<script setup>
import EcProductCard from './EcProductCard.vue';
import EcSectionHeader from './EcSectionHeader.vue';

defineProps({ title: String, products: { type: Array, default: () => [] }, href: { type: String, default: null } });
</script>

<template>
  <section v-if="products.length" class="ec-rail">
    <EcSectionHeader :title="title" :href="href"><template v-if="$slots.title" #title><slot name="title" /></template><template #extra><slot name="extra" /></template></EcSectionHeader>
    <div class="ec-rail__row">
      <div v-for="p in products" :key="p.id" class="ec-rail__item"><EcProductCard :product="p" /></div>
    </div>
  </section>
</template>

<style scoped>
.ec-rail { margin-bottom: 2rem; }
.ec-rail__row { display: flex; gap: 0.75rem; overflow-x: auto; padding-bottom: 0.5rem; scroll-snap-type: x proximity; scrollbar-width: thin; }
.ec-rail__item { flex: 0 0 168px; scroll-snap-align: start; }
@media (min-width: 768px) { .ec-rail__item { flex-basis: 200px; } }
</style>
