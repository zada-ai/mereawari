<script setup>
import { computed } from 'vue';

const props = defineProps({
  section: { type: Object, required: true },
});

const extra = computed(() => props.section.extra ?? {});
const settings = computed(() => props.section.settings ?? {});
const images = computed(() => props.section.images ?? {});

// Only real web links are used for the buttons.
const safe = (url) => (/^https?:\/\//i.test(url || '') ? url : '');

const groups = computed(() => [
  { key: 'user', label: extra.value.user_label, ios: safe(settings.value.user_ios), android: safe(settings.value.user_android) },
  { key: 'driver', label: extra.value.driver_label, ios: safe(settings.value.driver_ios), android: safe(settings.value.driver_android) },
].filter((group) => group.ios || group.android));

const hasImages = computed(() => !!(images.value.image_main || images.value.image_second));
</script>

<template>
  <section v-if="groups.length || section.title" id="apps" class="landing-apps">
    <div class="container">
      <div class="landing-apps__card">
        <span class="landing-apps__orb" aria-hidden="true"></span>

        <div class="row align-items-center g-5 position-relative">
          <div :class="hasImages ? 'col-lg-6' : 'col-lg-10 mx-auto text-center'">
            <h2 v-if="section.title" class="landing-apps__title">{{ section.title }}</h2>
            <p v-if="section.subtitle" class="landing-apps__text">{{ section.subtitle }}</p>

            <div v-for="group in groups" :key="group.key" class="landing-apps__group">
              <h6 v-if="group.label" class="landing-apps__label">{{ group.label }}</h6>
              <div class="landing-apps__stores" :class="{ 'justify-content-center': !hasImages }">
                <a v-if="group.ios" :href="group.ios" target="_blank" rel="noopener" class="landing-apps__store">
                  <i class="ri-apple-fill"></i>
                  <span>App Store</span>
                </a>
                <a v-if="group.android" :href="group.android" target="_blank" rel="noopener" class="landing-apps__store">
                  <i class="ri-google-play-fill"></i>
                  <span>Google Play</span>
                </a>
              </div>
            </div>
          </div>

          <div v-if="hasImages" class="col-lg-6">
            <div class="landing-apps__phones">
              <img v-if="images.image_main" :src="images.image_main" :alt="section.title" loading="lazy" decoding="async" class="landing-apps__phone landing-apps__phone--main" />
              <img v-if="images.image_second" :src="images.image_second" alt="" loading="lazy" decoding="async" class="landing-apps__phone landing-apps__phone--second" />
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-apps {
  padding: 70px 0;
  background: #fff;
}

.landing-apps__card {
  position: relative;
  padding: 48px 52px;
  border-radius: 32px;
  background: var(--lp-hero-bg, var(--lp-primary-dark, #0f766e));
  box-shadow: var(--lp-shadow-lift, none);
  overflow: hidden;
}

.landing-apps__orb {
  position: absolute;
  top: -60px;
  inset-inline-end: -40px;
  width: 200px;
  height: 200px;
  border-radius: 50%;
  background: radial-gradient(circle at 30% 30%, color-mix(in srgb, var(--lp-secondary, #f97316) 70%, white), var(--lp-secondary, #f97316));
  opacity: 0.35;
  pointer-events: none;
}

.landing-apps__title {
  margin-bottom: 12px;
  color: #fff;
  font-weight: 800;
}

.landing-apps__text {
  max-width: 460px;
  margin-bottom: 28px;
  color: rgba(255, 255, 255, 0.94);
  line-height: 1.7;
}

.landing-apps__group + .landing-apps__group {
  margin-top: 22px;
}

.landing-apps__label {
  margin-bottom: 10px;
  color: #fff;
  font-weight: 700;
}

.landing-apps__stores {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

/* A fixed light button: it must stay readable whatever the admin theme does to .btn classes. */
.landing-apps__store {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  padding: 11px 22px;
  border-radius: 14px;
  background: #fff;
  color: #0f172a;
  font-weight: 700;
  text-decoration: none;
  box-shadow: 0 10px 22px rgba(0, 0, 0, 0.18);
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.landing-apps__store i {
  font-size: 1.5rem;
  line-height: 1;
}

.landing-apps__store:hover {
  transform: translateY(-2px);
  color: #0f172a;
  box-shadow: 0 14px 28px rgba(0, 0, 0, 0.24);
}

.landing-apps__phones {
  position: relative;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  gap: 18px;
  min-height: 260px;
}

.landing-apps__phone {
  display: block;
  height: auto;
  filter: drop-shadow(0 22px 30px rgba(0, 0, 0, 0.28));
}

.landing-apps__phone--main {
  width: min(52%, 250px);
}

.landing-apps__phone--second {
  width: min(40%, 190px);
}

@media (max-width: 991px) {
  .landing-apps__card {
    padding: 36px 26px;
    text-align: center;
  }

  .landing-apps__text {
    margin-inline: auto;
  }

  .landing-apps__stores {
    justify-content: center;
  }
}

@media (max-width: 575px) {
  .landing-apps__store {
    width: 100%;
    justify-content: center;
  }
}
</style>
