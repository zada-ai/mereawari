<script setup>
const props = defineProps({
  tabs: { type: Array, required: true },
  modelValue: { type: String, required: true },
});
const emit = defineEmits(['update:modelValue']);

const select = (key) => emit('update:modelValue', key);
</script>

<template>
  <div class="sp-tabs" role="tablist">
    <button
      v-for="tab in tabs"
      :key="tab.key"
      type="button"
      role="tab"
      class="sp-tab"
      :class="{ 'sp-tab--active': modelValue === tab.key }"
      :aria-selected="modelValue === tab.key"
      @click="select(tab.key)"
    >
      {{ tab.label }}
      <span v-if="tab.count > 0" class="sp-tab__count">{{ tab.count }}</span>
    </button>
  </div>
</template>
