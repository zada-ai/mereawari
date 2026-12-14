<script setup>
defineProps({ modelValue: { type: Number, default: 0 }, label: { type: String, default: 'Rating' } });
const emit = defineEmits(['update:modelValue']);
</script>

<template>
  <div class="ec-stars" role="radiogroup" :aria-label="label">
    <button v-for="n in 5" :key="n" type="button" role="radio" :aria-checked="modelValue === n" :aria-label="`${n} of 5`" :class="{ on: n <= modelValue }" @click="emit('update:modelValue', n)"><i :class="n <= modelValue ? 'ri-star-fill' : 'ri-star-line'"></i></button>
  </div>
</template>

<style scoped>
.ec-stars { display: inline-flex; gap: 0.15rem; }
.ec-stars button { border: 0; background: transparent; font-size: 1.9rem; color: #c7cad4; padding: 0 0.1rem; line-height: 1; }
.ec-stars button.on { color: var(--ec-star); }
</style>
