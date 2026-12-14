<script setup>
import { computed } from 'vue';

const props = defineProps({
  section: { type: Object, required: true },
});

const extra = computed(() => props.section.extra ?? {});
const image = computed(() => props.section.images?.about_image ?? null);
</script>

<template>
  <section v-if="section.title || section.subtitle || section.items.length" id="about" class="landing-about">
    <div class="container">
      <div class="row align-items-center g-5">
        <div v-if="image" class="col-lg-6">
          <div class="landing-about__media">
            <img :src="image" :alt="section.title" loading="lazy" decoding="async" class="landing-about__img" />
          </div>
        </div>

        <div :class="image ? 'col-lg-6' : 'col-lg-10 mx-auto text-center'">
          <span v-if="extra.eyebrow" class="landing-about__eyebrow">{{ extra.eyebrow }}</span>
          <h2 v-if="section.title" class="lp-title landing-about__title">{{ section.title }}</h2>
          <p v-if="section.subtitle" class="landing-about__text">{{ section.subtitle }}</p>

          <div v-if="section.items.length" class="row g-3 landing-about__highlights" :class="{ 'justify-content-center': !image }">
            <div v-for="item in section.items" :key="item.id" class="col-sm-6">
              <div class="landing-about__item">
                <span class="landing-about__icon">
                  <img v-if="item.image_url" :src="item.image_url" :alt="item.title" />
                  <i v-else :class="item.icon || 'ri-checkbox-circle-line'"></i>
                </span>
                <div class="text-start">
                  <strong class="landing-about__item-title">{{ item.title }}</strong>
                  <p v-if="item.text" class="landing-about__item-text">{{ item.text }}</p>
                </div>
              </div>
            </div>
          </div>

          <a v-if="extra.cta_label" href="#contact" class="landing-about__cta">
            {{ extra.cta_label }}
            <i class="ri-arrow-right-line"></i>
          </a>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-about {
  padding: 90px 0;
  background: #fff;
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-about__media {
  position: relative;
  padding: 0 18px 18px 0;
}

/* A soft offset block behind the picture. */
.landing-about__media::before {
  content: "";
  position: absolute;
  inset: 24px 0 0 24px;
  border-radius: 28px;
  background: var(--lp-secondary-mid, #fed7aa);
}

.landing-about__img {
  position: relative;
  display: block;
  width: 100%;
  height: auto;
  border-radius: 28px;
  box-shadow: 0 24px 50px rgba(15, 23, 42, 0.16);
}

.landing-about__eyebrow {
  display: inline-block;
  margin-bottom: 14px;
  padding: 6px 16px;
  border-radius: 999px;
  background: var(--lp-primary-soft, #f0fdfa);
  border: 1px solid var(--lp-primary-mid, #c8f0eb);
  color: var(--lp-primary-dark, #0f766e);
  font-size: 0.85rem;
  font-weight: 700;
  letter-spacing: 0.02em;
}

.landing-about__title {
  margin-bottom: 18px;
  color: #0f172a;
  font-weight: 800;
}

.landing-about__text {
  margin-bottom: 28px;
  color: #5b6475;
  font-size: 1.05rem;
  line-height: 1.8;
}

.landing-about__highlights {
  margin-bottom: 30px;
}

.landing-about__item {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  height: 100%;
  padding: 16px;
  border: 1px solid rgba(15, 23, 42, 0.06);
  border-radius: 18px;
  background: #fff;
  box-shadow: var(--lp-shadow, none);
}

.landing-about__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 44px;
  height: 44px;
  flex-shrink: 0;
  border-radius: 12px;
  background: var(--lp-gradient, var(--accent));
  color: #fff;
  font-size: 1.4rem;
  overflow: hidden;
}

.landing-about__icon img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.landing-about__item-title {
  display: block;
  margin-bottom: 2px;
  color: #0f172a;
}

.landing-about__item-text {
  margin: 0;
  color: #5b6475;
  font-size: 0.92rem;
  line-height: 1.55;
}

.landing-about__cta {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 13px 28px;
  border-radius: 999px;
  background: var(--lp-gradient, var(--accent));
  box-shadow: var(--lp-shadow, none);
  color: #fff;
  font-weight: 700;
  text-decoration: none;
}

.landing-about__cta:hover {
  opacity: 0.9;
  color: #fff;
}

@media (max-width: 991px) {
  .landing-about {
    padding: 60px 0;
  }
}
</style>
