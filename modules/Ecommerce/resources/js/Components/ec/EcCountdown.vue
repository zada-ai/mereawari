<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { clock, msUntilMidnight } from '../../lib/format.js';

// "Deals of the Day" end at local midnight, for everyone (a platform-wide window, as in the app).
const left = ref(clock(msUntilMidnight()));
let timer;
onMounted(() => (timer = setInterval(() => (left.value = clock(msUntilMidnight())), 1000)));
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
  <span class="ec-cd"><i class="ri-time-line"></i> Ends in {{ left }}</span>
</template>

<style scoped>
.ec-cd { display: inline-flex; align-items: center; gap: 0.3rem; background: #fffbeb; color: var(--ec-warning); font-weight: 700; font-size: 0.78rem; padding: 0.2rem 0.55rem; border-radius: 999px; }
</style>
