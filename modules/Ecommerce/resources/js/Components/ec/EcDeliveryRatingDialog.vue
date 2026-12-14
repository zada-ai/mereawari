<script setup>
import { computed, ref } from 'vue';
import EcStarInput from './EcStarInput.vue';
import { ecommerceApi } from '../../lib/ecommerceApi.js';

// Rate the courier of one delivered package (once, within a week of arrival). Tags are the server's fixed set.
const props = defineProps({ orderId: String, sub: Object });
const emit = defineEmits(['close', 'done']);
const rating = ref(0);
const comment = ref('');
const tags = ref([]);
const busy = ref(false);
const error = ref('');
const POSITIVE = [['on_time', 'On time'], ['polite', 'Polite'], ['careful_handling', 'Careful handling'], ['good_communication', 'Good communication']];
const NEGATIVE = [['late', 'Late'], ['rude', 'Rude'], ['careless_handling', 'Careless handling'], ['poor_communication', 'Poor communication']];
const choices = computed(() => (rating.value && rating.value <= 2 ? NEGATIVE : POSITIVE));

function setRating(n) {
  rating.value = n;
  tags.value = []; // a different mood offers different tags
}
const toggle = (k) => (tags.value = tags.value.includes(k) ? tags.value.filter((t) => t !== k) : [...tags.value, k]);

async function submit() {
  if (!rating.value) { error.value = 'Choose a star rating.'; return; }
  busy.value = true;
  error.value = '';
  try {
    const { data } = await ecommerceApi.post(`/orders/${props.orderId}/sub-orders/${props.sub.id}/delivery-rating`, { rating: rating.value, comment: comment.value || null, tags: tags.value });
    emit('done', data);
  } catch (e) {
    error.value = e.message;
    busy.value = false;
  }
}
</script>

<template>
  <div class="ec-modal" role="dialog" aria-modal="true" aria-label="Rate the delivery" @click.self="emit('close')">
    <div class="ec-modal__panel">
      <div class="d-flex justify-content-between align-items-center mb-2"><h5 class="mb-0">Rate the delivery</h5><button type="button" class="btn-close" aria-label="Close" @click="emit('close')"></button></div>
      <p class="text-muted small">How was the delivery of package {{ sub.sub_order_no }}<span v-if="sub.courier?.driver_name"> by {{ sub.courier.driver_name }}</span>?</p>
      <div class="text-center mb-2"><EcStarInput :model-value="rating" label="Delivery rating" @update:model-value="setRating" /></div>
      <div v-if="rating" class="d-flex flex-wrap gap-2 mb-3 justify-content-center">
        <button v-for="[k, label] in choices" :key="k" type="button" class="btn btn-sm rounded-pill" :class="tags.includes(k) ? 'btn-primary' : 'btn-outline-secondary'" :aria-pressed="tags.includes(k)" @click="toggle(k)">{{ label }}</button>
      </div>
      <textarea v-model="comment" class="form-control mb-3" rows="2" maxlength="500" placeholder="Add a comment (optional)" aria-label="Comment"></textarea>
      <p v-if="error" class="text-danger small">{{ error }}</p>
      <div class="d-flex gap-2 justify-content-end"><button type="button" class="btn btn-outline-secondary rounded-pill" @click="emit('close')">Not now</button><button type="button" class="btn btn-primary rounded-pill" :disabled="busy" @click="submit">{{ busy ? 'Sending…' : 'Submit' }}</button></div>
    </div>
  </div>
</template>

<style scoped>
.ec-modal { position: fixed; inset: 0; z-index: 1090; background: rgba(15, 23, 42, 0.5); display: flex; align-items: center; justify-content: center; padding: 1rem; }
.ec-modal__panel { background: var(--ec-surface); width: 100%; max-width: 440px; border-radius: var(--ec-radius-xl); padding: 1.25rem; }
</style>
