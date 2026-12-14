<script setup>
import { ref, watch } from 'vue';

const props = defineProps({ src: { type: String, default: null }, alt: { type: String, default: '' }, contain: Boolean });
const failed = ref(false);
watch(() => props.src, () => (failed.value = false));
</script>

<template>
  <img v-if="src && !failed" :src="src" :alt="alt" loading="lazy" class="ec-img" :class="{ 'ec-img--contain': contain }" @error="failed = true" />
  <div v-else class="ec-img ec-img--empty" role="img" :aria-label="alt"><i class="ri-image-line"></i></div>
</template>

<style scoped>
.ec-img { width: 100%; height: 100%; object-fit: cover; display: block; }
.ec-img--contain { object-fit: contain; }
.ec-img--empty { display: flex; align-items: center; justify-content: center; background: var(--ec-primary-soft); color: var(--ec-primary); font-size: 1.8rem; }
</style>
