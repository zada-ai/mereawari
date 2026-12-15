<script>
import { Head, Link } from '@inertiajs/vue3';
import CustomerLoginForm from '@/Components/CustomerLoginForm.vue';
import '../../../css/grocery-customer-theme.css';

export default {
  components: {
    Head,
    Link,
    CustomerLoginForm,
  },
  props: {
    moduleName: {
      type: String,
      default: 'Grocery',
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

  <div class="grocery-customer-layout gc-login-page">
    <header class="gc-login-page__header">
      <Link href="/grocery-delivery" class="gc-login-page__brand">
        <i class="ri-shopping-basket-2-fill"></i>
        {{ moduleName }}
      </Link>
    </header>

    <main class="gc-login-page__main">
      <div class="gc-login-page__card">
        <div class="gc-login-page__intro">
          <h1>Sign in</h1>
          <p>Enter your mobile number. OTP will be sent via SMS when enabled.</p>
        </div>

        <CustomerLoginForm
          :get-page-props="getPageProps"
          login-endpoint="/grocery-delivery/auth/login"
          register-endpoint="/grocery-delivery/auth/register"
          redirect-path="/grocery-delivery"
          login-return-path="/grocery-delivery/login"
          recaptcha-container-id="grocery-login-page-recaptcha"
        />
      </div>
    </main>
  </div>
</template>

<style scoped>
.gc-login-page {
  min-height: 100vh;
  background: var(--gc-bg, #f6faf6);
}

.gc-login-page__header {
  padding: 1rem 1.25rem;
  background: var(--gc-surface, #fff);
  border-bottom: 1px solid var(--gc-border, rgba(15, 23, 42, 0.08));
}

.gc-login-page__brand {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-weight: 800;
  color: var(--gc-text, #111827);
  text-decoration: none;
}

.gc-login-page__main {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem 1rem 3rem;
}

.gc-login-page__card {
  width: 100%;
  max-width: 440px;
  background: var(--gc-surface, #fff);
  border-radius: var(--gc-radius-lg, 20px);
  box-shadow: var(--gc-shadow-lg);
  border: 1px solid var(--gc-border, rgba(15, 23, 42, 0.08));
  padding: 1.75rem;
}

.gc-login-page__intro {
  margin-bottom: 1.5rem;
}

.gc-login-page__intro h1 {
  font-size: 1.5rem;
  font-weight: 800;
  margin: 0 0 0.35rem;
}

.gc-login-page__intro p {
  margin: 0;
  color: var(--gc-text-muted, #6b7280);
  font-size: 0.9rem;
}
</style>
