<template>
  <div class="ph-promo-picker">
    <div v-if="appliedCode" class="ph-promo-picker__applied">
      <span class="ph-promo-picker__chip">
        <i class="ri-coupon-3-line"></i>
        <strong>{{ appliedCode }}</strong>
        <template v-if="discount > 0"> — You save ₹{{ Number(discount).toFixed(0) }}</template>
      </span>
      <button type="button" class="ph-promo-picker__remove" :disabled="loading" @click="$emit('remove')">
        <i class="ri-close-line"></i>
      </button>
    </div>

    <template v-else>
      <button type="button" class="ph-promo-picker__open" :disabled="loading" @click="open">
        <i class="ri-coupon-3-line"></i>
        <span>Apply promo</span>
        <i class="ri-arrow-right-s-line ms-auto"></i>
      </button>
      <div v-if="error" class="ph-promo-picker__error">{{ error }}</div>
    </template>

    <div v-if="showModal" class="ph-promo-picker__overlay" @click.self="close">
      <div class="ph-promo-picker__modal" role="dialog" aria-modal="true" aria-label="Apply promo">
        <div class="ph-promo-picker__modal-header">
          <h3 class="mb-0">Apply promo</h3>
          <button type="button" class="ph-promo-picker__close" @click="close">
            <i class="ri-close-line"></i>
          </button>
        </div>

        <div class="ph-promo-picker__manual">
          <input
            v-model="manualCode"
            type="text"
            class="ph-promo-picker__input"
            placeholder="Enter promo code"
            style="text-transform: uppercase"
            @keydown.enter.prevent="applyManual"
          />
          <button
            type="button"
            class="ph-promo-picker__apply-btn"
            :disabled="loading || !manualCode.trim()"
            @click="applyManual"
          >
            <span v-if="loading" class="spinner-border spinner-border-sm"></span>
            <span v-else>Apply</span>
          </button>
        </div>

        <div class="ph-promo-picker__list-label">Available promos</div>

        <div v-if="listLoading" class="ph-promo-picker__empty">
          <div class="spinner-border spinner-border-sm text-primary"></div>
        </div>
        <div v-else-if="listError" class="ph-promo-picker__empty text-danger">{{ listError }}</div>
        <div v-else-if="!promos.length" class="ph-promo-picker__empty">
          No promo codes available right now.
        </div>
        <div v-else class="ph-promo-picker__list">
          <div
            v-for="promo in promos"
            :key="promo.id"
            class="ph-promo-picker__card"
            :class="{ 'ph-promo-picker__card--disabled': !promo.eligible }"
          >
            <div class="ph-promo-picker__card-body">
              <div class="ph-promo-picker__code">{{ promo.code }}</div>
              <div class="ph-promo-picker__desc">{{ promo.description }}</div>
              <div v-if="!promo.eligible && promo.ineligibility_reason" class="ph-promo-picker__reason">
                {{ promo.ineligibility_reason }}
              </div>
              <div v-else-if="promo.eligible && promo.estimated_discount > 0" class="ph-promo-picker__save">
                Save ₹{{ Number(promo.estimated_discount).toFixed(0) }}
              </div>
            </div>
            <button
              type="button"
              class="ph-promo-picker__card-btn"
              :disabled="loading || !promo.eligible"
              @click="applyCode(promo.code)"
            >
              Apply
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  name: 'PharmacyPromoPicker',
  props: {
    appliedCode: { type: String, default: null },
    discount: { type: Number, default: 0 },
    error: { type: String, default: '' },
    loading: { type: Boolean, default: false },
    listPromos: { type: Function, required: true },
  },
  emits: ['apply', 'remove'],
  data() {
    return {
      showModal: false,
      manualCode: '',
      promos: [],
      listLoading: false,
      listError: '',
    };
  },
  methods: {
    async open() {
      this.showModal = true;
      this.manualCode = '';
      this.listError = '';
      this.listLoading = true;
      try {
        this.promos = await this.listPromos();
      } catch (e) {
        this.promos = [];
        this.listError = e.response?.data?.message || 'Could not load promo codes.';
      } finally {
        this.listLoading = false;
      }
    },
    close() {
      this.showModal = false;
    },
    applyManual() {
      const code = this.manualCode.trim().toUpperCase();
      if (!code) return;
      this.$emit('apply', code);
      this.close();
    },
    applyCode(code) {
      if (!code) return;
      this.$emit('apply', String(code).toUpperCase());
      this.close();
    },
  },
};
</script>

