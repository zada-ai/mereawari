<script setup>
defineProps({
  variant: { type: String, default: 'neutral' },
});
</script>

<template>
  <span class="sp-badge" :class="`sp-badge--${variant}`">
    <slot />
  </span>
</template>
