<script setup>
defineProps({
  section: { type: Object, required: true },
});
</script>

<template>
  <section v-if="section.title" class="landing-referral">
    <div class="container">
      <div class="landing-referral__banner">
        <div class="landing-referral__copy">
          <h2 class="landing-referral__title">{{ section.title }}</h2>
          <p v-if="section.subtitle" class="landing-referral__subtitle">{{ section.subtitle }}</p>
        </div>
        <a v-if="section.settings?.cta_url && section.extra?.cta_label" :href="section.settings.cta_url" class="landing-referral__cta">
          {{ section.extra.cta_label }}
          <i class="ri-arrow-right-line"></i>
        </a>
        <i class="ri-gift-2-line landing-referral__art" aria-hidden="true"></i>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-referral {
  padding: 60px 0;
  background: #fff;
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-referral__banner {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 20px;
  padding: 40px 44px;
  border-radius: 28px;
  background: var(--lp-gradient-warm, linear-gradient(120deg, #f97316, #fbbf24));
  box-shadow: var(--lp-shadow-lift, none);
  overflow: hidden;
}

.landing-referral__copy {
  position: relative;
  z-index: 1;
  max-width: 620px;
}

.landing-referral__title {
  margin: 0 0 8px;
  color: #431407;
  font-weight: 800;
}

.landing-referral__subtitle {
  margin: 0;
  color: #431407;
  font-weight: 500;
}

.landing-referral__cta {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 13px 28px;
  border-radius: 999px;
  background: #431407;
  color: #fff;
  font-weight: 700;
  text-decoration: none;
}

.landing-referral__art {
  position: absolute;
  inset-inline-end: 4%;
  bottom: -30px;
  color: rgba(255, 255, 255, 0.35);
  font-size: 11rem;
  line-height: 1;
  pointer-events: none;
}

@media (max-width: 575px) {
  .landing-referral__banner {
    padding: 30px 24px;
  }
}
</style>
