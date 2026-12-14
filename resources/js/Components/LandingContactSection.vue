<script setup>
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';

const props = defineProps({
  section: { type: Object, required: true },
});

const extra = computed(() => props.section.extra ?? {});
const settings = computed(() => props.section.settings ?? {});
const text = (key, fallback) => extra.value[key] || fallback;

// Contact details; only the ones that have a value are shown.
const details = computed(() => [
  extra.value.address && {
    key: 'address',
    icon: 'ri-map-pin-2-line',
    label: text('address_label', 'Address'),
    value: extra.value.address,
    href: `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(extra.value.address)}`,
    external: true,
  },
  settings.value.phone && {
    key: 'phone',
    icon: 'ri-phone-line',
    label: text('phone_label', 'Phone'),
    value: settings.value.phone,
    href: `tel:${settings.value.phone.replace(/[^+\d]/g, '')}`,
  },
  settings.value.email && {
    key: 'email',
    icon: 'ri-mail-line',
    label: text('email_label', 'Email'),
    value: settings.value.email,
    href: `mailto:${settings.value.email}`,
  },
  settings.value.website && {
    key: 'website',
    icon: 'ri-global-line',
    label: text('website_label', 'Website'),
    value: settings.value.website.replace(/^https?:\/\//, '').replace(/\/$/, ''),
    href: settings.value.website,
    external: true,
  },
  extra.value.hours && {
    key: 'hours',
    icon: 'ri-time-line',
    label: text('hours_label', 'Opening hours'),
    value: extra.value.hours,
  },
].filter(Boolean));

const form = reactive({ name: '', mail: '', subject: '', comments: '', website: '' });
const state = ref('idle'); // idle | sending | sent | invalid | error
const fieldErrors = ref({});

const recaptchaOn = typeof window !== 'undefined' && window.enablerecaptcha == 1 && !!window.recaptchaKey;
const recaptchaBox = ref(null);
let recaptchaId = null;
let recaptchaToken = '';

const loadRecaptcha = () => {
  if (!recaptchaOn) return;

  const render = () => {
    if (recaptchaId !== null || !recaptchaBox.value || !window.grecaptcha?.render) return;
    recaptchaId = window.grecaptcha.render(recaptchaBox.value, {
      sitekey: window.recaptchaKey,
      callback: (token) => { recaptchaToken = token; },
      'expired-callback': () => { recaptchaToken = ''; },
    });
  };

  if (window.grecaptcha?.render) {
    nextTick(render);
    return;
  }

  window.landingRecaptchaReady = render;
  const script = document.createElement('script');
  script.src = 'https://www.google.com/recaptcha/api.js?onload=landingRecaptchaReady&render=explicit';
  script.async = true;
  script.defer = true;
  document.head.appendChild(script);
};

const validEmail = (value) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);

const submit = async () => {
  fieldErrors.value = {};

  const missing = {
    name: !form.name.trim(),
    mail: !validEmail(form.mail.trim()),
    subject: !form.subject.trim(),
    comments: !form.comments.trim(),
  };

  if (Object.values(missing).some(Boolean)) {
    fieldErrors.value = missing;
    state.value = 'invalid';
    return;
  }

  if (recaptchaOn && !recaptchaToken) {
    state.value = 'error';
    return;
  }

  state.value = 'sending';

  try {
    await axios.post('/single-landing-page/contactmessage', {
      name: form.name.trim(),
      mail: form.mail.trim(),
      subject: form.subject.trim(),
      comments: form.comments.trim(),
      website: form.website,
      ...(recaptchaOn ? { recaptchaResponse: recaptchaToken } : {}),
    });

    state.value = 'sent';
    Object.assign(form, { name: '', mail: '', subject: '', comments: '' });

    if (recaptchaOn && window.grecaptcha) {
      window.grecaptcha.reset(recaptchaId);
      recaptchaToken = '';
    }
  } catch (error) {
    if (error.response?.status === 422 && error.response.data?.errors) {
      fieldErrors.value = Object.fromEntries(Object.keys(error.response.data.errors).map((key) => [key, true]));
      state.value = 'invalid';
    } else {
      state.value = 'error';
    }
  }
};

const message = computed(() => ({
  sent: text('success_text', 'Thank you! Your message has been sent.'),
  invalid: text('required_text', 'Please fill in every field with a valid email address.'),
  error: text('error_text', 'Something went wrong. Please try again in a moment.'),
}[state.value] ?? ''));

onMounted(loadRecaptcha);
onBeforeUnmount(() => {
  delete window.landingRecaptchaReady;
});
</script>

