import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { getAuth, PhoneAuthProvider, RecaptchaVerifier, signInWithCredential, signInWithPhoneNumber } from 'firebase/auth';
import { getApps, initializeApp } from 'firebase/app';
import { apiPost, refreshCsrfToken, seedCsrfToken, webPost } from '../lib/webHttp.js';

let firebaseApp = null;

/**
 * Central OTP endpoints, shared by every storefront module. Only the session-establishing
 * login/register endpoints are module-scoped (passed in via options).
 */
const CENTRAL_AUTH = {
  validateMobile: '/api/v1/user/validate-mobile-for-login',
  sendOtp: '/api/v1/mobile-otp',
  verifyOtp: '/api/v1/validate-otp',
};

/**
 * Customer OTP/password/social auth, shared across storefront modules (Food, Grocery, ...).
 * `loginEndpoint`/`registerEndpoint` point at each module's thin auth controller
 * (e.g. /food-delivery/auth/login, /grocery-delivery/auth/login) which establishes the
 * session via the shared Web\Auth\LoginController/UserRegistrationController.
 */
export function useCustomerAuth(getPageProps, {
  loginEndpoint,
  registerEndpoint,
  onAuthenticated,
  redirectPath = '/',
  loginReturnPath = '/',
  recaptchaContainerId = 'customer-recaptcha-container',
} = {}) {
  if (!loginEndpoint || !registerEndpoint) {
    throw new Error('useCustomerAuth requires loginEndpoint and registerEndpoint.');
  }

  const phoneNumber = ref('');
  const password = ref('');
  const mobileExists = ref(false);
  const showOTPInput = ref(false);
  const otpDigits = ref(['', '', '', '', '', '']);
  const otpError = ref(false);
  const otpErrorMessage = ref('The OTP provided is invalid');
  const passwordError = ref(false);
  const passwordErrorMessage = ref('');
  const verificationId = ref(null);
  const recaptchaVerifier = ref(null);
  const loading = ref(false);
  const error = ref('');
  const searchQuery = ref('');
  const showDropdown = ref(false);
  const socialSignupPending = ref(false);
  const socialMobileOtpPending = ref(false);
  const appleSignupPending = ref(false);
  const socialLoading = ref(false);
  const socialError = ref('');
  const socialConflictMessage = ref('');

  const props = () => (typeof getPageProps === 'function' ? getPageProps() : getPageProps);

  const countries = computed(() => props().countries || []);
  const appFor = computed(() => props().app_for || '');
  const enableFirebaseOtp = computed(() => Boolean(props().enable_firebase_otp));
  const enableGoogleSocialLogin = computed(() => Boolean(props().enable_google_social_login));
  const enableFacebookSocialLogin = computed(() => Boolean(props().enable_facebook_social_login));
  const enableAppleSocialLogin = computed(() => Boolean(props().enable_apple_social_login));
  const showSocialLogin = computed(() =>
    enableGoogleSocialLogin.value || enableFacebookSocialLogin.value || enableAppleSocialLogin.value
  );

  const selectedCountry = ref({
    dial_code: props().default_dial_code || '',
    flag: props().default_flag || '',
    id: props().default_country_id || '',
  });

  const filteredCountries = computed(() => {
    const query = searchQuery.value.toLowerCase();

    if (!query) {
      return countries.value;
    }

    return countries.value.filter((country) =>
      country.name.toLowerCase().includes(query) ||
      String(country.dial_code).includes(query)
    );
  });

  function selectCountry(country) {
    selectedCountry.value = country;
    showDropdown.value = false;
  }

  function toggleDropdown() {
    showDropdown.value = !showDropdown.value;
  }

  function handleClickOutside(event) {
    if (event.target.closest('.customer-login__country-picker') === null) {
      showDropdown.value = false;
    }
  }

  function initSocialStateFromUrl() {
    try {
      const params = new URLSearchParams(window.location.search || '');
      socialSignupPending.value = params.get('social_signup') === '1';
      socialMobileOtpPending.value = params.get('social_mobile_otp') === '1';
      socialConflictMessage.value = props().flash?.error || '';
    } catch (e) {
      socialSignupPending.value = false;
      socialMobileOtpPending.value = false;
      socialConflictMessage.value = '';
    }
  }

  function closeSocialConflict() {
    socialConflictMessage.value = '';
  }

  function initFirebase() {
    const firebaseConfig = props().firebaseConfig;
    if (!firebaseConfig?.apiKey) {
      return;
    }

    if (!getApps().length) {
      firebaseApp = initializeApp(firebaseConfig);
    }
  }

  onMounted(() => {
    seedCsrfToken(props().csrf_token);
    initFirebase();
    initSocialStateFromUrl();
    document.addEventListener('click', handleClickOutside);
  });

  onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
  });

  async function finishAuth(redirectTo = redirectPath) {
    await refreshCsrfToken(true);

    if (onAuthenticated) {
      await onAuthenticated();
      return;
    }

    router.visit(redirectTo, { preserveState: false, preserveScroll: false });
  }

  function startSocial(provider) {
    if (provider === 'apple' && !phoneNumber.value) {
      appleSignupPending.value = true;
      socialError.value = '';
      showOTPInput.value = false;
      return;
    }

    const redirectTo = encodeURIComponent(redirectPath);
    const loginReturn = encodeURIComponent(loginReturnPath);
    const mobile = encodeURIComponent(phoneNumber.value || '');
    const country = encodeURIComponent(selectedCountry.value.id || '');
    const extra = phoneNumber.value ? `&mobile=${mobile}&country=${country}` : '';

    window.location.href = `/social/${provider}/redirect?redirect_to=${redirectTo}&login_return=${loginReturn}${extra}`;
  }

  function resumeAppleSignup() {
    socialError.value = '';
    startSocial('apple');
  }

  async function completeSocialSignup() {
    socialError.value = '';

    if (!phoneNumber.value) {
      socialError.value = 'Enter your mobile number.';
      return;
    }

    socialLoading.value = true;

    try {
      const response = await webPost('/social/complete', {
        mobile: phoneNumber.value,
        country: selectedCountry.value.id,
      });

      if (response.data?.success) {
        await finishAuth(response.data.redirect_to || redirectPath);
      } else {
        socialError.value = 'Unable to complete signup.';
      }
    } catch (e) {
      socialError.value =
        e.response?.data?.message ||
        e.response?.data?.error ||
        'Unable to complete signup.';
    } finally {
      socialLoading.value = false;
    }
  }

  async function validateMobile() {
    error.value = '';
    socialError.value = '';

    if (!phoneNumber.value) {
      error.value = 'Enter your mobile number.';
      return;
    }

    if (appleSignupPending.value) {
      await sendOTP();
      return;
    }

    if (socialSignupPending.value) {
      await completeSocialSignup();
      return;
    }

    loading.value = true;

    try {
      const response = await apiPost(CENTRAL_AUTH.validateMobile, {
        mobile: phoneNumber.value,
      });

      mobileExists.value = response.data?.success && response.data?.message === 'mobile_exists';

      if (!mobileExists.value) {
        await sendOTP();
      }
    } catch (e) {
      error.value = e.response?.data?.message || 'Unable to validate mobile number.';
    } finally {
      loading.value = false;
    }
  }

  async function sendOTP() {
    error.value = '';
    socialError.value = '';

    if (!phoneNumber.value) {
      error.value = 'Enter your mobile number.';
      return;
    }

    if (appFor.value === 'demo') {
      showOTPInput.value = true;
    }

    showOTPInput.value = true;

    if (enableFirebaseOtp.value) {
      await sendFirebaseOTP();
      return;
    }

    loading.value = true;

    try {
      await apiPost(CENTRAL_AUTH.sendOtp, {
        mobile: phoneNumber.value,
        country_code: selectedCountry.value.dial_code,
      });
      showOTPInput.value = true;
    } catch (e) {
      error.value = e.response?.data?.message || 'Unable to send OTP.';
    } finally {
      loading.value = false;
    }
  }

  async function sendFirebaseOTP() {
    const auth = getAuth(firebaseApp);

    if (!recaptchaVerifier.value) {
      recaptchaVerifier.value = new RecaptchaVerifier(
        auth,
        recaptchaContainerId,
        {
          size: 'invisible',
          callback: () => {},
        }
      );

      await recaptchaVerifier.value.render();
    }

    loading.value = true;

    try {
      const confirmationResult = await signInWithPhoneNumber(
        auth,
        `${selectedCountry.value.dial_code}${phoneNumber.value}`,
        recaptchaVerifier.value
      );
      verificationId.value = confirmationResult.verificationId;
      showOTPInput.value = true;
    } catch (e) {
      error.value = 'Unable to send OTP.';
      console.error('Error sending Firebase OTP', e);
    } finally {
      loading.value = false;
    }
  }

  function handleKeydown(event, index) {
    if (event.key === 'Backspace' || event.key === 'Delete') {
      if (otpDigits.value[index] === '') {
        if (index > 0) {
          event.target.previousElementSibling?.focus();
        }
      } else {
        otpDigits.value[index] = '';
      }
    }
  }

  function moveFocus(event, index) {
    const value = event.target.value;

    if (/^\d$/.test(value)) {
      otpDigits.value[index] = value;
      if (index < 5) {
        event.target.nextElementSibling?.focus();
      }
    } else {
      otpDigits.value[index] = '';
    }
  }

  async function verifyOTP() {
    const verificationCode = otpDigits.value.join('');
    otpError.value = false;

    if (verificationCode.length !== 6) {
      otpError.value = true;
      otpErrorMessage.value = 'Enter the 6-digit OTP.';
      return;
    }

    loading.value = true;
    error.value = '';

    try {
      if (enableFirebaseOtp.value && appFor.value !== 'demo') {
        await verifyFirebaseOTP(verificationCode);
      } else {
        const response = await apiPost(CENTRAL_AUTH.verifyOtp, {
          mobile: phoneNumber.value,
          otp: verificationCode,
        });

        if (response.data?.success) {
          if (appleSignupPending.value) {
            resumeAppleSignup();
            return;
          }

          if (mobileExists.value) {
            await loginWithOTP();
          } else {
            await registerUser();
          }
        }
      }
    } catch (e) {
      if (e.response?.status === 422) {
        otpError.value = true;
        otpErrorMessage.value = e.response?.data?.errors?.message || 'Invalid OTP.';
      } else {
        error.value = e.response?.data?.message || 'OTP verification failed.';
      }
    } finally {
      loading.value = false;
    }
  }

  async function verifyFirebaseOTP(verificationCode) {
    const auth = getAuth(firebaseApp);
    const credential = PhoneAuthProvider.credential(verificationId.value, verificationCode);

    await signInWithCredential(auth, credential);

    try {
      await webPost('/social/mobile-otp-verified', { mobile: phoneNumber.value });
    } catch (e) {
      // ignore
    }

    if (appleSignupPending.value) {
      resumeAppleSignup();
      return;
    }

    if (mobileExists.value) {
      await loginWithOTP();
    } else {
      await registerUser();
    }
  }

  async function loginWithPassword() {
    passwordError.value = false;
    error.value = '';
    loading.value = true;

    try {
      const response = await webPost(loginEndpoint, {
        mobile: phoneNumber.value,
        password: password.value,
      });

      if (response.status === 200 && response.data?.success) {
        await finishAuth();
      }
    } catch (e) {
      if (e.response?.status === 419) {
        error.value = 'Session expired. Refresh the page and try again.';
      } else if (e.response?.status === 422) {
        passwordError.value = true;
        passwordErrorMessage.value = e.response?.data?.errors?.mobile?.[0] || 'Invalid credentials.';
      } else {
        error.value = e.response?.data?.message || 'Unable to sign in.';
      }
    } finally {
      loading.value = false;
    }
  }

  async function loginWithOTP() {
    try {
      const response = await webPost(loginEndpoint, { mobile: phoneNumber.value });

      if (response.data?.success) {
        await finishAuth();
      }
    } catch (e) {
      error.value = e.response?.status === 419
        ? 'Session expired. Refresh the page and try again.'
        : (e.response?.data?.message || 'Unable to sign in.');
    }
  }

  async function registerUser() {
    try {
      if (socialMobileOtpPending.value) {
        const response = await webPost('/social/mobile-otp-complete', {
          mobile: phoneNumber.value,
          country: selectedCountry.value.id,
        });

        if (response.data?.success) {
          await finishAuth(response.data.redirect_to || redirectPath);
        }

        return;
      }

      const response = await webPost(registerEndpoint, {
        mobile: phoneNumber.value,
        country: selectedCountry.value.id,
      });

      if (response.status === 200 && response.data?.success) {
        await finishAuth();
      }
    } catch (e) {
      error.value = e.response?.status === 419
        ? 'Session expired. Refresh the page and try again.'
        : (e.response?.data?.message || 'Unable to complete registration.');
    }
  }

  return {
    phoneNumber,
    password,
    mobileExists,
    showOTPInput,
    otpDigits,
    otpError,
    otpErrorMessage,
    passwordError,
    passwordErrorMessage,
    loading,
    error,
    searchQuery,
    showDropdown,
    selectedCountry,
    filteredCountries,
    appFor,
    socialSignupPending,
    socialMobileOtpPending,
    appleSignupPending,
    socialLoading,
    socialError,
    socialConflictMessage,
    enableGoogleSocialLogin,
    enableFacebookSocialLogin,
    enableAppleSocialLogin,
    showSocialLogin,
    recaptchaContainerId,
    selectCountry,
    toggleDropdown,
    closeSocialConflict,
    validateMobile,
    sendOTP,
    verifyOTP,
    loginWithPassword,
    startSocial,
    completeSocialSignup,
    moveFocus,
    handleKeydown,
  };
}
