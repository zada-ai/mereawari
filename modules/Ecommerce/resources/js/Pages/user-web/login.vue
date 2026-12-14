<script>
import { Head, Link } from '@inertiajs/vue3';
import CustomerLoginForm from '@/Components/CustomerLoginForm.vue';
import '../../../css/ecommerce-customer-theme.css';
import { pinLightTheme, releaseThemeSoon } from '../../lib/theme.js';

export default {
  components: {
    Head,
    Link,
    CustomerLoginForm,
  },
  props: {
    moduleName: {
      type: String,
      default: 'Marketplace',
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
  mounted() {
    pinLightTheme();
  },
  beforeUnmount() {
    releaseThemeSoon();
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

  <div class="ecommerce-customer-layout ec-login-page">
    <header class="ec-login-page__header">
      <Link href="/ecommerce" class="ec-login-page__brand">
        <i class="ri-store-3-fill"></i>
        {{ moduleName }}
      </Link>
    </header>

    <main class="ec-login-page__main">
      <div class="ec-login-page__card">
        <div class="ec-login-page__intro">
          <h1>Sign in</h1>
          <p>Enter your mobile number. OTP will be sent via SMS when enabled.</p>
        </div>

        <CustomerLoginForm
          :get-page-props="getPageProps"
          login-endpoint="/ecommerce/auth/login"
          register-endpoint="/ecommerce/auth/register"
          redirect-path="/ecommerce"
          login-return-path="/ecommerce/login"
          recaptcha-container-id="ecommerce-login-page-recaptcha"
        />
      </div>
    </main>
  </div>
</template>

<style scoped>
.ec-login-page {
  min-height: 100vh;
  background: var(--ec-bg, #f6faf6);
}

.ec-login-page__header {
  padding: 1rem 1.25rem;
  background: var(--ec-surface, #fff);
  border-bottom: 1px solid var(--ec-border, rgba(15, 23, 42, 0.08));
}

.ec-login-page__brand {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-weight: 800;
  color: var(--ec-text, #111827);
  text-decoration: none;
}

.ec-login-page__main {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem 1rem 3rem;
}

.ec-login-page__card {
  width: 100%;
  max-width: 440px;
  background: var(--ec-surface, #fff);
  border-radius: var(--ec-radius-lg, 20px);
  box-shadow: var(--ec-shadow-lg);
  border: 1px solid var(--ec-border, rgba(15, 23, 42, 0.08));
  padding: 1.75rem;
}

.ec-login-page__intro {
  margin-bottom: 1.5rem;
}

.ec-login-page__intro h1 {
  font-size: 1.5rem;
  font-weight: 800;
  margin: 0 0 0.35rem;
}

.ec-login-page__intro p {
  margin: 0;
  color: var(--ec-text-muted, #6b7280);
  font-size: 0.9rem;
}
</style>
