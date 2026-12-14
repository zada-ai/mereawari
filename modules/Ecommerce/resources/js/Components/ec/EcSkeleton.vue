<script setup>
defineProps({ count: { type: Number, default: 8 }, variant: { type: String, default: 'cards' } });
</script>

<template>
  <div v-if="variant === 'cards'" class="ec-sk-grid" aria-hidden="true">
    <div v-for="n in count" :key="n" class="ec-sk"><div class="ec-sk__img"></div><div class="ec-sk__line"></div><div class="ec-sk__line ec-sk__line--short"></div></div>
  </div>
  <div v-else class="ec-sk-block" aria-hidden="true"></div>
</template>

<style scoped>
.ec-sk-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.75rem; }
@media (min-width: 640px) { .ec-sk-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
.ec-sk { background: var(--ec-surface); border: 1px solid var(--ec-border); border-radius: var(--ec-radius-md); padding: 0.6rem; }
.ec-sk__img, .ec-sk__line, .ec-sk-block { background: linear-gradient(90deg, #eceef3 25%, #f6f7fa 50%, #eceef3 75%); background-size: 200% 100%; animation: ec-sk 1.3s infinite; border-radius: 8px; }
.ec-sk__img { aspect-ratio: 1 / 1; margin-bottom: 0.6rem; }
.ec-sk__line { height: 12px; margin-bottom: 0.4rem; }
.ec-sk__line--short { width: 55%; }
.ec-sk-block { height: 220px; }
@keyframes ec-sk { to { background-position: -200% 0; } }
@media (prefers-reduced-motion: reduce) { .ec-sk__img, .ec-sk__line, .ec-sk-block { animation: none; } }
</style>
