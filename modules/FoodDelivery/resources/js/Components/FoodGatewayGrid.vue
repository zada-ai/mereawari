<script>
export default {
  props: {
    gateways: {
      type: Array,
      default: () => [],
    },
    userId: {
      type: [Number, String],
      required: true,
    },
    orderId: {
      type: String,
      required: true,
    },
    amount: {
      type: [Number, String],
      required: true,
    },
  },
  computed: {
    enabledGateways() {
      return (this.gateways || []).filter((gateway) => gateway.enabled && !gateway.is_card);
    },
  },
  methods: {
    gatewayHref(gateway) {
      const base = gateway.url || '';
      const separator = base.includes('?') ? '&' : '?';

      return `${base}${separator}user_id=${this.userId}&food_order_id=${this.orderId}&amount=${this.amount}&payment_for=food`;
    },
  },
};
</script>

<template>
  <div class="food-gateway-grid">
    <p v-if="!enabledGateways.length" class="food-gateway-grid__empty">
      No online payment methods are enabled. Contact support or choose another payment option.
    </p>
    <a
      v-for="gateway in enabledGateways"
      :key="gateway.gateway"
      :href="gatewayHref(gateway)"
      class="food-gateway-grid__item"
    >
      <img :src="gateway.image" :alt="gateway.gateway" />
    </a>
  </div>
</template>

<style scoped>
.food-gateway-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 0.75rem;
}

.food-gateway-grid__item {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 72px;
  padding: 0.75rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: 12px;
  background: #fff;
  transition: box-shadow 0.15s ease;
}

.food-gateway-grid__item:hover {
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
}

.food-gateway-grid__item img {
  max-width: 120px;
  max-height: 40px;
  object-fit: contain;
}

.food-gateway-grid__empty {
  margin: 0;
  color: var(--fd-muted, #64748b);
  font-size: 0.9rem;
}
</style>
