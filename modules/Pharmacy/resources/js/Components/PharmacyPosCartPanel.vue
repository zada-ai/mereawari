<script>
import PharmacyPosCheckoutForm from './PharmacyPosCheckoutForm.vue';

export default {
  components: { PharmacyPosCheckoutForm },
  props: {
    lines: { type: Array, default: () => [] },
    totals: { type: Object, default: null },
    quoting: Boolean,
    submitting: Boolean,
    paymentMethods: { type: Array, default: () => [] },
    paymentMethod: String,
    customerName: String,
    customerMobile: String,
    notes: String,
  },
  emits: [
    'update:paymentMethod',
    'update:customerName',
    'update:customerMobile',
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
      <div v-if="!lines.length" class="fd-pos__empty">Tap products to add them to the cart.</div>
      <div v-for="line in lines" :key="line.key" class="fd-pos__cart-line">
        <div class="fd-pos__cart-line-info">
          <div class="fd-pos__cart-line-name">{{ line.name }}</div>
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

    <PharmacyPosCheckoutForm
      :payment-methods="paymentMethods"
      :payment-method="paymentMethod"
      :customer-name="customerName"
      :customer-mobile="customerMobile"
      :notes="notes"
      :totals="totals"
      :quoting="quoting"
      :submitting="submitting"
      :disabled="!lines.length"
      @update:payment-method="$emit('update:paymentMethod', $event)"
      @update:customer-name="$emit('update:customerName', $event)"
      @update:customer-mobile="$emit('update:customerMobile', $event)"
      @update:notes="$emit('update:notes', $event)"
      @submit="$emit('submit')"
    />
  </aside>
</template>