<template>
  <section id="contact" class="landing-contact">
    <div class="container">
      <div class="text-center mb-5">
        <h2 v-if="section.title" class="lp-title landing-contact__title">{{ section.title }}</h2>
        <p v-if="section.subtitle" class="landing-contact__subtitle mx-auto">{{ section.subtitle }}</p>
      </div>

      <div class="row g-4 g-lg-5 align-items-stretch">
        <div v-if="details.length" class="col-lg-5">
          <ul class="landing-contact__list">
            <li v-for="detail in details" :key="detail.key" class="landing-contact__detail">
              <span class="landing-contact__icon"><i :class="detail.icon"></i></span>
              <div>
                <span class="landing-contact__label">{{ detail.label }}</span>
                <a v-if="detail.href" :href="detail.href" class="landing-contact__value" :target="detail.external ? '_blank' : undefined" :rel="detail.external ? 'noopener' : undefined">{{ detail.value }}</a>
                <span v-else class="landing-contact__value">{{ detail.value }}</span>
              </div>
            </li>
          </ul>
        </div>

        <div :class="details.length ? 'col-lg-7' : 'col-lg-8 mx-auto'">
          <div class="landing-contact__card">
            <h4 class="landing-contact__form-title">{{ text('form_title', 'Send us a message') }}</h4>

            <form novalidate @submit.prevent="submit">
              <div class="row g-3">
                <div class="col-md-6">
                  <input v-model="form.name" type="text" class="landing-contact__input" :class="{ 'is-invalid': fieldErrors.name }" :placeholder="text('name_placeholder', 'Your name')" :aria-label="text('name_placeholder', 'Your name')" autocomplete="name" />
                </div>
                <div class="col-md-6">
                  <input v-model="form.mail" type="email" class="landing-contact__input" :class="{ 'is-invalid': fieldErrors.mail }" :placeholder="text('email_placeholder', 'Your email')" :aria-label="text('email_placeholder', 'Your email')" autocomplete="email" />
                </div>
                <div class="col-12">
                  <input v-model="form.subject" type="text" class="landing-contact__input" :class="{ 'is-invalid': fieldErrors.subject }" :placeholder="text('subject_placeholder', 'Subject')" :aria-label="text('subject_placeholder', 'Subject')" />
                </div>
                <div class="col-12">
                  <textarea v-model="form.comments" rows="5" class="landing-contact__input" :class="{ 'is-invalid': fieldErrors.comments }" :placeholder="text('message_placeholder', 'How can we help?')" :aria-label="text('message_placeholder', 'How can we help?')"></textarea>
                </div>
              </div>

              <!-- Honeypot: people never see or fill this in -->
              <input v-model="form.website" type="text" class="landing-contact__hp" tabindex="-1" autocomplete="off" aria-hidden="true" />

              <div v-if="recaptchaOn" ref="recaptchaBox" class="mt-3"></div>

              <p v-if="message" class="landing-contact__msg" :class="`is-${state}`" role="status">
                <i :class="state === 'sent' ? 'ri-checkbox-circle-fill' : 'ri-error-warning-fill'"></i>
                {{ message }}
              </p>

              <button type="submit" class="landing-contact__send" :disabled="state === 'sending'">
                <span v-if="state === 'sending'" class="spinner-border spinner-border-sm"></span>
                {{ text('send_label', 'Send message') }}
              </button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-contact {
  padding: 90px 0;
  background: var(--lp-secondary-soft, #fff7ed);
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-contact__title {
  color: #0f172a;
  font-weight: 800;
}

.landing-contact__subtitle {
  max-width: 640px;
  color: #5b6475;
}

.landing-contact__list {
  display: flex;
  flex-direction: column;
  gap: 14px;
  height: 100%;
  margin: 0;
  padding: 0;
  list-style: none;
}

.landing-contact__detail {
  display: flex;
  align-items: center;
  gap: 16px;
  padding: 18px 20px;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.05);
}

.landing-contact__icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  flex-shrink: 0;
  border-radius: 14px;
  background: var(--lp-gradient, var(--accent));
  color: #fff;
  font-size: 1.4rem;
}

.landing-contact__label {
  display: block;
  color: #64748b;
  font-size: 0.8rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.landing-contact__value {
  display: block;
  color: #0f172a;
  font-weight: 600;
  overflow-wrap: anywhere;
  text-decoration: none;
}

a.landing-contact__value:hover {
  color: var(--accent);
}

.landing-contact__card {
  height: 100%;
  padding: 32px;
  border-radius: 28px;
  background: #fff;
  box-shadow: var(--lp-shadow-lift, 0 16px 40px rgba(15, 23, 42, 0.08));
}

.landing-contact__form-title {
  margin-bottom: 20px;
  color: #0f172a;
  font-weight: 700;
}

/* The admin theme styles every form control, so these are set explicitly. */
.landing-contact__input {
  display: block;
  width: 100%;
  padding: 13px 16px;
  border: 1px solid #d1d5db !important;
  border-radius: 12px;
  background-color: #fff !important;
  color: #1f2937 !important;
  font: inherit;
}

.landing-contact__input::placeholder {
  color: #9ca3af;
}

.landing-contact__input:focus {
  outline: none;
  border-color: var(--accent) !important;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--lp-primary) 28%, transparent);
}

.landing-contact__input.is-invalid {
  border-color: #dc2626 !important;
}

.landing-contact__hp {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  opacity: 0;
  pointer-events: none;
}

.landing-contact__msg {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 16px 0 0;
  font-weight: 600;
}

.landing-contact__msg.is-sent {
  color: #15803d;
}

.landing-contact__msg.is-invalid,
.landing-contact__msg.is-error {
  color: #b91c1c;
}

.landing-contact__send {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  margin-top: 18px;
  padding: 14px 32px;
  border: 0;
  border-radius: 999px;
  background: var(--lp-gradient, var(--accent));
  box-shadow: var(--lp-shadow, none);
  color: #fff;
  font-weight: 700;
  cursor: pointer;
}

.landing-contact__send:disabled {
  opacity: 0.7;
}

@media (max-width: 575px) {
  .landing-contact {
    padding: 60px 0;
  }

  .landing-contact__card {
    padding: 24px 18px;
  }

  .landing-contact__send {
    width: 100%;
  }
}
</style>
