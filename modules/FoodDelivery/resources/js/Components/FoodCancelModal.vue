<template>
  <div v-if="open" class="food-cancel-modal" @click.self="close">
    <div class="food-cancel-modal__sheet" role="dialog" aria-modal="true">
      <div class="food-cancel-modal__header">
        <button
          v-if="step === 1"
          type="button"
          class="food-cancel-modal__icon-btn"
          @click="step = 0"
        >
          <i class="ri-arrow-left-line"></i>
        </button>
        <h3 class="food-cancel-modal__title">
          {{ step === 0 ? 'Why are you cancelling?' : 'Confirm cancellation' }}
        </h3>
        <button type="button" class="food-cancel-modal__icon-btn" @click="close">
          <i class="ri-close-line"></i>
        </button>
      </div>

      <div v-if="error" class="food-cancel-modal__error">{{ error }}</div>

      <div v-if="loading" class="food-cancel-modal__loading">
        <span class="spinner-border spinner-border-sm"></span>
        Loading…
      </div>

      <template v-else-if="quote && quote.can_cancel === false">
        <p class="food-cancel-modal__blocked">
          {{ quote.warning_message || 'This order can no longer be cancelled after the driver has picked up your food.' }}
        </p>
      </template>

      <template v-else-if="step === 0">
        <ul class="food-cancel-modal__reasons">
          <li v-for="reason in reasons" :key="reason.code">
            <button type="button" class="food-cancel-modal__reason" @click="selectReason(reason)">
              <span>{{ reason.label }}</span>
              <i class="ri-arrow-right-s-line"></i>
            </button>
          </li>
        </ul>
        <p v-if="!reasons.length" class="text-muted small mb-0">No cancellation reasons available.</p>
      </template>

      <template v-else>
        <p v-if="selectedReason" class="food-cancel-modal__selected">{{ selectedReason.label }}</p>
        <div
          class="food-cancel-modal__warning"
          :class="{ 'food-cancel-modal__warning--danger': !canCancel }"
        >
          {{ warningMessage }}
        </div>

        <label v-if="selectedReason?.requires_note" class="food-cancel-modal__note">
          <span>Please tell us more</span>
          <textarea v-model="note" rows="3" class="form-control" />
        </label>

        <div class="food-cancel-modal__fee">
          <div class="food-cancel-modal__fee-title">Fee breakdown</div>
          <template v-if="visibleBreakdown.length">
            <div
              v-for="row in visibleBreakdown"
              :key="row.code"
              class="food-cancel-modal__fee-row"
            >
              <span>{{ row.label || row.code }}</span>
              <strong>₹{{ Number(row.amount || 0).toFixed(2) }}</strong>
            </div>
            <hr />
          </template>
          <div class="food-cancel-modal__fee-row food-cancel-modal__fee-row--emph">
            <span>You pay</span>
            <strong>₹{{ Number(quote?.fee || 0).toFixed(2) }}</strong>
          </div>
          <div v-if="showRefund" class="food-cancel-modal__fee-row">
            <span>Refund amount</span>
            <strong>₹{{ Number(quote?.refund_amount || 0).toFixed(2) }}</strong>
          </div>
        </div>

        <p v-if="helperMessage" class="food-cancel-modal__helper">{{ helperMessage }}</p>

        <button
          type="button"
          class="food-cancel-modal__confirm"
          :disabled="!canConfirm || confirming"
          @click="confirm"
        >
          <span v-if="confirming" class="spinner-border spinner-border-sm"></span>
          <span v-else>Confirm cancellation</span>
        </button>
      </template>
    </div>
  </div>
</template>

