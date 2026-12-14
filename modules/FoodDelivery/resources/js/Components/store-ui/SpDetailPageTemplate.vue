<script setup>
import SpPageContainer from './SpPageContainer.vue';
import SpPageHeader from './SpPageHeader.vue';

defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
});
</script>

<template>
  <SpPageContainer>
    <SpPageHeader v-if="title" :title="title" :subtitle="subtitle">
      <template v-if="$slots.actions" #actions>
        <slot name="actions" />
      </template>
    </SpPageHeader>
    <div class="row g-4">
      <div class="col-lg-8">
        <slot name="main" />
      </div>
      <div class="col-lg-4">
        <slot name="sidebar" />
      </div>
    </div>
    <slot />
  </SpPageContainer>
</template>
