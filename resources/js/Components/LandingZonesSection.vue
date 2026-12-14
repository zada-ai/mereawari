<script setup>
import { computed, ref } from 'vue';
import axios from 'axios';

const props = defineProps({
  section: { type: Object, required: true },
});

const zones = computed(() => props.section.data?.zones ?? []);
const extra = computed(() => props.section.extra ?? {});

const state = ref('idle'); // idle | locating | covered | not_covered | error

const message = computed(() => ({
  covered: extra.value.covered_text || 'Great news, we deliver to your location!',
  not_covered: extra.value.not_covered_text || 'We do not deliver here yet, but we are growing.',
  error: extra.value.locate_error_text || 'We could not read your location. Please allow location access and try again.',
}[state.value] ?? ''));

const check = () => {
  if (!navigator.geolocation) {
    state.value = 'error';
    return;
  }

  state.value = 'locating';

  navigator.geolocation.getCurrentPosition(
    async ({ coords }) => {
      try {
        const { data } = await axios.post('/landing/check-area', { lat: coords.latitude, lng: coords.longitude });
        state.value = data.covered ? 'covered' : 'not_covered';
      } catch (error) {
        state.value = 'error';
      }
    },
    () => {
      state.value = 'error';
    },
    { timeout: 10000 }
  );
};
</script>

<template>
  <section v-if="zones.length" id="zones" class="landing-zones">
    <div class="container">
      <div class="row align-items-center g-5">
        <div class="col-lg-6">
          <h2 v-if="section.title" class="lp-title fw-bolder text-black">{{ section.title }}</h2>
          <p v-if="section.subtitle" class="landing-zones__subtitle">{{ section.subtitle }}</p>

          <div class="landing-zones__chips">
            <span v-for="zone in zones" :key="zone" class="landing-zones__chip">
              <i class="ri-map-pin-2-fill"></i>{{ zone }}
            </span>
          </div>

          <button v-if="extra.check_label" type="button" class="landing-zones__check" :disabled="state === 'locating'" @click="check">
            <span v-if="state === 'locating'" class="spinner-border spinner-border-sm"></span>
            <i v-else class="ri-focus-3-line"></i>
            {{ extra.check_label }}
          </button>

          <p v-if="message" class="landing-zones__result" :class="`is-${state}`" role="status">
            <i :class="state === 'covered' ? 'ri-checkbox-circle-fill' : state === 'not_covered' ? 'ri-information-fill' : 'ri-error-warning-fill'"></i>
            {{ message }}
          </p>
        </div>

        <div class="col-lg-6 text-center">
          <div class="landing-zones__art"><i class="ri-map-2-line"></i></div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-zones {
  padding: 80px 0;
  background: #fff;
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-zones__subtitle {
  color: #5b6475;
  font-size: 1.05rem;
}

.landing-zones__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin: 22px 0 26px;
}

.landing-zones__chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 9px 18px;
  border-radius: 999px;
  background: var(--lp-primary-soft, #f0fdfa);
  border: 1px solid var(--lp-primary-mid, #c8f0eb);
  color: #0f172a;
  font-weight: 600;
}

.landing-zones__chip i {
  color: var(--accent);
}

.landing-zones__check {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 13px 28px;
  border: 0;
  border-radius: 999px;
  background: var(--accent);
  color: #fff;
  font-weight: 700;
  cursor: pointer;
}

.landing-zones__check:disabled {
  opacity: 0.7;
}

.landing-zones__result {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 18px 0 0;
  font-weight: 600;
}

.landing-zones__result.is-covered {
  color: #15803d;
}

.landing-zones__result.is-not_covered {
  color: #b45309;
}

.landing-zones__result.is-error {
  color: #b91c1c;
}

.landing-zones__art {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: min(100%, 360px);
  aspect-ratio: 1;
  border-radius: 50%;
  background: radial-gradient(closest-side, color-mix(in srgb, var(--accent) 16%, white), transparent);
  color: var(--accent);
  font-size: 9rem;
}
</style>