<script>
export default {
  name: 'FoodCancelModal',
  props: {
    open: { type: Boolean, default: false },
    orderId: { type: String, required: true },
    orderIsPaid: { type: Boolean, default: true },
    loadReasons: { type: Function, required: true },
    loadQuote: { type: Function, required: true },
    submitCancel: { type: Function, required: true },
  },
  emits: ['close', 'cancelled'],
  data() {
    return {
      step: 0,
      loading: false,
      confirming: false,
      error: '',
      reasons: [],
      quote: null,
      selectedReason: null,
      note: '',
    };
  },
  computed: {
    canCancel() {
      return this.quote?.can_cancel !== false;
    },
    showRefund() {
      if (!this.orderIsPaid) return false;
      if (this.quote?.show_refund === false || this.quote?.is_paid === false) return false;
      if (this.quote?.fee_collection?.mode) return false;
      return true;
    },
    visibleBreakdown() {
      const rows = Array.isArray(this.quote?.breakdown) ? this.quote.breakdown : [];
      if (this.showRefund) return rows;
      return rows.filter((row) => {
        const code = String(row.code || '').toLowerCase();
        const label = String(row.label || '').toLowerCase();
        if (['paid_total', 'delivery_refund', 'refund_amount'].includes(code)) return false;
        if (label.includes('refund') || label.includes('order total paid')) return false;
        return true;
      });
    },
    warningMessage() {
      return this.quote?.warning_message
        || 'Your food is being prepared. Cancelling now will incur a fee.';
    },
    helperMessage() {
      return this.quote?.refund_eta_message || '';
    },
    canConfirm() {
      if (!this.canCancel || this.confirming) return false;
      if (this.selectedReason?.requires_note && !String(this.note || '').trim()) return false;
      return true;
    },
  },
  watch: {
    open: {
      immediate: true,
      async handler(isOpen) {
        if (!isOpen) return;
        this.step = 0;
        this.error = '';
        this.selectedReason = null;
        this.note = '';
        await this.bootstrap();
      },
    },
  },
  methods: {
    close() {
      this.$emit('close');
    },
    async bootstrap() {
      this.loading = true;
      this.error = '';
      try {
        const [reasons, quote] = await Promise.all([
          this.loadReasons(),
          this.loadQuote(this.orderId),
        ]);
        this.reasons = Array.isArray(reasons) ? reasons : [];
        this.quote = quote || null;
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load cancellation details.';
      } finally {
        this.loading = false;
      }
    },
    async selectReason(reason) {
      this.selectedReason = reason;
      this.step = 1;
      this.loading = true;
      this.error = '';
      try {
        this.quote = await this.loadQuote(this.orderId, reason.code);
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load fee quote.';
      } finally {
        this.loading = false;
      }
    },
    async confirm() {
      if (!this.canConfirm) return;
      this.confirming = true;
      this.error = '';
      try {
        const updated = await this.submitCancel({
          orderId: this.orderId,
          reasonCode: this.selectedReason?.code,
          reason: this.note.trim() || undefined,
          idempotencyKey: `web-${this.orderId}-${Date.now()}`,
        });
        this.$emit('cancelled', updated);
        this.close();
      } catch (e) {
        this.error = e.response?.data?.message
          || e.response?.data?.errors?.order?.[0]
          || 'Unable to cancel order.';
      } finally {
        this.confirming = false;
      }
    },
  },
};
</script>

<style scoped>
.food-cancel-modal {
  position: fixed;
  inset: 0;
  z-index: 1080;
  background: rgba(15, 23, 42, 0.45);
  display: flex;
  align-items: flex-end;
  justify-content: center;
  padding: 16px;
}
.food-cancel-modal__sheet {
  width: min(520px, 100%);
  max-height: min(82vh, 720px);
  overflow: auto;
  background: #fff;
  border-radius: 16px 16px 12px 12px;
  padding: 16px;
  box-shadow: 0 18px 40px rgba(15, 23, 42, 0.2);
}
.food-cancel-modal__header {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 12px;
}
.food-cancel-modal__title {
  flex: 1;
  margin: 0;
  font-size: 1.05rem;
  font-weight: 700;
}
.food-cancel-modal__icon-btn {
  border: 0;
  background: transparent;
  width: 36px;
  height: 36px;
  border-radius: 999px;
  font-size: 1.25rem;
}
.food-cancel-modal__error {
  background: #fee2e2;
  color: #b91c1c;
  border-radius: 10px;
  padding: 10px 12px;
  margin-bottom: 12px;
  font-size: 0.875rem;
}
.food-cancel-modal__loading,
.food-cancel-modal__blocked {
  padding: 24px 8px;
  text-align: center;
  color: #475569;
}
.food-cancel-modal__reasons {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  gap: 8px;
}
.food-cancel-modal__reason {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  border: 1px solid #e2e8f0;
  background: #fff;
  border-radius: 12px;
  padding: 12px 14px;
  text-align: left;
  font-weight: 600;
}
.food-cancel-modal__selected {
  font-weight: 700;
  color: #64748b;
  margin-bottom: 10px;
}
.food-cancel-modal__warning {
  background: #fff7ed;
  color: #9a3412;
  border-radius: 12px;
  padding: 12px;
  font-weight: 600;
  line-height: 1.4;
  margin-bottom: 12px;
  white-space: normal;
}
.food-cancel-modal__warning--danger {
  background: #fee2e2;
  color: #b91c1c;
}
.food-cancel-modal__note {
  display: grid;
  gap: 6px;
  margin-bottom: 12px;
  font-size: 0.875rem;
  font-weight: 600;
}
.food-cancel-modal__fee {
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  padding: 12px;
  margin-bottom: 12px;
}
.food-cancel-modal__fee-title {
  font-weight: 800;
  margin-bottom: 8px;
}
.food-cancel-modal__fee-row {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 6px;
  font-size: 0.925rem;
}
.food-cancel-modal__fee-row--emph {
  font-weight: 700;
}
.food-cancel-modal__helper {
  color: #64748b;
  font-size: 0.85rem;
  line-height: 1.4;
  margin-bottom: 12px;
}
.food-cancel-modal__confirm {
  width: 100%;
  border: 0;
  border-radius: 12px;
  background: #b91c1c;
  color: #fff;
  font-weight: 700;
  padding: 12px 16px;
}
.food-cancel-modal__confirm:disabled {
  opacity: 0.55;
}
</style>
