<script>
import { usePage } from '@inertiajs/vue3';
import LoginGateModal from '@/Components/LoginGateModal.vue';
import { useFoodCart } from '../composables/useFoodCart.js';

const PENDING_CART_KEY = 'food_pending_cart_action';

export default {
  components: {
    LoginGateModal,
  },
  props: {
    item: {
      type: Object,
      default: null,
    },
  },
  emits: ['close', 'added'],
  setup() {
    const page = usePage();
    const { addCartItem } = useFoodCart();

    return { page, addCartItem };
  },
  data() {
    return {
      selectedVariants: {},
      addonQty: {},
      quantity: 1,
      loading: false,
      error: '',
      showLoginGate: false,
      pendingPayload: null,
    };
  },
  computed: {
    isAuthenticated() {
      return Boolean(this.page.props.auth?.user);
    },
    selectedVariantOptionIds() {
      return Object.values(this.selectedVariants).map(Number).filter(Boolean);
    },
    unitPrice() {
      if (!this.item) {
        return 0;
      }

      // Variant option prices are extras on top of base_price (0 = same as base).
      let total = Number(this.item.base_price || 0);

      if (this.item.has_variants) {
        (this.item.variant_groups || []).forEach((group) => {
          const optionId = this.selectedVariants[group.id];
          const option = (group.options || []).find((entry) => entry.id === optionId);
          if (option) {
            total += Number(option.price || 0);
          }
        });
      }

      (this.item.addons || []).forEach((addon) => {
        const qty = Number(this.addonQty[addon.id] || 0);
        if (qty > 0) {
          total += Number(addon.price || 0) * qty;
        }
      });

      return total;
    },
    lineTotal() {
      return this.unitPrice * this.quantity;
    },
    canAddToCart() {
      if (!this.item) {
        return false;
      }

      return (this.item.variant_groups || [])
        .filter((group) => group.is_required)
        .every((group) => Boolean(this.selectedVariants[group.id]));
    },
  },
  watch: {
    item: {
      immediate: true,
      handler(value) {
        if (!value) {
          return;
        }

        this.resetSelections();
      },
    },
  },
  methods: {
    resetSelections() {
      const selectedVariants = {};
      (this.item?.variant_groups || []).forEach((group) => {
        const defaultOption = (group.options || []).find((option) => option.is_default)
          || group.options?.[0];
        if (defaultOption) {
          selectedVariants[group.id] = defaultOption.id;
        }
      });

      this.selectedVariants = selectedVariants;
      this.addonQty = {};
      this.quantity = 1;
      this.error = '';
      this.pendingPayload = null;
    },
    close() {
      this.showLoginGate = false;
      this.$emit('close');
    },
    selectVariant(groupId, optionId) {
      this.selectedVariants = {
        ...this.selectedVariants,
        [groupId]: optionId,
      };
    },
    changeAddonQty(addonId, delta, maxQuantity) {
      const current = Number(this.addonQty[addonId] || 0);
      const next = Math.max(0, Math.min(maxQuantity, current + delta));
      this.addonQty = {
        ...this.addonQty,
        [addonId]: next,
      };
    },
    buildPayload() {
      const addons = Object.entries(this.addonQty)
        .filter(([, qty]) => Number(qty) > 0)
        .map(([id, qty]) => ({ id: Number(id), qty: Number(qty) }));

      return {
        food_menu_item_id: this.item.id,
        quantity: this.quantity,
        variant_option_ids: this.selectedVariantOptionIds,
        addons,
      };
    },
    savePendingAction(payload) {
      sessionStorage.setItem(PENDING_CART_KEY, JSON.stringify(payload));
    },
    async submitAddToCart(forcedPayload = null) {
      const cartPayload = forcedPayload || this.buildPayload();

      if (!forcedPayload && !this.canAddToCart) {
        this.error = 'Choose all required options before adding to cart.';
        return;
      }

      if (!this.isAuthenticated && !forcedPayload) {
        this.pendingPayload = cartPayload;
        this.savePendingAction(cartPayload);
        this.showLoginGate = true;
        return;
      }

      this.loading = true;
      this.error = '';

      try {
        await this.addCartItem(cartPayload);
        sessionStorage.removeItem(PENDING_CART_KEY);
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
      if (this.pendingPayload) {
        await this.submitAddToCart(this.pendingPayload);
      }
    },
    onAddToCart() {
      this.submitAddToCart();
    },
  },
};
</script>

<template>
  <div v-if="item" class="food-menu-modal-backdrop" @click.self="close">
    <div class="food-menu-modal">
      <button type="button" class="food-menu-modal__close" aria-label="Close" @click="close">
        <i class="ri-close-line"></i>
      </button>
      <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="food-menu-modal__image" />
      <div class="food-menu-modal__body">
        <div class="food-menu-modal__header">
          <div>
            <div class="food-menu-modal__title-row">
              <span
                class="food-menu-modal__type"
                :class="item.food_type === 'veg' ? 'fd-veg-dot' : 'fd-nonveg-dot'"
              ></span>
              <h2 class="food-menu-modal__title">{{ item.name }}</h2>
            </div>
            <span class="food-menu-modal__badge" :class="item.food_type === 'veg' ? 'is-veg' : 'is-nonveg'">
              {{ item.food_type }}
            </span>
          </div>
          <div class="food-menu-modal__unit-price">₹{{ unitPrice.toFixed(0) }}</div>
        </div>
        <p v-if="item.description" class="food-menu-modal__desc">{{ item.description }}</p>

        <div v-if="item.variant_groups?.length" class="food-menu-modal__section">
          <div v-for="group in item.variant_groups" :key="group.id" class="food-menu-modal__group">
            <div class="food-menu-modal__group-title">
              {{ group.name }}
              <span v-if="group.is_required" class="text-danger">*</span>
            </div>
            <div class="food-menu-modal__options">
              <button
                v-for="option in group.options"
                :key="option.id"
                type="button"
                class="food-menu-modal__option"
                :class="{ 'is-selected': selectedVariants[group.id] === option.id }"
                @click="selectVariant(group.id, option.id)"
              >
                {{ option.name }} · +₹{{ Number(option.price).toFixed(0) }}
              </button>
            </div>
          </div>
        </div>

        <div v-if="item.addons?.length" class="food-menu-modal__section">
          <h3 class="food-menu-modal__section-title">Add-ons</h3>
          <div v-for="addon in item.addons" :key="addon.id" class="food-menu-modal__addon">
            <div>
              <div class="food-menu-modal__addon-name">{{ addon.name }}</div>
              <div class="food-menu-modal__addon-price">+₹{{ Number(addon.price).toFixed(0) }}</div>
            </div>
            <div class="food-menu-modal__qty">
              <button type="button" @click="changeAddonQty(addon.id, -1, addon.max_quantity)">
                <i class="ri-subtract-line"></i>
              </button>
              <span>{{ addonQty[addon.id] || 0 }}</span>
              <button type="button" @click="changeAddonQty(addon.id, 1, addon.max_quantity)">
                <i class="ri-add-line"></i>
              </button>
            </div>
          </div>
        </div>

        <div class="food-menu-modal__footer">
          <div class="food-menu-modal__qty">
            <button type="button" :disabled="quantity <= 1" @click="quantity -= 1">
              <i class="ri-subtract-line"></i>
            </button>
            <span>{{ quantity }}</span>
            <button type="button" :disabled="quantity >= 99" @click="quantity += 1">
              <i class="ri-add-line"></i>
            </button>
          </div>
          <button
            type="button"
            class="food-menu-modal__add-btn"
            :disabled="loading || !canAddToCart"
            @click="onAddToCart"
          >
            {{ loading ? 'Adding…' : `Add item · ₹${lineTotal.toFixed(0)}` }}
          </button>
        </div>

        <p v-if="error" class="food-menu-modal__error">{{ error }}</p>
      </div>
    </div>

    <LoginGateModal
      v-if="showLoginGate"
      login-endpoint="/food-delivery/auth/login"
      register-endpoint="/food-delivery/auth/register"
      redirect-path="/food-delivery"
      login-return-path="/food-delivery/login"
      recaptcha-container-id="food-recaptcha-container"
      @close="showLoginGate = false"
      @authenticated="onAuthenticated"
    />
  </div>
</template>

<style scoped>
.food-menu-modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(15, 23, 42, 0.5);
  backdrop-filter: blur(4px);
  z-index: 1060;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  padding: 0;
}

