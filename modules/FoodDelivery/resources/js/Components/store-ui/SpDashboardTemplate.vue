<script setup>
import SpPageContainer from './SpPageContainer.vue';

defineProps({
  title: { type: String, default: '' },
});
</script>

<template>
  <SpPageContainer>
    <slot name="alert" />
    <slot name="status" />
    <slot name="stats" />
    <slot name="actions" />
    <slot />
  </SpPageContainer>
</template>
