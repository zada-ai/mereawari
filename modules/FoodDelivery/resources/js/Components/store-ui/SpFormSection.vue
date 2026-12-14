<script setup>
defineProps({
  title: { type: String, default: '' },
});
</script>

<template>
  <section class="sp-form-section">
    <h3 v-if="title" class="sp-form-section__title">{{ title }}</h3>
    <div class="sp-form-section__body">
      <slot />
    </div>
  </section>
</template>
