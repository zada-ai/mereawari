<script setup>
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';
import { computed, reactive, ref } from 'vue';
import LandingHeader from '@/Components/singlelandingheader.vue';
import LandingFooter from '@/Components/singlelandingfooter.vue';

const props = defineProps({
  type: { type: String, required: true },
  page: { type: Object, default: null },
  form: { type: Object, default: null },
  modules: { type: Array, default: () => [] },
});

const isVendor = computed(() => props.type === 'vendor');
const extra = computed(() => props.form?.extra ?? {});
const pageExtra = computed(() => props.page?.extra ?? {});

const label = (key, fallback) => extra.value[key] || fallback;
const title = computed(() => props.page?.title || (isVendor.value ? 'Become a seller' : 'Become a delivery partner'));

const values = reactive({
  name: '',
  phone: '',
  email: '',
  city: '',
  business: '',
  module: '',
  message: '',
  website: '', // honeypot, hidden from people
});

const errors = ref({});
const sending = ref(false);
const sent = ref(false);
const failed = ref(false);

const submit = async () => {
  sending.value = true;
  failed.value = false;
  errors.value = {};

  try {
    await axios.post(`/apply/${props.type}`, values);
    sent.value = true;
    window.scrollTo({ top: 0, behavior: 'smooth' });
    Swal.fire({
      icon: 'success',
      title: label('success_title', 'Thank you!'),
      text: label('success_text', 'Your application has been saved successfully. Our team will contact you soon.'),
      timer: 2500,
      showConfirmButton: false,
    });
  } catch (error) {
    if (error.response?.status === 422) {
      errors.value = error.response.data.errors ?? {};
    } else {
      failed.value = true;
    }
  } finally {
    sending.value = false;
  }
};
</script>

<template>
  <div style="overflow: hidden;">
    <Head :title="title" />

    <section class="apply-hero">
      <LandingHeader />
      <div class="container text-center">
        <h1 class="text-white fw-bolder mb-3">{{ title }}</h1>
        <p v-if="page?.subtitle" class="apply-hero__subtitle mx-auto">{{ page.subtitle }}</p>
      </div>
    </section>

    <section class="apply-body">
      <div class="container">
        <div class="apply-card">
          <div v-if="sent" class="text-center py-4">
            <i class="ri-checkbox-circle-fill apply-card__done"></i>
            <h3 class="mt-3">{{ label('success_title', 'Thank you!') }}</h3>
            <p class="text-muted">{{ label('success_text', 'We have received your application and our team will contact you soon.') }}</p>
            <a href="/" class="btn btn-primary mt-2">{{ label('back_label', 'Back to home') }}</a>
          </div>

          <form v-else novalidate @submit.prevent="submit">
            <div v-if="failed" class="alert alert-danger">{{ label('error_text', 'Something went wrong. Please check the form and try again.') }}</div>

            <div class="mb-3">
              <label class="form-label" for="apply-name">{{ label('name_label', 'Full name') }} <span class="text-danger">*</span></label>
              <input id="apply-name" v-model="values.name" type="text" class="form-control" :class="{ 'is-invalid': errors.name }" autocomplete="name" required />
              <div v-if="errors.name" class="invalid-feedback d-block">{{ errors.name[0] }}</div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label" for="apply-phone">{{ label('phone_label', 'Phone number') }} <span class="text-danger">*</span></label>
                <input id="apply-phone" v-model="values.phone" type="tel" class="form-control" :class="{ 'is-invalid': errors.phone }" autocomplete="tel" required />
                <div v-if="errors.phone" class="invalid-feedback d-block">{{ errors.phone[0] }}</div>
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label" for="apply-email">{{ label('email_label', 'Email address') }}</label>
                <input id="apply-email" v-model="values.email" type="email" class="form-control" :class="{ 'is-invalid': errors.email }" autocomplete="email" />
                <div v-if="errors.email" class="invalid-feedback d-block">{{ errors.email[0] }}</div>
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label" for="apply-city">{{ label('city_label', 'City or area') }}</label>
                <input id="apply-city" v-model="values.city" type="text" class="form-control" :class="{ 'is-invalid': errors.city }" autocomplete="address-level2" />
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label" for="apply-business">{{ pageExtra.business_label || (isVendor ? 'Store name' : 'Vehicle') }}</label>
                <input id="apply-business" v-model="values.business" type="text" class="form-control" :class="{ 'is-invalid': errors.business }" />
              </div>
            </div>

            <div v-if="isVendor && modules.length" class="mb-3">
              <label class="form-label" for="apply-module">{{ label('module_label', 'What will you sell?') }}</label>
              <select id="apply-module" v-model="values.module" class="form-select" :class="{ 'is-invalid': errors.module }">
                <option value=""></option>
                <option v-for="module in modules" :key="module.key" :value="module.key">{{ module.name }}</option>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label" for="apply-message">{{ label('message_label', 'Anything else we should know?') }}</label>
              <textarea id="apply-message" v-model="values.message" rows="4" class="form-control" :class="{ 'is-invalid': errors.message }"></textarea>
            </div>

            <!-- Honeypot: people never see or fill this in -->
            <div class="apply-hp" aria-hidden="true">
              <label>Website<input v-model="values.website" type="text" tabindex="-1" autocomplete="off" /></label>
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100 d-flex align-items-center justify-content-center gap-2" :disabled="sending">
              <span v-if="sending" class="spinner-border spinner-border-sm"></span>
              {{ label('submit_label', 'Send application') }}
            </button>
          </form>
        </div>
      </div>
    </section>

    <LandingFooter />
  </div>
