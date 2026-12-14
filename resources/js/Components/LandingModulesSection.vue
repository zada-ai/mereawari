<script setup>
import { computed, ref, watch } from 'vue';
import PhoneMockup from '@/Components/PhoneMockup.vue';

const props = defineProps({
  modules: { type: Array, default: () => [] },
  title: { type: String, default: '' },
  para: { type: String, default: '' },
  comingSoon: { type: String, default: '' },
});

const activeKey = ref(props.modules[0]?.key ?? null);

watch(() => props.modules, (modules) => {
  if (!modules.some((module) => module.key === activeKey.value)) activeKey.value = modules[0]?.key ?? null;
});

const active = computed(() => props.modules.find((module) => module.key === activeKey.value) ?? props.modules[0] ?? null);
const heading = computed(() => props.title || 'What do you need today?');
const badge = computed(() => props.comingSoon || 'Coming soon');
const screens = computed(() => (active.value?.screenshot_url ? [{ url: active.value.screenshot_url, alt: active.value.name }] : []));

const onKeydown = (event) => {
  const keys = props.modules.map((module) => module.key);
  const index = keys.indexOf(activeKey.value);

  if (event.key === 'ArrowRight') activeKey.value = keys[(index + 1) % keys.length];
  if (event.key === 'ArrowLeft') activeKey.value = keys[(index - 1 + keys.length) % keys.length];
};
</script>

<template>
  <section v-if="modules.length" id="modules" class="landing-modules">
    <div class="container">
      <div class="text-center mb-4">
        <h2 class="lp-title fw-bolder text-black">{{ heading }}</h2>
        <p v-if="para" class="landing-modules__para mx-auto">{{ para }}</p>
      </div>

      <div class="landing-modules__tabs" role="tablist" @keydown="onKeydown">
        <button
          v-for="module in modules"
          :key="module.key"
          type="button"
          role="tab"
          class="landing-modules__tab"
          :class="{ 'is-active': module.key === activeKey }"
          :aria-selected="module.key === activeKey"
          :tabindex="module.key === activeKey ? 0 : -1"
          @click="activeKey = module.key"
        >
          <i :class="module.icon || 'ri-apps-2-line'"></i>
          <span>{{ module.name }}</span>
        </button>
      </div>

      <div v-if="active" :key="active.key" class="landing-modules__panel row align-items-center g-5" role="tabpanel">
        <div class="col-lg-6 order-2 order-lg-1">
          <h2 class="landing-modules__name">{{ active.name }}</h2>
          <p v-if="active.tagline" class="landing-modules__tagline">{{ active.tagline }}</p>

          <ol v-if="active.steps.length" class="landing-modules__steps">
            <li v-for="(step, index) in active.steps" :key="index">
              <span class="landing-modules__step-no">{{ index + 1 }}</span>
              <div>
                <strong>{{ step.title }}</strong>
                <p v-if="step.text" class="mb-0">{{ step.text }}</p>
              </div>
            </li>
          </ol>

          <a v-if="active.ready && active.url" :href="active.url" class="landing-modules__cta">
            {{ active.cta_label || active.name }}
            <i class="ri-arrow-right-line"></i>
          </a>
          <span v-else-if="active.coming_soon" class="landing-modules__badge">{{ badge }}</span>
        </div>

        <div class="col-lg-6 order-1 order-lg-2 text-center">
          <PhoneMockup :screens="screens" :framed="!active.screenshot_is_mockup" :fallback-icon="active.icon || 'ri-apps-2-line'" :fallback-label="active.name" />
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-modules {
  position: relative;
  padding: 90px 0;
  overflow: hidden;
  background: var(--lp-primary-soft, #f0fdfa);
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-modules::before {
  content: "";
  position: absolute;
  top: -120px;
  inset-inline-end: -120px;
  width: 380px;
  height: 380px;
  border-radius: 50%;
  background: radial-gradient(closest-side, var(--lp-secondary-mid, #fed7aa), transparent);
  opacity: 0.7;
  pointer-events: none;
}

.landing-modules .container {
  position: relative;
}

.landing-modules__para {
  max-width: 640px;
  color: #5b6475;
}

.landing-modules__tabs {
  display: flex;
  gap: 10px;
  margin: 0 auto 48px;
  padding: 4px;
  overflow-x: auto;
  justify-content: center;
  scrollbar-width: none;
}

.landing-modules__tabs::-webkit-scrollbar {
  display: none;
}

.landing-modules__tab {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
  padding: 11px 22px;
  border: 1.5px solid rgba(15, 23, 42, 0.12);
  border-radius: 999px;
  background: #fff;
  color: #0f172a;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;
}

.landing-modules__tab:hover {
  border-color: var(--accent);
}

.landing-modules__tab.is-active {
  background: var(--lp-gradient, var(--accent));
  border-color: transparent;
  box-shadow: var(--lp-shadow, none);
  color: #fff;
}

.landing-modules__tab i {
  font-size: 1.2rem;
}

.landing-modules__panel {
  animation: landing-modules-in 0.35s ease;
}

@keyframes landing-modules-in {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
  to {
    opacity: 1;
    transform: none;
  }
}

.landing-modules__name {
  color: #0f172a;
  font-weight: 800;
}

.landing-modules__tagline {
  color: #5b6475;
  font-size: 1.1rem;
}

.landing-modules__steps {
  list-style: none;
  padding: 0;
  margin: 24px 0 30px;
}

.landing-modules__steps li {
  display: flex;
  gap: 14px;
  margin-bottom: 16px;
}

.landing-modules__steps strong {
  color: #0f172a;
}

.landing-modules__steps p {
  color: #5b6475;
}

.landing-modules__step-no {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  flex-shrink: 0;
  border-radius: 50%;
  background: var(--lp-gradient, var(--accent));
  color: #fff;
  font-size: 0.8rem;
  font-weight: 700;
}

.landing-modules__cta {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 12px 26px;
  border-radius: 999px;
  box-shadow: var(--lp-shadow, none);
  background: var(--lp-gradient, var(--accent));
  color: #fff;
  font-weight: 700;
  text-decoration: none;
}

.landing-modules__cta:hover {
  opacity: 0.9;
  color: #fff;
}

.landing-modules__badge {
  display: inline-block;
  padding: 8px 18px;
  border-radius: 999px;
  background: #e5e7eb;
  color: #5b6475;
  font-size: 0.85rem;
  font-weight: 600;
}

@media (max-width: 991px) {
  .landing-modules {
    padding: 60px 0;
  }

  .landing-modules__tabs {
    justify-content: flex-start;
  }
}
</style>
