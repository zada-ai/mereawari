<script setup>
import axios from 'axios';
import { computed, ref } from 'vue';

const props = defineProps({
  section: { type: Object, required: true },
});

const extra = computed(() => props.section.extra ?? {});
const email = ref('');
const website = ref(''); // honeypot
const state = ref('idle'); // idle | sending | done | invalid | error

const message = computed(() => ({
  done: extra.value.success_text || 'Thanks for subscribing!',
  invalid: extra.value.invalid_text || 'Please enter a valid email address.',
  error: extra.value.invalid_text || 'Please enter a valid email address.',
}[state.value] ?? ''));

const subscribe = async () => {
  state.value = 'sending';

  try {
    await axios.post('/landing/newsletter', { email: email.value, website: website.value });
    state.value = 'done';
    email.value = '';
  } catch (error) {
    state.value = error.response?.status === 422 ? 'invalid' : 'error';
  }
};
</script>

<template>
  <section v-if="section.title" class="landing-newsletter">
    <div class="container">
      <div class="landing-newsletter__box">
        <div class="landing-newsletter__copy">
          <h2 class="landing-newsletter__title">{{ section.title }}</h2>
          <p v-if="section.subtitle" class="landing-newsletter__subtitle">{{ section.subtitle }}</p>
        </div>

        <form class="landing-newsletter__form" novalidate @submit.prevent="subscribe">
          <div class="landing-newsletter__row">
            <input v-model="email" type="email" class="landing-newsletter__input" :placeholder="extra.placeholder || 'Your email address'" :aria-label="extra.placeholder || 'Email'" required />
            <button type="submit" class="landing-newsletter__btn" :disabled="state === 'sending'">{{ extra.button_label || 'Subscribe' }}</button>
          </div>
          <input v-model="website" type="text" class="landing-newsletter__hp" tabindex="-1" autocomplete="off" aria-hidden="true" />
          <p v-if="message" class="landing-newsletter__msg" :class="{ 'is-ok': state === 'done' }" role="status">{{ message }}</p>
        </form>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-newsletter {
  padding: 60px 0;
  background: #fff;
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-newsletter__box {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 24px;
  padding: 40px 44px;
  border-radius: 28px;
  border: 1px solid var(--lp-primary-mid, #c8f0eb);
  background: linear-gradient(120deg, var(--lp-primary-soft, #f0fdfa), var(--lp-secondary-soft, #fff7ed));
}

.landing-newsletter__copy {
  flex: 1 1 320px;
}

.landing-newsletter__title {
  margin: 0 0 6px;
  color: #0f172a;
  font-weight: 800;
}

.landing-newsletter__subtitle {
  margin: 0;
  color: #5b6475;
}

.landing-newsletter__form {
  position: relative;
  flex: 1 1 380px;
}

.landing-newsletter__row {
  display: flex;
  gap: 10px;
}

.landing-newsletter__input {
  flex: 1;
  min-width: 0;
  padding: 14px 20px;
  border: 1.5px solid rgba(15, 23, 42, 0.12);
  border-radius: 999px;
  background: #fff;
  color: #0f172a;
}

.landing-newsletter__input:focus {
  outline: none;
  border-color: var(--accent);
}

.landing-newsletter__btn {
  padding: 14px 28px;
  border: 0;
  border-radius: 999px;
  background: var(--lp-gradient, var(--accent));
  box-shadow: var(--lp-shadow, none);
  color: #fff;
  font-weight: 700;
  cursor: pointer;
}

.landing-newsletter__btn:disabled {
  opacity: 0.7;
}

.landing-newsletter__hp {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  opacity: 0;
  pointer-events: none;
}

.landing-newsletter__msg {
  margin: 10px 0 0 12px;
  color: #b45309;
  font-weight: 600;
}

.landing-newsletter__msg.is-ok {
  color: #15803d;
}

@media (max-width: 575px) {
  .landing-newsletter__box {
    padding: 28px 22px;
  }

  .landing-newsletter__row {
    flex-direction: column;
  }
}
</style>
