<script setup>
defineProps({
  label: { type: String, default: '' },
  hint: { type: String, default: '' },
  error: { type: String, default: '' },
  required: { type: Boolean, default: false },
});
</script>

<template>
  <div class="sp-form-field">
    <label v-if="label" class="sp-form-field__label">
      {{ label }}
      <span v-if="required" aria-hidden="true"> *</span>
    </label>
    <slot />
    <p v-if="hint && !error" class="sp-form-field__hint">{{ hint }}</p>
    <p v-if="error" class="sp-form-field__error" role="alert">{{ error }}</p>
  </div>
</template>
