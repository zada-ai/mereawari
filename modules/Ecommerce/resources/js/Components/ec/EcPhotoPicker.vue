<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { MAX_PHOTO_BYTES, PHOTO_TYPES, shrinkPhoto } from '../../lib/images.js';

// Pick up to `max` photos; each is checked against the API's type and size limits and shrunk before upload.
const props = defineProps({ modelValue: { type: Array, default: () => [] }, max: { type: Number, default: 4 }, label: { type: String, default: 'Add photos' } });
const emit = defineEmits(['update:modelValue']);
const previews = ref([]);
const error = ref('');
const input = ref(null);

watch(() => props.modelValue, (files) => {
  previews.value.forEach((u) => URL.revokeObjectURL(u));
  previews.value = files.map((f) => URL.createObjectURL(f));
}, { immediate: true });
onBeforeUnmount(() => previews.value.forEach((u) => URL.revokeObjectURL(u)));

async function pick(e) {
  error.value = '';
  const next = [...props.modelValue];
  for (const file of Array.from(e.target.files || [])) {
    if (next.length >= props.max) { error.value = `You can add up to ${props.max} photos.`; break; }
    if (!PHOTO_TYPES.includes(file.type)) { error.value = 'Photos must be JPG, PNG or WebP.'; continue; }
    const small = await shrinkPhoto(file);
    if (small.size > MAX_PHOTO_BYTES) { error.value = 'A photo is larger than 5 MB.'; continue; }
    next.push(small);
  }
  emit('update:modelValue', next);
  if (input.value) input.value.value = '';
}
const remove = (i) => emit('update:modelValue', props.modelValue.filter((_, n) => n !== i));
</script>

<template>
  <div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <div v-for="(src, i) in previews" :key="src" class="ec-ph"><img :src="src" alt="Selected photo" /><button type="button" class="ec-ph__x" :aria-label="`Remove photo ${i + 1}`" @click="remove(i)"><i class="ri-close-line"></i></button></div>
      <label v-if="modelValue.length < max" class="ec-ph ec-ph--add"><i class="ri-camera-line"></i><span>{{ label }}</span><input ref="input" type="file" accept="image/jpeg,image/png,image/webp" multiple class="visually-hidden" @change="pick" /></label>
    </div>
    <div v-if="error" class="text-danger small mt-1">{{ error }}</div>
  </div>
</template>

<style scoped>
.ec-ph { position: relative; width: 84px; height: 84px; border-radius: 12px; overflow: hidden; background: var(--ec-primary-soft); }
.ec-ph img { width: 100%; height: 100%; object-fit: cover; }
.ec-ph__x { position: absolute; top: 3px; inset-inline-end: 3px; border: 0; width: 22px; height: 22px; border-radius: 50%; background: rgba(0, 0, 0, 0.65); color: #fff; line-height: 1; }
.ec-ph--add { display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1.5px dashed var(--ec-primary); color: var(--ec-primary); font-size: 0.72rem; text-align: center; cursor: pointer; }
.ec-ph--add i { font-size: 1.4rem; }
</style>
