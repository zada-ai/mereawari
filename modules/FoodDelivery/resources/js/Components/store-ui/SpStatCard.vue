<script setup>
defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], required: true },
  icon: { type: String, default: '' },
});
</script>

<template>
  <div class="sp-stat-card">
    <div v-if="icon" class="sp-stat-card__icon">
      <i :class="icon" />
    </div>
    <div class="sp-stat-card__label">{{ label }}</div>
    <div class="sp-stat-card__value">{{ value }}</div>
    <slot />
  </div>
</template>
