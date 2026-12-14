<script setup>
import { computed } from 'vue';

const props = defineProps({
  section: { type: Object, required: true },
});

// First card is the seller, second the delivery partner (matching the admin app-link fields).
const cards = computed(() => props.section.items.map((item, index) => {
  const prefix = index === 0 ? 'vendor' : 'rider';

  return {
    ...item,
    android: props.section.settings?.[`${prefix}_android`] || '',
    ios: props.section.settings?.[`${prefix}_ios`] || '',
  };
}));
</script>

<template>
  <section v-if="cards.length" class="landing-earn">
    <div class="container">
      <div v-if="section.title || section.subtitle" class="text-center mb-5">
        <h2 v-if="section.title" class="lp-title fw-bolder text-black">{{ section.title }}</h2>
        <p v-if="section.subtitle" class="landing-earn__subtitle mx-auto">{{ section.subtitle }}</p>
      </div>

      <div class="row g-4 justify-content-center">
        <div v-for="(card, index) in cards" :key="card.id" class="col-lg-6">
          <div class="landing-earn__card" :class="index % 2 ? 'is-warm' : 'is-cool'">
            <span class="landing-earn__icon">
              <img v-if="card.image_url" :src="card.image_url" :alt="card.title" />
              <i v-else :class="card.icon || 'ri-store-2-line'"></i>
            </span>
            <h3 class="landing-earn__title">{{ card.title }}</h3>
            <p class="landing-earn__text">{{ card.text }}</p>

            <div class="landing-earn__actions">
              <a v-if="card.link && section.extra?.apply_label" :href="card.link" class="landing-earn__apply">{{ section.extra.apply_label }}</a>
              <a v-if="card.android" :href="card.android" target="_blank" rel="noopener" class="landing-earn__store"><i class="ri-google-play-fill"></i> Google Play</a>
              <a v-if="card.ios" :href="card.ios" target="_blank" rel="noopener" class="landing-earn__store"><i class="ri-apple-fill"></i> App Store</a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-earn {
  padding: 80px 0;
  background: var(--lp-primary-soft, #f0fdfa);
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-earn__subtitle {
  max-width: 620px;
  color: #5b6475;
}

.landing-earn__card {
  height: 100%;
  padding: 36px;
  border-radius: 28px;
  background: #fff;
  border-top: 5px solid var(--lp-primary, #0d9488);
  box-shadow: var(--lp-shadow, 0 10px 30px rgba(15, 23, 42, 0.06));
}

.landing-earn__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 60px;
  height: 60px;
  margin-bottom: 20px;
  border-radius: 18px;
  background: var(--lp-gradient, var(--accent));
  color: #fff;
  font-size: 1.9rem;
  overflow: hidden;
}

.landing-earn__icon img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.is-warm {
  border-top-color: var(--lp-secondary, #f97316);
}

.is-warm .landing-earn__icon {
  background: var(--lp-gradient-warm, #f97316);
  color: #431407;
}

.is-warm .landing-earn__apply {
  background: #431407;
}

.landing-earn__title {
  color: #0f172a;
  font-weight: 800;
}

.landing-earn__text {
  color: #5b6475;
  line-height: 1.7;
}

.landing-earn__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 24px;
}

.landing-earn__apply,
.landing-earn__store {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 11px 22px;
  border-radius: 999px;
  font-weight: 700;
  font-size: 0.92rem;
  text-decoration: none;
}

.landing-earn__apply {
  background: var(--accent);
  color: #fff;
}

.landing-earn__store {
  border: 1.5px solid rgba(15, 23, 42, 0.15);
  color: #0f172a;
}

.landing-earn__apply:hover,
.landing-earn__store:hover {
  opacity: 0.85;
}
</style>
