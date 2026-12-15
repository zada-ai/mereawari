<script>
import { useCustomerAuth } from '../composables/useCustomerAuth.js';

export default {
  props: {
    getPageProps: {
      type: Function,
      required: true,
    },
    loginEndpoint: {
      type: String,
      required: true,
    },
    registerEndpoint: {
      type: String,
      required: true,
    },
    onAuthenticated: {
      type: Function,
      default: null,
    },
    redirectPath: {
      type: String,
      default: '/',
    },
    loginReturnPath: {
      type: String,
      default: '/',
    },
    recaptchaContainerId: {
      type: String,
      default: 'customer-recaptcha-container',
    },
    compact: {
      type: Boolean,
      default: false,
    },
  },
  setup(props) {
    return useCustomerAuth(props.getPageProps, {
      loginEndpoint: props.loginEndpoint,
      registerEndpoint: props.registerEndpoint,
      onAuthenticated: props.onAuthenticated
        ? async () => { await props.onAuthenticated(); }
        : undefined,
      redirectPath: props.redirectPath,
      loginReturnPath: props.loginReturnPath,
      recaptchaContainerId: props.recaptchaContainerId,
    });
  },
};
</script>

<template>
  <div>
    <div v-if="socialConflictMessage" class="customer-login__conflict" role="alert">
      <div class="customer-login__conflict-body">
        <strong>Login failed</strong>
        <p>{{ socialConflictMessage }}</p>
        <button type="button" class="btn btn-sm btn-primary" @click="closeSocialConflict">OK</button>
      </div>
    </div>

    <form @submit.prevent="validateMobile">
      <div v-if="socialSignupPending" class="alert alert-info py-2 small" role="alert">
        Complete signup to continue
      </div>
      <div v-if="socialMobileOtpPending" class="alert alert-info py-2 small" role="alert">
        Verify your mobile number to complete social signup
      </div>
      <div v-if="appleSignupPending" class="alert alert-warning py-2 small" role="alert">
        Enter your mobile number and verify OTP to continue with Apple.
      </div>

      <div class="input-group mb-3 customer-login__country-picker">
        <button class="btn btn-light border dropdown-toggle" type="button" @click="toggleDropdown">
          <img v-if="selectedCountry.flag" :src="selectedCountry.flag" alt="" height="18" class="rounded me-1" />
          {{ selectedCountry.dial_code || '+91' }}
        </button>
        <input
          v-model="phoneNumber"
          type="tel"
          class="form-control"
          placeholder="Mobile number"
          required
          autocomplete="tel"
        />
      </div>

      <div v-if="showDropdown" class="border rounded mb-3 p-2 customer-login__countries">
        <input
          v-model="searchQuery"
          type="search"
          class="form-control form-control-sm mb-2"
          placeholder="Search country"
          @click.stop
        />
        <div class="list-group list-group-flush">
          <button
            v-for="country in filteredCountries"
            :key="country.id"
            type="button"
            class="list-group-item list-group-item-action py-2"
            @click="selectCountry(country)"
          >
            <img :src="country.flag" alt="" height="16" class="rounded me-2" />
            {{ country.name }} {{ country.dial_code }}
          </button>
        </div>
      </div>

      <template v-if="!showOTPInput">
        <div v-if="mobileExists && !appleSignupPending">
          <div class="mb-3">
            <label for="customer-login-password" class="form-label">Password</label>
            <input
              id="customer-login-password"
              v-model="password"
              type="password"
              class="form-control"
              :class="{ 'is-invalid': passwordError }"
              placeholder="Enter password"
              autocomplete="current-password"
            />
            <div v-if="passwordError" class="invalid-feedback">{{ passwordErrorMessage }}</div>
          </div>

          <button type="button" class="btn btn-primary w-100" :disabled="loading" @click="loginWithPassword">
            {{ loading ? 'Please wait…' : 'Login' }}
          </button>

          <div class="mt-3 text-center">
            <span class="text-muted">or</span>
            <button type="button" class="btn btn-link" :disabled="loading" @click="sendOTP">
              Sign in with OTP
            </button>
          </div>
        </div>

        <div v-else>
          <button type="submit" class="btn btn-success w-100" :disabled="loading">
            {{
              appleSignupPending
                ? 'Send OTP to continue with Apple'
                : (mobileExists ? 'Send OTP' : 'Send OTP for registration')
            }}
          </button>
        </div>
      </template>

      <div v-if="socialSignupPending && !showOTPInput" class="mt-3">
        <button
          type="button"
          class="btn btn-primary w-100"
          :disabled="socialLoading"
          @click="completeSocialSignup"
        >
          {{ socialLoading ? 'Please wait…' : 'Complete signup' }}
        </button>
        <div v-if="socialError" class="text-danger small mt-2">{{ socialError }}</div>
      </div>

      <div
        v-if="!showOTPInput && !socialSignupPending && !socialMobileOtpPending && showSocialLogin"
        class="mt-4"
      >
        <div class="text-center text-muted mb-2">
          <span>Or continue with</span>
        </div>
        <div class="d-flex justify-content-center gap-3">
          <button
            v-if="enableGoogleSocialLogin"
            type="button"
            class="btn btn-outline-danger customer-login__social-btn"
            title="Google"
            aria-label="Continue with Google"
            @click="startSocial('google')"
          >
            <i class="ri-google-fill"></i>
          </button>
          <button
            v-if="enableFacebookSocialLogin"
            type="button"
            class="btn btn-outline-primary customer-login__social-btn"
            title="Facebook"
            aria-label="Continue with Facebook"
            @click="startSocial('facebook')"
          >
            <i class="ri-facebook-fill"></i>
          </button>
          <button
            v-if="enableAppleSocialLogin"
            type="button"
            class="btn btn-outline-dark customer-login__social-btn"
            title="Apple"
            aria-label="Continue with Apple"
            @click="startSocial('apple')"
          >
            <i class="ri-apple-fill"></i>
          </button>
        </div>
      </div>

      <div v-if="showOTPInput" class="mt-2">
        <label class="form-label">Enter OTP</label>
        <p v-if="appFor === 'demo'" class="text-muted small">Use default OTP: 123456</p>
        <div class="d-flex gap-2 justify-content-center mb-3">
          <input
            v-for="(digit, index) in otpDigits"
            :key="index"
            v-model="otpDigits[index]"
            type="text"
            inputmode="numeric"
            maxlength="1"
            class="form-control text-center customer-login__otp-input"
            :class="{ 'is-invalid': otpError }"
            @input="moveFocus($event, index)"
            @keydown="handleKeydown($event, index)"
          />
        </div>
        <div v-if="otpError" class="invalid-feedback d-block mb-2">{{ otpErrorMessage }}</div>
        <button type="button" class="btn btn-primary w-100" :disabled="loading" @click="verifyOTP">
          {{ loading ? 'Verifying…' : 'Verify OTP' }}
        </button>
      </div>

      <div :id="recaptchaContainerId"></div>
    </form>

    <p v-if="error" class="customer-login__error">{{ error }}</p>
    <p v-if="socialError && !socialSignupPending" class="customer-login__error">{{ socialError }}</p>
  </div>
</template>

<style scoped>
.customer-login__countries {
  max-height: 220px;
  overflow: auto;
}

.customer-login__otp-input {
  width: 44px;
  height: 48px;
  border-radius: var(--storefront-radius-sm, 10px) !important;
}

.customer-login__social-btn {
  width: 44px;
  height: 44px;
  padding: 0;
  border-radius: 999px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.customer-login__error {
  color: var(--storefront-primary, #e23744);
  font-size: 0.85rem;
  margin: 1rem 0 0;
}

.customer-login__conflict {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.45);
  z-index: 1080;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}

.customer-login__conflict-body {
  background: #fff;
  border-radius: 12px;
  padding: 1.25rem;
  max-width: 400px;
  width: 100%;
  box-shadow: 0 12px 40px rgba(15, 23, 42, 0.15);
}

.customer-login__conflict-body p {
  margin: 0.5rem 0 1rem;
  color: #4b5563;
  font-size: 0.9rem;
}
</style>
