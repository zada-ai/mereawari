<script>
export default {
  props: {
    orderTypes: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    orderType: String,
    paymentMethod: String,
    customerName: String,
    customerMobile: String,
    tableNumber: String,
    deliveryAddress: String,
    notes: String,
    totals: { type: Object, default: null },
    quoting: Boolean,
    submitting: Boolean,
    disabled: Boolean,
  },
  emits: [
    'update:orderType',
    'update:paymentMethod',
    'update:customerName',
    'update:customerMobile',
    'update:tableNumber',
    'update:deliveryAddress',
    'update:notes',
    'submit',
  ],
};
</script>

<template>
  <div class="fd-pos__checkout">
    <div class="row g-2">
      <div class="col-6 fd-pos__field">
        <label>Order type</label>
        <select
          class="form-select form-select-sm"
          :value="orderType"
          @change="$emit('update:orderType', $event.target.value)"
        >
          <option v-for="type in orderTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
        </select>
      </div>
      <div class="col-6 fd-pos__field">
        <label>Payment</label>
        <select
          class="form-select form-select-sm"
          :value="paymentMethod"
          @change="$emit('update:paymentMethod', $event.target.value)"
        >
          <option v-for="method in paymentMethods" :key="method.value" :value="method.value">{{ method.label }}</option>
        </select>
      </div>
    </div>

    <div v-if="orderType === 'dine_in'" class="fd-pos__field">
      <label>Table / token</label>
      <input
        class="form-control form-control-sm"
        :value="tableNumber"
        placeholder="e.g. T12"
        @input="$emit('update:tableNumber', $event.target.value)"
      />
    </div>

    <div v-if="['takeaway', 'pickup'].includes(orderType)" class="fd-pos__field">
      <label>Customer name</label>
      <input
        class="form-control form-control-sm"
        :value="customerName"
        placeholder="Optional"
        @input="$emit('update:customerName', $event.target.value)"
      />
    </div>

    <div v-if="orderType === 'pickup'" class="fd-pos__field">
      <label>Mobile</label>
      <input
        class="form-control form-control-sm"
        :value="customerMobile"
        placeholder="Customer mobile"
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
      <div class="fd-pos__totals-row"><span>Subtotal</span><span>₹{{ Number(totals.subtotal).toFixed(2) }}</span></div>
      <div v-if="totals.delivery_fee > 0" class="fd-pos__totals-row"><span>Delivery</span><span>₹{{ Number(totals.delivery_fee).toFixed(2) }}</span></div>
      <div v-if="totals.service_tax > 0" class="fd-pos__totals-row"><span>Tax</span><span>₹{{ Number(totals.service_tax).toFixed(2) }}</span></div>
      <div v-if="totals.convenience_fee > 0" class="fd-pos__totals-row"><span>Convenience</span><span>₹{{ Number(totals.convenience_fee).toFixed(2) }}</span></div>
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
