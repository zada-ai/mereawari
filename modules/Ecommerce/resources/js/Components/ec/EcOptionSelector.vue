<script setup>
const props = defineProps({
  options: { type: Array, required: true }, // [{name, values[]}]
  selection: { type: Array, required: true }, // chosen value per option, or null
  isAvailable: { type: Function, required: true }, // (optionIndex, value) => bool
});
const emit = defineEmits(['select']);

const isColour = (name) => /colou?r/i.test(name);
const swatch = (value) => (typeof CSS !== 'undefined' && CSS.supports?.('color', value) ? value : null);
</script>

<template>
  <div class="ec-opts">
    <div v-for="(o, i) in options" :key="o.name" class="ec-opts__group">
      <div class="ec-opts__label">{{ o.name }}<span v-if="selection[i]" class="ec-opts__chosen">: {{ selection[i] }}</span></div>
      <div class="ec-opts__values" role="radiogroup" :aria-label="o.name">
        <button
          v-for="v in o.values"
          :key="v"
          type="button"
          role="radio"
          :aria-checked="selection[i] === v"
          :aria-label="isAvailable(i, v) ? v : `${v}, unavailable`"
          class="ec-opts__value"
          :class="{ 'is-on': selection[i] === v, 'is-off': !isAvailable(i, v), 'is-swatch': isColour(o.name) && swatch(v) }"
          @click="emit('select', i, selection[i] === v ? null : v)"
        >
          <span v-if="isColour(o.name) && swatch(v)" class="ec-opts__dot" :style="{ background: swatch(v) }"></span>
          <span v-else>{{ v }}</span>
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ec-opts { display: grid; gap: 1rem; }
.ec-opts__label { font-weight: 700; font-size: 0.9rem; margin-bottom: 0.4rem; }
.ec-opts__chosen { font-weight: 600; color: var(--ec-text-muted); }
.ec-opts__values { display: flex; flex-wrap: wrap; gap: 0.5rem; }
.ec-opts__value { min-width: 44px; padding: 0.4rem 0.85rem; border: 1.5px solid var(--ec-border); background: #fff; border-radius: 10px; font-weight: 600; font-size: 0.88rem; cursor: pointer; }
.ec-opts__value.is-on { border-color: var(--ec-primary); background: var(--ec-primary-soft); color: var(--ec-primary); }
.ec-opts__value.is-off { color: #9ca3af; border-style: dashed; background: #f3f4f6; text-decoration: line-through; }
.ec-opts__value.is-swatch { padding: 0.3rem; border-radius: 50%; min-width: 0; }
.ec-opts__dot { display: block; width: 26px; height: 26px; border-radius: 50%; border: 1px solid rgba(0, 0, 0, 0.15); }
</style>
