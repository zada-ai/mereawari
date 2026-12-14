<script setup>
defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
});
</script>

<template>
  <header class="sp-page-header">
    <div>
      <h1 class="sp-page-title">{{ title }}</h1>
      <p v-if="subtitle" class="sp-page-header__subtitle">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.actions" class="sp-page-header__actions">
      <slot name="actions" />
    </div>
  </header>
</template>
