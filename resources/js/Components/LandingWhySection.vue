<script setup>
import { computed } from 'vue';

const props = defineProps({
  section: { type: Object, required: true },
});

const image = computed(() => props.section.images?.why_image ?? null);

const numbered = computed(() => props.section.items.map((item, index) => ({ ...item, number: String(index + 1).padStart(2, '0') })));

// With a picture the reasons go on both sides of it (1, 3, 5 left; 2, 4, 6 right).
const left = computed(() => numbered.value.filter((_, index) => index % 2 === 0));
const right = computed(() => numbered.value.filter((_, index) => index % 2 === 1));
</script>

<template>
  <section v-if="section.items.length" class="landing-why">
    <div class="container">
      <h2 v-if="section.title" class="lp-title landing-why__title">{{ section.title }}</h2>

      <div v-if="image" class="row align-items-center g-4">
        <div class="col-lg-4 order-2 order-lg-1 d-flex flex-column gap-4">
          <div v-for="item in left" :key="item.id" class="landing-why__card">
            <span class="landing-why__number">{{ item.number }}</span>
            <div>
              <h5 class="landing-why__heading">{{ item.title }}</h5>
              <p v-if="item.text" class="landing-why__text">{{ item.text }}</p>
            </div>
          </div>
        </div>

        <div class="col-lg-4 order-1 order-lg-2 text-center">
          <img :src="image" :alt="section.title" loading="lazy" decoding="async" class="landing-why__phone" />
        </div>

        <div class="col-lg-4 order-3 d-flex flex-column gap-4">
          <div v-for="item in right" :key="item.id" class="landing-why__card">
            <span class="landing-why__number">{{ item.number }}</span>
            <div>
              <h5 class="landing-why__heading">{{ item.title }}</h5>
              <p v-if="item.text" class="landing-why__text">{{ item.text }}</p>
            </div>
          </div>
        </div>
      </div>

      <div v-else class="row g-4 justify-content-center">
        <div v-for="item in numbered" :key="item.id" class="col-md-6">
          <div class="landing-why__card h-100">
            <span class="landing-why__number">{{ item.number }}</span>
            <div>
              <h5 class="landing-why__heading">{{ item.title }}</h5>
              <p v-if="item.text" class="landing-why__text">{{ item.text }}</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-why {
  padding: 80px 0;
  background: linear-gradient(180deg, #fff 0%, var(--lp-primary-soft, #f0fdfa) 100%);
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-why__title {
  margin-bottom: 48px;
  text-align: center;
  color: #0f172a;
  font-weight: 800;
}

.landing-why__card {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  padding: 22px;
  border-radius: 22px;
  background: #fff;
  box-shadow: var(--lp-shadow, 0 8px 24px rgba(15, 23, 42, 0.05));
}

.landing-why__number {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 46px;
  height: 46px;
  flex-shrink: 0;
  border-radius: 14px;
  background: var(--lp-gradient, var(--accent));
  color: #fff;
  font-weight: 800;
  letter-spacing: 0.02em;
}

.landing-why__heading {
  margin-bottom: 4px;
  color: #0f172a;
  font-weight: 700;
}

.landing-why__text {
  margin: 0;
  color: #5b6475;
  line-height: 1.6;
}

.landing-why__phone {
  width: min(100%, 300px);
  height: auto;
  filter: drop-shadow(0 24px 36px rgba(15, 23, 42, 0.25));
}

@media (max-width: 991px) {
  .landing-why {
    padding: 60px 0;
  }

  .landing-why__title {
    margin-bottom: 32px;
  }
}
</style>
