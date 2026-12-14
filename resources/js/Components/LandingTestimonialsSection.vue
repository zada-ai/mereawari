<script setup>
defineProps({
  section: { type: Object, required: true },
});

const stars = (value) => {
  const rating = Math.min(5, Math.max(0, parseInt(value, 10) || 0));
  return rating;
};

const initials = (name) => String(name || '?').trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase();
</script>

<template>
  <section v-if="section.items.length" class="landing-testimonials">
    <div class="container">
      <div v-if="section.title || section.subtitle" class="text-center mb-5">
        <h2 v-if="section.title" class="lp-title fw-bolder text-black">{{ section.title }}</h2>
        <p v-if="section.subtitle" class="landing-testimonials__subtitle mx-auto">{{ section.subtitle }}</p>
      </div>

      <div class="row g-4 justify-content-center">
        <div v-for="item in section.items" :key="item.id" class="col-md-6 col-lg-4">
          <figure class="landing-testimonials__card">
            <div v-if="stars(item.value)" class="landing-testimonials__stars" :aria-label="`${stars(item.value)} out of 5`">
              <i v-for="n in 5" :key="n" :class="n <= stars(item.value) ? 'ri-star-fill' : 'ri-star-line'"></i>
            </div>
            <blockquote class="landing-testimonials__quote">{{ item.text }}</blockquote>
            <figcaption class="landing-testimonials__who">
              <img v-if="item.image_url" :src="item.image_url" :alt="item.title" class="landing-testimonials__avatar" />
              <span v-else class="landing-testimonials__avatar landing-testimonials__avatar--initials">{{ initials(item.title) }}</span>
              <span>
                <strong class="d-block">{{ item.title }}</strong>
                <small v-if="item.extra?.role" class="text-muted">{{ item.extra.role }}</small>
              </span>
            </figcaption>
          </figure>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-testimonials {
  padding: 80px 0;
  background: var(--lp-secondary-soft, #fff7ed);
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-testimonials__subtitle {
  max-width: 620px;
  color: #5b6475;
}

.landing-testimonials__card {
  height: 100%;
  margin: 0;
  padding: 28px;
  display: flex;
  flex-direction: column;
  border-radius: 24px;
  background: #fff;
  box-shadow: var(--lp-shadow, 0 8px 24px rgba(15, 23, 42, 0.06));
}

.landing-testimonials__stars {
  margin-bottom: 14px;
  color: var(--lp-accent, #facc15);
  font-size: 1.15rem;
}

.landing-testimonials__quote {
  flex: 1;
  margin: 0 0 22px;
  color: #1f2937;
  line-height: 1.7;
}

.landing-testimonials__who {
  display: flex;
  align-items: center;
  gap: 12px;
  color: #0f172a;
}

.landing-testimonials__avatar {
  width: 46px;
  height: 46px;
  flex-shrink: 0;
  border-radius: 50%;
  object-fit: cover;
}

.landing-testimonials__avatar--initials {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: var(--lp-gradient, var(--accent));
  color: #fff;
  font-weight: 700;
}
</style>
