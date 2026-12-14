<script setup>
defineProps({
  padding: { type: Boolean, default: true },
});
</script>

<template>
  <div class="sp-card">
    <div v-if="$slots.header" class="sp-card__header">
      <slot name="header" />
    </div>
    <div :class="padding ? 'sp-card__body' : ''">
      <slot />
    </div>
    <div v-if="$slots.footer" class="sp-card__footer">
      <slot name="footer" />
    </div>
  </div>
</template>
