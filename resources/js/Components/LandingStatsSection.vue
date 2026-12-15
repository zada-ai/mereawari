<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
  title: { type: String, default: '' },
  subtitle: { type: String, default: '' },
  items: { type: Array, default: () => [] },
});

const root = ref(null);
const progress = ref(0);
let frame = null;
let observer = null;

// "50,000+" -> prefix "", number 50000, suffix "+"; values without digits are shown as typed.
const parsed = computed(() =>
  props.items.map((item) => {
    const match = String(item.value ?? '').match(/^(\D*)([\d][\d,.]*)(.*)$/);

    if (!match) {
      return { ...item, prefix: '', number: null, suffix: '', text: item.value ?? '' };
    }

    return { ...item, prefix: match[1], number: parseFloat(match[2].replace(/,/g, '')), suffix: match[3], text: null };
  })
);

const format = (item) => {
  if (item.number === null) return item.text;
  return `${item.prefix}${Math.round(item.number * progress.value).toLocaleString('en-US')}${item.suffix}`;
};

const run = () => {
  const start = performance.now();
  const duration = 1600;

  const tick = (now) => {
    const t = Math.min(1, (now - start) / duration);
    progress.value = 1 - Math.pow(1 - t, 3);
    if (t < 1) frame = requestAnimationFrame(tick);
  };

  frame = requestAnimationFrame(tick);
};

onMounted(() => {
  if (!('IntersectionObserver' in window)) {
    progress.value = 1;
    return;
  }

  observer = new IntersectionObserver((entries) => {
    if (entries[0].isIntersecting) {
      observer.disconnect();
      run();
    }
  }, { threshold: 0.3 });

  observer.observe(root.value);
});

onBeforeUnmount(() => {
  observer?.disconnect();
  if (frame) cancelAnimationFrame(frame);
});
</script>

<template>
  <section v-if="items.length" ref="root" class="landing-stats">
    <div class="container">
      <div v-if="title || subtitle" class="text-center mb-5">
        <h2 v-if="title" class="lp-title landing-stats__title">{{ title }}</h2>
        <p v-if="subtitle" class="landing-stats__subtitle mx-auto">{{ subtitle }}</p>
      </div>

      <div class="row g-4 justify-content-center">
        <div v-for="item in parsed" :key="item.id" class="col-6 col-lg-3">
          <div class="landing-stats__card">
            <span class="landing-stats__icon">
              <img v-if="item.image_url" :src="item.image_url" :alt="item.title" />
              <i v-else :class="item.icon || 'ri-bar-chart-2-line'"></i>
            </span>
            <div class="landing-stats__value">{{ format(item) }}</div>
            <div class="landing-stats__label">{{ item.title }}</div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-stats {
  padding: 80px 0;
  background: var(--lp-hero-bg, var(--lp-primary-dark, #0f766e));
}

.landing-stats__title {
  color: #fff;
  font-weight: 800;
}

.landing-stats__subtitle {
  max-width: 620px;
  color: rgba(255, 255, 255, 0.92);
}

.landing-stats__card {
  height: 100%;
  padding: 28px 16px;
  text-align: center;
  border-radius: 24px;
  background: rgba(255, 255, 255, 0.13);
  border: 1px solid rgba(255, 255, 255, 0.22);
  backdrop-filter: blur(6px);
}

.landing-stats__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 52px;
  height: 52px;
  margin-bottom: 14px;
  border-radius: 14px;
  background: #fff;
  color: var(--lp-primary-dark, #0f766e);
  font-size: 1.6rem;
  overflow: hidden;
}

.landing-stats__icon img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.landing-stats__value {
  color: #fff;
  font-size: clamp(1.6rem, 4vw, 2.4rem);
  font-weight: 800;
  line-height: 1.1;
}

.landing-stats__label {
  margin-top: 6px;
  color: rgba(255, 255, 255, 0.92);
  font-size: 0.95rem;
}
</style>
