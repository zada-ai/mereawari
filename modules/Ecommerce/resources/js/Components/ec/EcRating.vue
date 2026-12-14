<script setup>
defineProps({ rating: { type: Number, default: 0 }, count: { type: Number, default: 0 }, compact: Boolean });
</script>

<template>
  <span v-if="count > 0" class="ec-rating" :class="{ 'ec-rating--compact': compact }" :aria-label="`Rated ${rating.toFixed(1)} out of 5 by ${count} customers`">
    {{ rating.toFixed(1) }} <i class="ri-star-fill"></i><span v-if="!compact" class="ec-rating__count">({{ count }})</span>
  </span>
</template>

<style scoped>
.ec-rating { display: inline-flex; align-items: center; gap: 0.2rem; padding: 0.1rem 0.45rem; border-radius: 999px; background: var(--ec-deal-soft); color: var(--ec-deal); font-size: 0.75rem; font-weight: 800; }
.ec-rating i { color: var(--ec-star); font-size: 0.75rem; }
.ec-rating__count { color: var(--ec-text-muted); font-weight: 600; }
</style>
