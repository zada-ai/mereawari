<script setup>
defineProps({ icon: { type: String, default: 'ri-store-3-line' }, title: String, message: String });
</script>

<template>
  <div class="ec-empty-state">
    <div class="ec-empty-state__icon"><i :class="icon"></i></div>
    <div class="ec-empty-state__title">{{ title }}</div>
    <p v-if="message">{{ message }}</p>
    <slot />
  </div>
</template>