@media (min-width: 576px) {
  .food-menu-modal-backdrop {
    align-items: center;
    padding: 1rem;
  }
}

.food-menu-modal {
  width: 100%;
  max-width: 520px;
  max-height: 92vh;
  overflow: auto;
  position: relative;
  background: var(--fd-surface, #fff);
  border-radius: var(--fd-radius-lg, 20px) var(--fd-radius-lg, 20px) 0 0;
  box-shadow: var(--fd-shadow-lg);
}

@media (min-width: 576px) {
  .food-menu-modal {
    border-radius: var(--fd-radius-lg, 20px);
    max-height: 90vh;
  }
}

.food-menu-modal__close {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 2;
  width: 36px;
  height: 36px;
  border: none;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.95);
  box-shadow: var(--fd-shadow-sm);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  font-size: 1.1rem;
}

.food-menu-modal__image {
  width: 100%;
  height: 220px;
  object-fit: cover;
}

.food-menu-modal__body {
  padding: 1.5rem;
}

.food-menu-modal__header {
  display: flex;
  justify-content: space-between;
  gap: 1rem;
  align-items: flex-start;
}

.food-menu-modal__title-row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-bottom: 0.35rem;
}

.food-menu-modal__title {
  font-size: 1.25rem;
  font-weight: 800;
  margin: 0;
  letter-spacing: -0.02em;
}

