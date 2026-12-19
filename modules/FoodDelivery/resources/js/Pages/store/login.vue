<script>
import '../../../css/store-portal-theme.css';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { ref } from 'vue';
import StorePortalPreferences from '../../Components/StorePortalPreferences.vue';
import SpFormField from '../../Components/store-ui/SpFormField.vue';
import SpButton from '../../Components/store-ui/SpButton.vue';

export default {
  components: { Head, StorePortalPreferences, SpFormField, SpButton },
  props: {
    moduleName: String,
  },
  setup() {
    const form = ref({ email: '', password: '' });
    const errors = ref({});
    const loading = ref(false);
    const loginDark = ref(false);
    const showPassword = ref(false);

    const submit = async () => {
      loading.value = true;
      errors.value = {};

      try {
        await axios.post('/food-delivery/store/login', form.value);
        router.visit('/food-delivery/store/dashboard');
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          errors.value = { email: [error.response?.data?.message || 'Login failed.'] };
        }
      } finally {
        loading.value = false;
      }
    };

    return { form, errors, loading, loginDark, showPassword, submit };
  },
};
</script>

<template>
  <div class="fd-store-login" :class="{ 'fd-store-portal--dark': loginDark }">
    <Head title="Restaurant Login" />

    <div class="fd-store-login__prefs">
      <StorePortalPreferences @theme-change="loginDark = $event" />
    </div>

    <section class="fd-store-login__hero">
      <div class="fd-store-login__hero-content">
        <div class="fd-store-login__logo">
          <i class="ri-restaurant-2-line" />
        </div>
        <h1>Run your restaurants from one place</h1>
        <p>Manage menus, track orders, update branch details, and upload documents — all in a single modern portal.</p>
      </div>

      <div class="fd-store-login__features">
        <div class="fd-store-login__feature">
          <i class="ri-shopping-bag-3-line" />
          <span>Real-time order inbox &amp; status updates</span>
        </div>
        <div class="fd-store-login__feature">
          <i class="ri-restaurant-line" />
          <span>Menu management with photos &amp; customizations</span>
        </div>
        <div class="fd-store-login__feature">
          <i class="ri-store-2-line" />
          <span>Multi-branch switching for store owners</span>
        </div>
      </div>
    </section>

    <section class="fd-store-login__panel">
      <div class="fd-store-login__form-wrap sp-card">
        <div class="fd-store-login__form-header">
          <h2>Welcome back</h2>
          <p>Sign in to your restaurant portal</p>
        </div>

        <form @submit.prevent="submit">
          <SpFormField label="Email address" :error="errors.email?.[0]" required>
            <div class="fd-store-login__input-wrap">
              <i class="ri-mail-line" />
              <input
                id="email"
                v-model="form.email"
                type="email"
                class="sp-input"
                placeholder="you@restaurant.com"
                required
                autocomplete="username"
              />
            </div>
          </SpFormField>

          <SpFormField label="Password" :error="errors.password?.[0]" required>
            <div class="fd-store-login__input-wrap">
              <i class="ri-lock-password-line" />
              <input
                id="password"
                v-model="form.password"
                :type="showPassword ? 'text' : 'password'"
                class="sp-input"
                placeholder="••••••••"
                required
                autocomplete="current-password"
              />
              <button
                type="button"
                class="sp-icon-btn fd-store-login__toggle-pw"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                @click="showPassword = !showPassword"
              >
                <i :class="showPassword ? 'ri-eye-off-line' : 'ri-eye-line'" />
              </button>
            </div>
          </SpFormField>

          <SpButton type="submit" variant="primary" block :loading="loading" class="fd-store-login__submit">
            {{ loading ? 'Signing in…' : 'Sign in to portal' }}
          </SpButton>
        </form>

        <div class="text-center mt-3 pt-3 border-top" style="font-size: 0.9rem;">
          <span class="text-muted">Not yet registered?</span>
          <a href="/register-store" class="fw-semibold ms-1 text-primary text-decoration-none">Register your store &rarr;</a>
        </div>
      </div>
    </section>
  </div>
</template>
