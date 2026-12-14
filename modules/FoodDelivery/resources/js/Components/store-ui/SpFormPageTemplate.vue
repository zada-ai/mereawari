<script setup>
import SpPageContainer from './SpPageContainer.vue';
import SpPageHeader from './SpPageHeader.vue';

defineProps({
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
});

defineEmits(['submit']);
</script>

<template>
  <SpPageContainer>
    <SpPageHeader v-if="title" :title="title" :subtitle="subtitle">
      <template v-if="$slots.actions" #actions>
        <slot name="actions" />
      </template>
    </SpPageHeader>
    <form @submit.prevent="$emit('submit')">
      <slot />
      <slot name="actions" />
    </form>
  </SpPageContainer>
</template>