.food-menu-modal__badge {
  display: inline-block;
  padding: 0.2rem 0.6rem;
  border-radius: var(--fd-radius-pill);
  font-size: 0.7rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.food-menu-modal__badge.is-veg {
  background: rgba(22, 163, 74, 0.12);
  color: #15803d;
}

.food-menu-modal__badge.is-nonveg {
  background: rgba(220, 38, 38, 0.1);
  color: #b91c1c;
}

.food-menu-modal__unit-price {
  font-size: 1.25rem;
  font-weight: 800;
  color: var(--fd-text, #1a1a2e);
  white-space: nowrap;
}

.food-menu-modal__desc {
  color: var(--fd-text-muted, #6b7280);
  font-size: 0.875rem;
  margin: 0.75rem 0 0;
  line-height: 1.6;
}

.food-menu-modal__section {
  margin-top: 1.5rem;
}

.food-menu-modal__section-title,
.food-menu-modal__group-title {
  font-size: 0.95rem;
  font-weight: 700;
  margin-bottom: 0.75rem;
}

.food-menu-modal__group {
  margin-bottom: 1rem;
}

.food-menu-modal__options {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.food-menu-modal__option {
  padding: 0.45rem 0.9rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-pill);
  background: var(--fd-bg, #f8f9fc);
  font-size: 0.8rem;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.15s ease;
}

.food-menu-modal__option.is-selected {
  background: var(--fd-primary, #e23744);
  border-color: var(--fd-primary, #e23744);
  color: #fff;
}

.food-menu-modal__addon {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 0.75rem 0;
  border-bottom: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
}

.food-menu-modal__addon-name {
  font-weight: 600;
  font-size: 0.9rem;
}

.food-menu-modal__addon-price {
  font-size: 0.8rem;
  color: var(--fd-text-muted, #6b7280);
}

.food-menu-modal__qty {
  display: flex;
  align-items: center;
  border: 1px solid var(--fd-primary, #e23744);
  border-radius: var(--fd-radius-sm, 10px);
  overflow: hidden;
}

.food-menu-modal__qty button {
  width: 34px;
  height: 34px;
  border: none;
  background: var(--fd-primary-soft, rgba(226, 55, 68, 0.1));
  color: var(--fd-primary, #e23744);
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
}

.food-menu-modal__qty span {
  min-width: 34px;
  text-align: center;
  font-weight: 700;
  font-size: 0.875rem;
}

.food-menu-modal__footer {
  display: flex;
  gap: 0.75rem;
  align-items: center;
  margin-top: 1.5rem;
}

.food-menu-modal__add-btn {
  flex: 1;
  padding: 0.85rem;
  border: none;
  border-radius: var(--fd-radius-pill);
  background: var(--fd-primary, #e23744);
  color: #fff;
  font-weight: 700;
  font-size: 0.95rem;
  cursor: pointer;
  transition: background 0.15s ease;
}

.food-menu-modal__add-btn:hover:not(:disabled) {
  background: var(--fd-primary-dark, #c62828);
}

.food-menu-modal__add-btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.food-menu-modal__error {
  color: var(--fd-primary, #e23744);
  font-size: 0.85rem;
  margin: 0.75rem 0 0;
}
</style>
