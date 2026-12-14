<script setup>
import SpBadge from './SpBadge.vue';
import SpButton from './SpButton.vue';

defineProps({
  order: { type: Object, required: true },
  countdownLabel: { type: String, default: '' },
  countdownUrgent: { type: Boolean, default: false },
  actions: { type: Array, default: () => [] },
});

const emit = defineEmits(['action', 'view']);

const channelVariant = (channel) => (channel === 'pos' ? 'info' : 'primary');
</script>

<template>
  <article class="sp-order-card">
    <div class="sp-order-card__header">
      <div>
        <strong>#{{ order.order_no || order.id }}</strong>
        <div class="sp-order-card__meta">
          {{ order.customer_name || 'Customer' }}
          <span v-if="order.created_at"> · {{ order.created_at }}</span>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <SpBadge v-if="order.order_channel" :variant="channelVariant(order.order_channel)">
          {{ order.order_channel }}
        </SpBadge>
        <SpBadge variant="neutral">{{ order.status_label || order.status }}</SpBadge>
      </div>
    </div>

    <div class="sp-body">
      <div v-if="order.items_summary">{{ order.items_summary }}</div>
      <div v-else-if="order.items?.length">
        <span v-for="(item, i) in order.items.slice(0, 3)" :key="i">
          {{ item.name }}<span v-if="i < Math.min(order.items.length, 3) - 1">, </span>
        </span>
        <span v-if="order.items.length > 3"> +{{ order.items.length - 3 }} more</span>
      </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mt-2">
      <strong class="sp-stat-value" style="font-size:1.125rem">{{ order.total_formatted || order.total }}</strong>
      <span
        v-if="countdownLabel"
        class="sp-badge"
        :class="countdownUrgent ? 'sp-badge--danger' : 'sp-badge--warning'"
      >
        {{ countdownLabel }}
      </span>
    </div>

    <div class="sp-order-card__actions">
      <SpButton variant="ghost" size="sm" @click="emit('view', order)">View</SpButton>
      <SpButton
        v-for="action in actions"
        :key="action.key"
        :variant="action.variant || 'primary'"
        size="sm"
        @click="emit('action', action.key, order)"
      >
        {{ action.label }}
      </SpButton>
    </div>
  </article>
</template>
