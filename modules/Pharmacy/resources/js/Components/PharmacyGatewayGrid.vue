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

      return `${base}${separator}user_id=${this.userId}&pharmacy_order_id=${this.orderId}&amount=${this.amount}&payment_for=pharmacy`;
    },
  },
};
</script>

<template>
  <div class="ph-gateway-grid">
    <p v-if="!enabledGateways.length" class="ph-gateway-grid__empty">
      No online payment methods are enabled. Contact support or choose another payment option.
    </p>
    <a
      v-for="gateway in enabledGateways"
      :key="gateway.gateway"
      :href="gatewayHref(gateway)"
      class="ph-gateway-grid__item"
    >
      <img :src="gateway.image" :alt="gateway.gateway" />
    </a>
  </div>
</template>

<style scoped>
.ph-gateway-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 0.75rem;
}

.ph-gateway-grid__item {
  display: flex;
  align-items: center;
  justify-content: center;
  min-height: 72px;
  padding: 0.75rem;
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-md);
  background: var(--ph-surface);
  transition: box-shadow 0.15s ease;
}

.ph-gateway-grid__item:hover {
  box-shadow: var(--ph-shadow-md);
}

.ph-gateway-grid__item img {
  max-width: 120px;
  max-height: 40px;
  object-fit: contain;
}

.ph-gateway-grid__empty {
  margin: 0;
  color: var(--ph-text-muted);
  font-size: 0.9rem;
}
</style>
