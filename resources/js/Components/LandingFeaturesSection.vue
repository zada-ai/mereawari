<script setup>
defineProps({
  section: { type: Object, required: true },
});
</script>

<template>
  <section v-if="section.items.length" class="landing-features">
    <div class="container">
      <div v-if="section.title || section.subtitle" class="text-center mb-5">
        <h2 v-if="section.title" class="lp-title fw-bolder text-black">{{ section.title }}</h2>
        <p v-if="section.subtitle" class="landing-features__subtitle mx-auto">{{ section.subtitle }}</p>
      </div>

      <div class="row g-4 justify-content-center">
        <div v-for="(item, index) in section.items" :key="item.id" class="col-md-6 col-lg-4">
          <div class="landing-features__card" :class="`tone-${index % 4}`">
            <span class="landing-features__icon">
              <img v-if="item.image_url" :src="item.image_url" :alt="item.title" />
              <i v-else :class="item.icon || 'ri-star-line'"></i>
            </span>
            <h5 class="landing-features__title">{{ item.title }}</h5>
            <p v-if="item.text" class="landing-features__text">{{ item.text }}</p>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-features {
  padding: 80px 0;
  background: #fff;
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-features__subtitle {
  max-width: 640px;
  color: #5b6475;
}

.landing-features__card {
  position: relative;
  height: 100%;
  padding: 28px;
  border: 1px solid rgba(15, 23, 42, 0.06);
  border-top: 4px solid var(--tone);
  border-radius: 22px;
  background: #fff;
  box-shadow: var(--lp-shadow, 0 8px 24px rgba(15, 23, 42, 0.06));
  transition: transform 0.15s ease, box-shadow 0.15s ease;
}

.landing-features__card:hover {
  transform: translateY(-4px);
  box-shadow: var(--lp-shadow-lift, 0 14px 30px rgba(15, 23, 42, 0.12));
}

.tone-0 { --tone: var(--lp-primary, #0d9488); }
.tone-1 { --tone: var(--lp-secondary, #f97316); }
.tone-2 { --tone: color-mix(in srgb, var(--lp-accent, #facc15) 70%, #b45309); }
.tone-3 { --tone: #0ea5e9; }

.landing-features__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 58px;
  height: 58px;
  margin-bottom: 18px;
  border-radius: 18px;
  background: color-mix(in srgb, var(--tone) 14%, white);
  color: var(--tone);
  font-size: 1.7rem;
  overflow: hidden;
}

.landing-features__icon img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.landing-features__title {
  color: #0f172a;
  font-weight: 700;
}

.landing-features__text {
  margin: 0;
  color: #5b6475;
}
</style>
