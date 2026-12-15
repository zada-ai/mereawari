<script setup>
defineProps({
  variant: { type: String, default: 'info' },
  title: { type: String, default: '' },
});
</script>

<template>
  <div class="sp-alert" :class="`sp-alert--${variant}`" role="alert">
    <slot name="icon" />
    <div class="sp-alert__content">
      <div v-if="title" class="sp-alert__title">{{ title }}</div>
      <div class="sp-alert__body">
        <slot />
      </div>
    </div>
    <slot name="actions" />
  </div>
</template>
