<script>
import { router, usePage } from '@inertiajs/vue3';
import CustomerLoginForm from './CustomerLoginForm.vue';

export default {
  components: { CustomerLoginForm },
  props: {
    loginEndpoint: {
      type: String,
      required: true,
    },
    registerEndpoint: {
      type: String,
      required: true,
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
  },
  emits: ['close', 'authenticated'],
  setup(_, { emit }) {
    const page = usePage();

    function getPageProps() {
      return page.props;
    }

    async function onAuthenticated() {
      emit('authenticated');
      router.reload({ preserveScroll: true });
    }

    function close() {
      emit('close');
    }

    return {
      getPageProps,
      onAuthenticated,
      close,
    };
  },
};
</script>

<template>
  <div class="customer-login-gate-backdrop" @click.self="close">
    <div class="customer-login-gate">
      <div class="customer-login-gate__header">
        <div>
          <h2>Sign in to continue</h2>
          <p>Verify your mobile number to add items to cart.</p>
        </div>
        <button type="button" class="customer-login-gate__close" aria-label="Close" @click="close">
          <i class="ri-close-line"></i>
        </button>
      </div>

      <CustomerLoginForm
        :get-page-props="getPageProps"
        :login-endpoint="loginEndpoint"
        :register-endpoint="registerEndpoint"
        :redirect-path="redirectPath"
        :login-return-path="loginReturnPath"
        :on-authenticated="onAuthenticated"
        :recaptcha-container-id="recaptchaContainerId"
      />
    </div>
  </div>
</template>

<style scoped>
.customer-login-gate-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.5);
  backdrop-filter: blur(4px);
  z-index: 1070;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
}

.customer-login-gate {
  width: 100%;
  max-width: 420px;
  background: var(--storefront-surface, #fff);
  border-radius: var(--storefront-radius-lg, 20px);
  box-shadow: var(--storefront-shadow-lg);
  border: 1px solid var(--storefront-border, rgba(15, 23, 42, 0.08));
  padding: 1.5rem;
}

.customer-login-gate__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
  margin-bottom: 1.25rem;
}

.customer-login-gate__header h2 {
  font-size: 1.125rem;
  font-weight: 800;
  margin: 0 0 0.25rem;
}

.customer-login-gate__header p {
  font-size: 0.85rem;
  color: var(--storefront-text-muted, #6b7280);
  margin: 0;
}

.customer-login-gate__close {
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 50%;
  background: var(--storefront-bg, #f8f9fc);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
</style>
