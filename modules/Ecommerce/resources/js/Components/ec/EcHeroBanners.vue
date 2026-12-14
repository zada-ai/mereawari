<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import EcImage from './EcImage.vue';

const props = defineProps({ banners: { type: Array, required: true }, interval: { type: Number, default: 5000 } });
const index = ref(0);
const paused = ref(false);
let timer = null;

// `store` opens the seller, `category` the category's listing; a banner with any other link does nothing (as in the app).
function open(banner) {
  const target = parseInt(banner.link_target, 10);
  if (!Number.isFinite(target)) return;
  if (banner.link_type === 'store') router.visit(`/ecommerce/sellers/${target}`);
  if (banner.link_type === 'category') router.visit(`/ecommerce/c/${target}`);
}

function go(i) {
  index.value = (i + props.banners.length) % props.banners.length;
}

onMounted(() => {
  const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  if (!reduce && props.banners.length > 1) {
    timer = setInterval(() => {
      if (!paused.value) go(index.value + 1);
    }, props.interval);
  }
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
  <section class="ec-hero" aria-roledescription="carousel" aria-label="Offers" @mouseenter="paused = true" @mouseleave="paused = false" @focusin="paused = true" @focusout="paused = false">
    <div class="ec-hero__track" :style="{ transform: `translateX(-${index * 100}%)` }">
      <button v-for="b in banners" :key="b.id" type="button" class="ec-hero__slide" :aria-label="b.title || 'Offer'" @click="open(b)">
        <EcImage :src="b.image_url" :alt="b.title || ''" />
      </button>
    </div>
    <div v-if="banners.length > 1" class="ec-hero__dots">
      <button v-for="(b, i) in banners" :key="b.id" type="button" :class="{ 'is-on': i === index }" :aria-label="`Show offer ${i + 1}`" @click="go(i)"></button>
    </div>
  </section>
</template>

<style scoped>
.ec-hero { position: relative; overflow: hidden; border-radius: var(--ec-radius-lg); margin-bottom: 1.5rem; aspect-ratio: 21 / 8; background: var(--ec-primary-soft); }
@media (max-width: 575.98px) { .ec-hero { aspect-ratio: 16 / 8; } }
.ec-hero__track { display: flex; height: 100%; transition: transform 0.45s ease; }
@media (prefers-reduced-motion: reduce) { .ec-hero__track { transition: none; } }
.ec-hero__slide { flex: 0 0 100%; height: 100%; border: 0; padding: 0; background: none; cursor: pointer; }
.ec-hero__dots { position: absolute; left: 0; right: 0; bottom: 0.6rem; display: flex; justify-content: center; gap: 0.4rem; }
.ec-hero__dots button { width: 8px; height: 8px; border-radius: 50%; border: 0; padding: 0; background: rgba(255, 255, 255, 0.6); }
.ec-hero__dots button.is-on { width: 22px; border-radius: 999px; background: #fff; }
</style>
