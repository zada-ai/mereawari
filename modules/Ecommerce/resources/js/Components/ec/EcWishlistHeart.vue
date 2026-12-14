<script setup>
import { computed } from 'vue';
import { useEcommerceShell } from '../../composables/useEcommerceShell.js';

const props = defineProps({ productId: { type: Number, required: true }, size: { type: Number, default: 34 } });
const { isSaved, toggleWishlist, wishlistIds } = useEcommerceShell();
const saved = computed(() => wishlistIds.value.includes(props.productId));
</script>

<template>
  <button type="button" class="ec-heart" :class="{ 'is-saved': saved }" :style="{ width: `${size}px`, height: `${size}px` }" :aria-pressed="saved" :aria-label="saved ? 'Remove from wishlist' : 'Save to wishlist'" @click.prevent.stop="toggleWishlist(productId)">
    <i :class="saved ? 'ri-heart-fill' : 'ri-heart-line'"></i>
  </button>
</template>

<style scoped>
.ec-heart { border: 0; border-radius: 50%; background: rgba(255, 255, 255, 0.92); box-shadow: var(--ec-shadow-sm); color: var(--ec-text-muted); display: inline-flex; align-items: center; justify-content: center; cursor: pointer; }
.ec-heart.is-saved { color: var(--ec-sale); }
</style>
