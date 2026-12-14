<script setup>
defineProps({
  variant: { type: String, default: 'text' },
});
</script>

<template>
  <div class="sp-skeleton" :class="`sp-skeleton--${variant}`" aria-hidden="true" />
</template>
