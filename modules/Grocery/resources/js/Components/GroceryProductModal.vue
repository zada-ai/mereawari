<script>
import { usePage } from '@inertiajs/vue3';
import LoginGateModal from '@/Components/LoginGateModal.vue';
import { useGroceryCart } from '../composables/useGroceryCart.js';

const PENDING_CART_KEY = 'grocery_pending_cart_action';

export default {
  components: {
    LoginGateModal,
  },
  props: {
    product: {
      type: Object,
      default: null,
    },
  },
  emits: ['close', 'added'],
  setup() {
    const page = usePage();
    const { addCartItem } = useGroceryCart();

    return { page, addCartItem };
  },
  data() {
    return {
      quantity: 1,
      loading: false,
      error: '',
      showLoginGate: false,
    };
  },
  computed: {
    isAuthenticated() {
      return Boolean(this.page.props.auth?.user);
    },
    unitPrice() {
      return Number(this.product?.effective_price ?? this.product?.price ?? 0);
    },
    lineTotal() {
      return this.unitPrice * this.quantity;
    },
  },
  watch: {
    product(next) {
      if (next) {
        this.quantity = 1;
        this.error = '';
      }
    },
  },
  methods: {
    close() {
      this.$emit('close');
    },
    changeQty(delta) {
      const next = this.quantity + delta;
      if (next >= 1 && next <= 99) {
        this.quantity = next;
      }
    },
    async onAddToCart() {
      const payload = { grocery_product_id: this.product.id, quantity: this.quantity };

      if (!this.isAuthenticated) {
        sessionStorage.setItem(PENDING_CART_KEY, JSON.stringify(payload));
        this.showLoginGate = true;
        return;
      }

      await this.submitAddToCart(payload);
    },
    async submitAddToCart(payload) {
      this.loading = true;
      this.error = '';

      try {
        await this.addCartItem(payload);
        this.$emit('added');
        this.close();
      } catch (e) {
        this.error = e.response?.data?.errors?.cart?.[0]
          || e.response?.data?.message
          || 'Unable to add item to cart.';
      } finally {
        this.loading = false;
      }
    },
    async onAuthenticated() {
      this.showLoginGate = false;
      const raw = sessionStorage.getItem(PENDING_CART_KEY);
      if (!raw) {
        return;
      }
      sessionStorage.removeItem(PENDING_CART_KEY);
      await this.submitAddToCart(JSON.parse(raw));
    },
  },
};
</script>

<template>
  <div v-if="product" class="gc-product-modal-backdrop" @click.self="close">
    <div class="gc-product-modal">
      <button type="button" class="gc-product-modal__close" aria-label="Close" @click="close">
        <i class="ri-close-line"></i>
      </button>
      <img v-if="product.image_url" :src="product.image_url" :alt="product.name" class="gc-product-modal__image" />
      <div class="gc-product-modal__body">
        <div class="gc-product-modal__header">
          <div>
            <h2 class="gc-product-modal__title">{{ product.name }}</h2>
            <p class="gc-product-modal__unit">{{ product.unit_value }} {{ product.unit_of_measure }}</p>
          </div>
          <div class="gc-product-modal__price">
            <span class="gc-product-modal__price-now">₹{{ unitPrice }}</span>
            <span v-if="product.discount_price" class="gc-product-modal__price-strike">₹{{ product.price }}</span>
          </div>
        </div>

        <p v-if="product.description" class="gc-product-modal__desc">{{ product.description }}</p>

        <ul v-if="product.attributes?.length" class="gc-product-modal__attributes">
          <li v-for="attr in product.attributes" :key="attr.name">
            <strong>{{ attr.name }}:</strong> {{ attr.value }}
          </li>
        </ul>

        <p v-if="!product.in_stock" class="text-danger fw-semibold">Out of stock</p>

        <div v-else class="gc-product-modal__footer">
          <div class="gc-qty gc-qty--lg">
            <button type="button" class="gc-qty-btn" :disabled="quantity <= 1" @click="changeQty(-1)">−</button>
            <span>{{ quantity }}</span>
            <button type="button" class="gc-qty-btn" :disabled="quantity >= 99" @click="changeQty(1)">+</button>
          </div>
          <button
            type="button"
            class="gc-product-modal__add-btn"
            :disabled="loading"
            @click="onAddToCart"
          >
            {{ loading ? 'Adding…' : `Add item · ₹${lineTotal}` }}
          </button>
        </div>

        <p v-if="error" class="gc-product-modal__error">{{ error }}</p>
      </div>
    </div>

    <LoginGateModal
      v-if="showLoginGate"
      login-endpoint="/grocery-delivery/auth/login"
      register-endpoint="/grocery-delivery/auth/register"
      redirect-path="/grocery-delivery"
      login-return-path="/grocery-delivery/login"
      recaptcha-container-id="grocery-recaptcha-container"
      @close="showLoginGate = false"
      @authenticated="onAuthenticated"
    />
  </div>
