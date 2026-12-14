<script>
import { Head, Link } from '@inertiajs/vue3';
import CustomerLoginForm from '@/Components/CustomerLoginForm.vue';
import '../../../css/food-customer-theme.css';

export default {
  components: {
    Head,
    Link,
    CustomerLoginForm,
  },
  props: {
    moduleName: {
      type: String,
      default: 'Food Delivery',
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

  <div class="food-login-page">
    <header class="food-login-page__header">
      <Link href="/food-delivery" class="food-login-page__brand">
        <i class="ri-restaurant-2-line"></i>
        {{ moduleName }}
      </Link>
    </header>

    <main class="food-login-page__main">
      <div class="food-login-page__card">
        <div class="food-login-page__intro">
          <h1>Sign in</h1>
          <p>Enter your mobile number. OTP will be sent via SMS when enabled.</p>
        </div>

        <CustomerLoginForm
          :get-page-props="getPageProps"
          login-endpoint="/food-delivery/auth/login"
          register-endpoint="/food-delivery/auth/register"
          redirect-path="/food-delivery"
          login-return-path="/food-delivery/login"
          recaptcha-container-id="food-login-page-recaptcha"
        />
      </div>
    </main>
  </div>
</template>

<style scoped>
.food-login-page {
  min-height: 100vh;
  background: var(--fd-bg, #f8f9fc);
}

.food-login-page__header {
  padding: 1rem 1.25rem;
  background: var(--fd-surface, #fff);
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
}

.food-login-page__brand {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-weight: 800;
  color: var(--fd-text, #111827);
  text-decoration: none;
}

.food-login-page__main {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem 1rem 3rem;
}

.food-login-page__card {
  width: 100%;
  max-width: 440px;
  background: var(--fd-surface, #fff);
  border-radius: var(--fd-radius-lg, 20px);
  box-shadow: var(--fd-shadow-lg);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  padding: 1.75rem;
}

.food-login-page__intro {
  margin-bottom: 1.5rem;
}

.food-login-page__intro h1 {
  font-size: 1.5rem;
  font-weight: 800;
  margin: 0 0 0.35rem;
}

.food-login-page__intro p {
  margin: 0;
  color: var(--fd-text-muted, #6b7280);
  font-size: 0.9rem;
}
</style>
