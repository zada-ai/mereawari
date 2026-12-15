<script>
import { Head, Link } from '@inertiajs/vue3';
import CustomerLoginForm from '@/Components/CustomerLoginForm.vue';
import '../../../css/pharmacy-customer-theme.css';

export default {
  components: {
    Head,
    Link,
    CustomerLoginForm,
  },
  props: {
    moduleName: {
      type: String,
      default: 'Pharmacy',
    },
    countries: Array,
    default_flag: String,
    default_dial_code: String,
    default_country_id: [String, Number],
    app_for: String,
    enable_firebase_otp: Boolean,
    enable_google_social_login: Boolean,
    enable_facebook_social_login: Boolean,
    enable_apple_social_login: Boolean,
    firebaseConfig: Object,
    flash: Object,
  },
  methods: {
    getPageProps() {
      return this.$page.props;
    },
  },
};
</script>

<template>
  <Head :title="`Sign in — ${moduleName}`" />

  <div class="pharmacy-customer-layout ph-login-page">
    <header class="ph-login-page__header">
      <Link href="/pharmacy-delivery" class="ph-login-page__brand">
        <i class="ri-capsule-fill"></i>
        {{ moduleName }}
      </Link>
    </header>

    <main class="ph-login-page__main">
      <div class="ph-login-page__card">
        <div class="ph-login-page__intro">
          <h1>Sign in</h1>
          <p>Enter your mobile number. OTP will be sent via SMS when enabled.</p>
        </div>

        <CustomerLoginForm
          :get-page-props="getPageProps"
          login-endpoint="/pharmacy-delivery/auth/login"
          register-endpoint="/pharmacy-delivery/auth/register"
          redirect-path="/pharmacy-delivery"
          login-return-path="/pharmacy-delivery/login"
          recaptcha-container-id="pharmacy-login-page-recaptcha"
        />
      </div>
    </main>
  </div>
</template>

<style scoped>
.ph-login-page {
  min-height: 100vh;
  background: var(--ph-bg, #f6faf6);
}

.ph-login-page__header {
  padding: 1rem 1.25rem;
  background: var(--ph-surface, #fff);
  border-bottom: 1px solid var(--ph-border, rgba(15, 23, 42, 0.08));
}

.ph-login-page__brand {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-weight: 800;
  color: var(--ph-text, #111827);
  text-decoration: none;
}

.ph-login-page__main {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem 1rem 3rem;
}

.ph-login-page__card {
  width: 100%;
  max-width: 440px;
  background: var(--ph-surface, #fff);
  border-radius: var(--ph-radius-lg, 20px);
  box-shadow: var(--ph-shadow-lg);
  border: 1px solid var(--ph-border, rgba(15, 23, 42, 0.08));
  padding: 1.75rem;
}

.ph-login-page__intro {
  margin-bottom: 1.5rem;
}

.ph-login-page__intro h1 {
  font-size: 1.5rem;
  font-weight: 800;
  margin: 0 0 0.35rem;
}

.ph-login-page__intro p {
  margin: 0;
  color: var(--ph-text-muted, #6b7280);
  font-size: 0.9rem;
}
</style>
