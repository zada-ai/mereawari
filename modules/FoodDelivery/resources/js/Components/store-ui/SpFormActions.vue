<script setup>
defineProps({
  sticky: { type: Boolean, default: false },
});
</script>

<template>
  <div class="sp-form-actions" :class="{ 'sp-form-actions--sticky': sticky }">
    <slot />
  </div>
</template>
