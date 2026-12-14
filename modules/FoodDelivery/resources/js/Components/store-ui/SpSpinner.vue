<script setup>
defineProps({
  large: { type: Boolean, default: false },
});
</script>

<template>
  <div class="sp-loading-overlay" role="status" aria-label="Loading">
    <div class="sp-spinner" :class="{ 'sp-spinner--lg': large }" />
  </div>
</template>
