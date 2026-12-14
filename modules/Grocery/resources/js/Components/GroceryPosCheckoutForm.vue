<script>
export default {
  props: {
    paymentMethods: { type: Array, default: () => [] },
    paymentMethod: String,
    customerName: String,
    customerMobile: String,
    notes: String,
    totals: { type: Object, default: null },
    quoting: Boolean,
    submitting: Boolean,
    disabled: Boolean,
  },
  emits: [
    'update:paymentMethod',
    'update:customerName',
    'update:customerMobile',
    'update:notes',
    'submit',
  ],
};
</script>

<template>
  <div class="fd-pos__checkout">
    <div class="fd-pos__field">
      <label>Payment</label>
      <select
        class="form-select form-select-sm"
        :value="paymentMethod"
        @change="$emit('update:paymentMethod', $event.target.value)"
      >
        <option v-for="method in paymentMethods" :key="method.value" :value="method.value">{{ method.label }}</option>
      </select>
    </div>

    <div class="fd-pos__field">
      <label>Customer name</label>
      <input
        class="form-control form-control-sm"
        :value="customerName"
        placeholder="Optional"
        @input="$emit('update:customerName', $event.target.value)"
      />
    </div>

    <div class="fd-pos__field">
      <label>Mobile</label>
      <input
        class="form-control form-control-sm"
        :value="customerMobile"
        placeholder="Optional"
        @input="$emit('update:customerMobile', $event.target.value)"
      />
    </div>

    <div class="fd-pos__field">
      <label>Notes</label>
      <input
        class="form-control form-control-sm"
        :value="notes"
        placeholder="Optional order notes"
        @input="$emit('update:notes', $event.target.value)"
      />
    </div>

    <div v-if="totals" class="fd-pos__totals">
      <div class="fd-pos__totals-row fd-pos__totals-row--total">
        <span>Total</span>
        <span>₹{{ Number(totals.total).toFixed(2) }}</span>
      </div>
    </div>

    <button
      type="button"
      class="fd-pos__submit"
      :disabled="disabled || submitting || quoting"
      @click="$emit('submit')"
    >
      {{ submitting ? 'Placing order…' : quoting ? 'Calculating…' : 'Place order & mark paid' }}
    </button>
  </div>
</template>
