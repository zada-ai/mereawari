<script setup>
import { computed } from 'vue';
import PhoneMockup from '@/Components/PhoneMockup.vue';

const props = defineProps({
  // The "hero" entry of landingSections.
  hero: { type: Object, default: () => ({}) },
  // Used when the hero has no text or screens yet (the old single-page hero fields).
  fallbackTitle: { type: String, default: '' },
  fallbackImages: { type: Array, default: () => [] },
});

const title = computed(() => props.hero?.title || props.fallbackTitle);
const subtitle = computed(() => props.hero?.subtitle || '');
const extra = computed(() => props.hero?.extra || {});
const settings = computed(() => props.hero?.settings || {});

const screens = computed(() => {
  const own = (props.hero?.items || []).filter((item) => item.image_url).map((item, index) => ({ url: item.image_url, alt: `App screen ${index + 1}` }));
  if (own.length) return own;
  return props.fallbackImages.filter(Boolean).map((url, index) => ({ url, alt: `App screen ${index + 1}` }));
});

const openLauncher = () => {
  const button = document.querySelector('.module-launcher__btn');

  if (button) {
    window.dispatchEvent(new CustomEvent('module-launcher:open'));
    return;
  }

  document.getElementById('modules')?.scrollIntoView({ behavior: 'smooth' });
};
</script>

<template>
  <div id="home" class="landing-hero">
    <div class="landing-hero__grid"></div>
    <span class="landing-hero__orb landing-hero__orb--a" aria-hidden="true"></span>
    <span class="landing-hero__orb landing-hero__orb--b" aria-hidden="true"></span>
    <div class="container position-relative">
      <div class="row align-items-center g-5">
        <div class="col-lg-6 text-center text-lg-start">
          <h1 class="landing-hero__title">{{ title }}</h1>
          <p v-if="subtitle" class="landing-hero__subtitle">{{ subtitle }}</p>

          <div class="landing-hero__actions">
            <button v-if="extra.cta_primary" type="button" class="landing-hero__btn landing-hero__btn--primary" @click.stop="openLauncher">
              {{ extra.cta_primary }}
              <i class="ri-arrow-right-line"></i>
            </button>
            <a v-if="settings.vendor_url && extra.cta_vendor" :href="settings.vendor_url === '/apply/vendor' ? '/register-store' : settings.vendor_url" class="landing-hero__btn landing-hero__btn--ghost">
              <i class="ri-store-2-line"></i>{{ extra.cta_vendor }}
            </a>
            <a v-if="settings.rider_url && extra.cta_rider" :href="settings.rider_url" class="landing-hero__btn landing-hero__btn--ghost">
              <i class="ri-e-bike-2-line"></i>{{ extra.cta_rider }}
            </a>
          </div>
        </div>

        <div class="col-lg-6 text-center">
          <PhoneMockup v-if="screens.length" :screens="screens" :interval="3200" :framed="settings.screen_style === 'frame'" />
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.landing-hero {
  position: relative;
  width: 100%;
  padding: 150px 0 90px;
  overflow: hidden;
}

.landing-hero__grid {
  position: absolute;
  inset: 0;
  background-image: linear-gradient(rgba(255, 255, 255, 0.035) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.035) 1px, transparent 1px);
  background-size: 60px 60px;
  pointer-events: none;
}

.landing-hero__orb {
  position: absolute;
  border-radius: 50%;
  pointer-events: none;
  animation: landing-float 9s ease-in-out infinite;
}

.landing-hero__orb--a {
  top: 14%;
  inset-inline-end: 8%;
  width: 120px;
  height: 120px;
  background: radial-gradient(circle at 30% 30%, color-mix(in srgb, var(--lp-accent) 70%, white), var(--lp-accent));
  box-shadow: 0 18px 40px rgba(0, 0, 0, 0.18);
}

.landing-hero__orb--b {
  bottom: 12%;
  inset-inline-start: 4%;
  width: 70px;
  height: 70px;
  background: radial-gradient(circle at 30% 30%, color-mix(in srgb, var(--lp-secondary) 70%, white), var(--lp-secondary));
  box-shadow: 0 14px 30px rgba(0, 0, 0, 0.18);
  animation-delay: -4s;
}

/* On small screens the orbs sit around the phone, clear of the text. */
@media (max-width: 991px) {
  .landing-hero__orb--a {
    top: auto;
    bottom: 6%;
    inset-inline-end: 6%;
    width: 64px;
    height: 64px;
  }

  .landing-hero__orb--b {
    bottom: 38%;
    inset-inline-start: 3%;
    width: 44px;
    height: 44px;
  }
}

@keyframes landing-float {
  0%, 100% { transform: translateY(0); }
  50% { transform: translateY(-18px); }
}

@media (prefers-reduced-motion: reduce) {
  .landing-hero__orb { animation: none; }
}

.landing-hero__title {
  color: #fff;
  font-weight: 800;
  line-height: 1.12;
  font-size: clamp(2.1rem, 5vw, 3.6rem);
  margin-bottom: 18px;
}

.landing-hero__subtitle {
  max-width: 560px;
  margin: 0 auto 30px;
  color: rgba(255, 255, 255, 0.94);
  font-size: 1.125rem;
  line-height: 1.6;
}

.landing-hero__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 12px;
}

.landing-hero__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 13px 26px;
  border-radius: 999px;
  font-weight: 700;
  font-size: 1rem;
  text-decoration: none;
  cursor: pointer;
  transition: transform 0.15s ease, background 0.15s ease;
}

.landing-hero__btn:hover {
  transform: translateY(-2px);
}

.landing-hero__btn--primary {
  border: 0;
  box-shadow: 0 12px 28px rgba(0, 0, 0, 0.22);
  background: #fff;
  color: var(--lp-primary-dark, #0f766e);
}

.landing-hero__btn--ghost {
  border: 1.5px solid rgba(255, 255, 255, 0.55);
  background: transparent;
  color: #fff;
}

.landing-hero__btn--ghost:hover {
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
}

@media (min-width: 992px) {
  .landing-hero__subtitle {
    margin-inline-start: 0;
    margin-inline-end: auto;
  }

  .landing-hero__actions {
    justify-content: flex-start;
  }
}

@media (max-width: 575px) {
  .landing-hero {
    padding: 120px 0 60px;
  }

  .landing-hero__btn {
    width: 100%;
  }
}
</style>
