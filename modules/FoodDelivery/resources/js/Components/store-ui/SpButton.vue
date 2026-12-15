<script setup>
defineProps({
  variant: { type: String, default: 'primary' },
  size: { type: String, default: '' },
  type: { type: String, default: 'button' },
  disabled: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  block: { type: Boolean, default: false },
  href: { type: String, default: '' },
});

defineEmits(['click']);
</script>

<template>
  <component
    :is="href ? 'a' : 'button'"
    :href="href || undefined"
    :type="href ? undefined : type"
    class="sp-btn"
    :class="[
      `sp-btn--${variant}`,
      size ? `sp-btn--${size}` : '',
      { 'sp-btn--block': block },
    ]"
    :disabled="!href && (disabled || loading)"
    @click="$emit('click', $event)"
  >
    <span v-if="loading" class="sp-spinner" style="width:16px;height:16px;border-width:2px" />
    <slot />
  </component>
</template>
