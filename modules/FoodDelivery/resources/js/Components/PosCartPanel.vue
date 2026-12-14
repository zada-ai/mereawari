<script>
import PosCheckoutForm from './PosCheckoutForm.vue';

export default {
  components: { PosCheckoutForm },
  props: {
    lines: { type: Array, default: () => [] },
    totals: { type: Object, default: null },
    quoting: Boolean,
    submitting: Boolean,
    orderTypes: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    orderType: String,
    paymentMethod: String,
    customerName: String,
    customerMobile: String,
    tableNumber: String,
    deliveryAddress: String,
    notes: String,
  },
  emits: [
    'update:orderType',
    'update:paymentMethod',
    'update:customerName',
    'update:customerMobile',
    'update:tableNumber',
    'update:deliveryAddress',
    'update:notes',
    'update-quantity',
    'remove-line',
    'clear',
    'submit',
  ],
  computed: {
    lineTotal() {
      return (line) => {
        if (line.line_total != null) return line.line_total;
        return (line.unit_price || 0) * line.quantity;
      };
    },
  },
};
</script>

<template>
  <aside class="fd-pos__cart">
    <div class="fd-pos__cart-header d-flex justify-content-between align-items-center">
      <span>Cart ({{ lines.length }})</span>
      <button v-if="lines.length" type="button" class="btn btn-link btn-sm text-danger p-0" @click="$emit('clear')">
        Clear
      </button>
    </div>

    <div class="fd-pos__cart-lines">
      <div v-if="!lines.length" class="fd-pos__empty">Tap items to add them to the cart.</div>
      <div v-for="line in lines" :key="line.key" class="fd-pos__cart-line">
        <div class="fd-pos__cart-line-info">
          <div class="fd-pos__cart-line-name">{{ line.name }}</div>
          <div v-if="line.variant_labels?.length || line.addon_labels?.length" class="fd-pos__cart-line-meta">
            <span v-for="(label, index) in [...(line.variant_labels || []), ...(line.addon_labels || [])]" :key="index">
              {{ label }}<span v-if="index < [...(line.variant_labels || []), ...(line.addon_labels || [])].length - 1"> · </span>
            </span>
          </div>
          <div class="fd-pos__qty">
            <button type="button" @click="$emit('update-quantity', line.key, line.quantity - 1)">−</button>
            <span>{{ line.quantity }}</span>
            <button type="button" @click="$emit('update-quantity', line.key, line.quantity + 1)">+</button>
            <button type="button" class="ms-2 text-danger border-0 bg-transparent" @click="$emit('remove-line', line.key)">
              <i class="ri-delete-bin-line"></i>
            </button>
          </div>
        </div>
        <div class="fd-pos__cart-line-price">₹{{ Number(lineTotal(line)).toFixed(2) }}</div>
      </div>
    </div>

    <PosCheckoutForm
      :order-types="orderTypes"
      :payment-methods="paymentMethods"
      :order-type="orderType"
      :payment-method="paymentMethod"
      :customer-name="customerName"
      :customer-mobile="customerMobile"
      :table-number="tableNumber"
      :delivery-address="deliveryAddress"
      :notes="notes"
      :totals="totals"
      :quoting="quoting"
      :submitting="submitting"
      :disabled="!lines.length"
      @update:order-type="$emit('update:orderType', $event)"
      @update:payment-method="$emit('update:paymentMethod', $event)"
      @update:customer-name="$emit('update:customerName', $event)"
      @update:customer-mobile="$emit('update:customerMobile', $event)"
      @update:table-number="$emit('update:tableNumber', $event)"
      @update:delivery-address="$emit('update:deliveryAddress', $event)"
      @update:notes="$emit('update:notes', $event)"
      @submit="$emit('submit')"
    />
  </aside>
</template>
