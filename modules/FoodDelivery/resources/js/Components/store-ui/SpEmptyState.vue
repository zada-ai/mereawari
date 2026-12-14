<script setup>
import SpButton from './SpButton.vue';

const props = defineProps({
  icon: { type: String, default: 'ri-inbox-line' },
  title: { type: String, default: 'Nothing here yet' },
  description: { type: String, default: '' },
  actionLabel: { type: String, default: '' },
  actionHref: { type: String, default: '' },
});

const emit = defineEmits(['action']);

const onAction = (event) => {
  if (props.actionHref) {
    return;
  }
  event?.preventDefault?.();
  emit('action');
};
</script>

<template>
  <div class="sp-empty">
    <div class="sp-empty__icon">
      <i :class="icon" />
    </div>
    <h3 class="sp-empty__title">{{ title }}</h3>
    <p v-if="description" class="sp-empty__desc">{{ description }}</p>
    <SpButton
      v-if="actionLabel"
      type="button"
      variant="primary"
      :href="actionHref || undefined"
      @click="onAction"
    >
      {{ actionLabel }}
    </SpButton>
  </div>
</template>
