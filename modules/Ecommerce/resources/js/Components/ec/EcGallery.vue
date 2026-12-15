<script setup>
import { ref, watch } from 'vue';
import EcImage from './EcImage.vue';

const props = defineProps({ urls: { type: Array, default: () => [] }, alt: String });
const index = ref(0);
watch(() => props.urls, () => (index.value = 0));
</script>

<template>
  <div class="ec-gal">
    <div class="ec-gal__main">
      <EcImage :src="urls[index]" :alt="alt" contain />
      <span v-if="urls.length > 1" class="ec-gal__count">{{ index + 1 }} / {{ urls.length }}</span>
      <slot name="overlay" />
    </div>
    <div v-if="urls.length > 1" class="ec-gal__thumbs" role="tablist" aria-label="Product photos">
      <button v-for="(u, i) in urls" :key="u + i" type="button" role="tab" :aria-selected="i === index" class="ec-gal__thumb" :class="{ 'is-on': i === index }" @click="index = i"><EcImage :src="u" :alt="`${alt} photo ${i + 1}`" /></button>
    </div>
  </div>
</template>

<style scoped>
.ec-gal__main { position: relative; aspect-ratio: 1 / 1; background: #fff; border: 1px solid var(--ec-border); border-radius: var(--ec-radius-lg); overflow: hidden; }
.ec-gal__count { position: absolute; inset-inline-start: 0.75rem; bottom: 0.75rem; background: rgba(17, 24, 39, 0.7); color: #fff; font-size: 0.74rem; font-weight: 700; padding: 0.15rem 0.55rem; border-radius: 999px; }
.ec-gal__thumbs { display: flex; gap: 0.5rem; margin-top: 0.6rem; overflow-x: auto; padding-bottom: 0.25rem; }
.ec-gal__thumb { flex: 0 0 62px; height: 62px; border: 2px solid transparent; border-radius: 12px; padding: 0; overflow: hidden; background: #fff; cursor: pointer; }
.ec-gal__thumb.is-on { border-color: var(--ec-primary); }
</style>