</template>

<style scoped>
.apply-hero {
  background: var(--lp-hero-bg, var(--lp-primary-dark, #0f766e));
  padding: 150px 0 80px;
}

.apply-hero__subtitle {
  max-width: 600px;
  color: rgba(255, 255, 255, 0.8);
  font-size: 1.1rem;
}

.apply-body {
  background: #f6f7fb;
  padding: 0 0 80px;
}

.apply-card {
  position: relative;
  max-width: 720px;
  margin: -40px auto 0;
  padding: 36px;
  border-radius: 20px;
  background: #fff;
  box-shadow: 0 16px 40px rgba(15, 23, 42, 0.1);
}

.apply-card :deep(label),
.apply-card :deep(h3) {
  color: #1f2937 !important;
}

.apply-card :deep(.btn-primary) {
  background-color: var(--lp-primary-dark, #0f766e) !important;
  border-color: var(--lp-primary-dark, #0f766e) !important;
  color: #fff !important;
}

.apply-card :deep(.form-control),
.apply-card :deep(.form-select) {
  /* The admin theme styles every .form-control (dark in dark mode), so this card opts out. */
  background-color: #fff !important;
  border: 1px solid #d1d5db !important;
  color: #1f2937 !important;
}

.apply-card :deep(.form-control:focus),
.apply-card :deep(.form-select:focus) {
  border-color: var(--lp-primary-dark, #0f766e) !important;
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--lp-primary) 28%, transparent);
}

.apply-card :deep(.form-control.is-invalid),
.apply-card :deep(.form-select.is-invalid) {
  border-color: #dc2626 !important;
}

.apply-card :deep(.form-control::placeholder) {
  color: #9ca3af;
}

.apply-card :deep(.invalid-feedback) {
  color: #dc2626;
}

.apply-card__done {
  font-size: 4.5rem;
  color: #16a34a;
}

.apply-hp {
  /* Hidden without off-screen coordinates, which would add sideways scroll in right-to-left pages. */
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  opacity: 0;
  pointer-events: none;
}

@media (max-width: 575px) {
  .apply-card {
    margin-top: -30px;
    padding: 24px 18px;
  }
}
</style>