</template>

<style scoped>
.gc-product-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.5);
  backdrop-filter: blur(4px);
  z-index: 1075;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  padding: 0;
}

@media (min-width: 576px) {
  .gc-product-modal-backdrop {
    align-items: center;
    padding: 1rem;
  }
}

.gc-product-modal {
  position: relative;
  width: 100%;
  max-width: 460px;
  max-height: 90vh;
  overflow-y: auto;
  background: var(--gc-surface, #fff);
  border-radius: var(--gc-radius-lg, 20px) var(--gc-radius-lg, 20px) 0 0;
}

@media (min-width: 576px) {
  .gc-product-modal {
    border-radius: var(--gc-radius-lg, 20px);
  }
}

.gc-product-modal__close {
  position: absolute;
  top: 0.75rem;
  right: 0.75rem;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.9);
  box-shadow: var(--gc-shadow-sm);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1;
}

.gc-product-modal__image {
  width: 100%;
  aspect-ratio: 16 / 9;
  object-fit: cover;
  background: var(--gc-bg);
}

.gc-product-modal__body {
  padding: 1.25rem;
}

.gc-product-modal__header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  gap: 1rem;
}

.gc-product-modal__title {
  font-size: 1.15rem;
  font-weight: 800;
  margin: 0 0 0.2rem;
}

.gc-product-modal__unit {
  color: var(--gc-text-muted);
  font-size: 0.85rem;
  margin: 0;
}

.gc-product-modal__price {
  text-align: right;
  flex-shrink: 0;
}

.gc-product-modal__price-now {
  font-weight: 800;
  font-size: 1.1rem;
}

.gc-product-modal__price-strike {
  display: block;
  color: var(--gc-text-muted);
  text-decoration: line-through;
  font-size: 0.8rem;
}

.gc-product-modal__desc {
  margin: 0.85rem 0 0;
  color: var(--gc-text-muted);
  font-size: 0.9rem;
}

.gc-product-modal__attributes {
  list-style: none;
  padding: 0;
  margin: 0.85rem 0 0;
  font-size: 0.85rem;
  color: var(--gc-text-muted);
}

.gc-product-modal__footer {
  margin-top: 1.25rem;
  display: flex;
  align-items: center;
  gap: 0.85rem;
}

.gc-qty {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  flex-shrink: 0;
}

.gc-qty--lg .gc-qty-btn {
  width: 36px;
  height: 36px;
  font-size: 1.1rem;
}

.gc-product-modal__add-btn {
  flex: 1;
  padding: 0.7rem 1rem;
  border: none;
  border-radius: var(--gc-radius-pill);
  background: var(--gc-primary);
  color: #fff;
  font-weight: 700;
  cursor: pointer;
  transition: background 0.15s ease;
}

.gc-product-modal__add-btn:hover:not(:disabled) {
  background: var(--gc-primary-dark);
}

.gc-product-modal__add-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.gc-product-modal__error {
  color: #dc3545;
  font-size: 0.85rem;
  margin: 0.85rem 0 0;
}
</style>