<style scoped>
.ph-promo-picker__open {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  border: 0;
  background: transparent;
  padding: 0.35rem 0;
  color: var(--ph-text);
  font-weight: 600;
}
.ph-promo-picker__applied {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}
.ph-promo-picker__chip {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  color: var(--ph-primary-dark);
  font-size: 0.92rem;
}
.ph-promo-picker__remove,
.ph-promo-picker__close {
  border: 0;
  background: transparent;
  color: var(--ph-text-muted);
  padding: 0.15rem;
}
.ph-promo-picker__error {
  color: #dc3545;
  font-size: 0.82rem;
  margin-top: 0.35rem;
}
.ph-promo-picker__overlay {
  position: fixed;
  inset: 0;
  z-index: 1050;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: flex-end;
  justify-content: center;
  padding: 1rem;
}
.ph-promo-picker__modal {
  width: min(560px, 100%);
  max-height: min(85vh, 720px);
  overflow: auto;
  background: var(--ph-surface);
  border-radius: 16px 16px 12px 12px;
  padding: 1rem 1rem 1.25rem;
  box-shadow: var(--ph-shadow-lg);
}
.ph-promo-picker__modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 0.85rem;
}
.ph-promo-picker__modal-header h3 {
  font-size: 1.1rem;
  font-weight: 800;
  color: var(--ph-text);
}
.ph-promo-picker__manual {
  display: flex;
  gap: 0.5rem;
  margin-bottom: 1rem;
}
.ph-promo-picker__input {
  flex: 1;
  border: 1px solid var(--ph-border);
  background: var(--ph-bg);
  border-radius: 10px;
  padding: 0.65rem 0.85rem;
  color: var(--ph-text);
}
.ph-promo-picker__apply-btn,
.ph-promo-picker__card-btn {
  border: 0;
  border-radius: 10px;
  background: var(--ph-primary);
  color: #fff;
  font-weight: 700;
  padding: 0.55rem 0.9rem;
}
.ph-promo-picker__apply-btn:disabled,
.ph-promo-picker__card-btn:disabled {
  opacity: 0.45;
}
.ph-promo-picker__list-label {
  font-size: 0.8rem;
  font-weight: 700;
  color: var(--ph-text-muted);
  margin-bottom: 0.55rem;
}
.ph-promo-picker__empty {
  text-align: center;
  color: var(--ph-text-muted);
  padding: 1.5rem 0.5rem;
  font-size: 0.92rem;
}
.ph-promo-picker__list {
  display: flex;
  flex-direction: column;
  gap: 0.65rem;
}
.ph-promo-picker__card {
  display: flex;
  gap: 0.75rem;
  align-items: flex-start;
  border: 1px solid var(--ph-primary-soft);
  border-radius: 12px;
  padding: 0.75rem;
  background: var(--ph-bg);
}
.ph-promo-picker__card--disabled {
  opacity: 0.72;
  border-color: var(--ph-border);
}
.ph-promo-picker__card-body {
  flex: 1;
  min-width: 0;
}
.ph-promo-picker__code {
  font-weight: 800;
  letter-spacing: 0.03em;
  color: var(--ph-text);
}
.ph-promo-picker__desc {
  color: var(--ph-text-muted);
  font-size: 0.85rem;
  margin-top: 0.2rem;
}
.ph-promo-picker__reason {
  color: #dc3545;
  font-size: 0.78rem;
  font-weight: 600;
  margin-top: 0.35rem;
}
.ph-promo-picker__save {
  color: var(--ph-primary-dark);
  font-size: 0.78rem;
  font-weight: 700;
  margin-top: 0.35rem;
}
@media (min-width: 768px) {
  .ph-promo-picker__overlay {
    align-items: center;
  }
  .ph-promo-picker__modal {
    border-radius: 16px;
  }
}
</style>
