<script>
import PosLayout from '../../../Components/PosLayout.vue';
import SpButton from '../../../Components/store-ui/SpButton.vue';
import SpCard from '../../../Components/store-ui/SpCard.vue';
import { Link } from '@inertiajs/vue3';

export default {
  components: { PosLayout, Link, SpButton, SpCard },
  props: {
    order: Object,
    store: Object,
    storePortal: Object,
  },
  methods: {
    printReceipt() {
      window.print();
    },
    lineMeta(item) {
      const parts = [];
      if (item.variations?.variant_option_ids?.length) {
        parts.push('Customized');
      }
      return parts.join(' · ');
    },
    formatLabel(value, fallback = '—') {
      const raw = value?.label || value?.value || value;
      if (!raw) return fallback;
      return String(raw).replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
    },
    paymentLabel() {
      return this.formatLabel(this.order.payment_method, 'Paid');
    },
    orderTypeLabel() {
      return this.formatLabel(this.order.order_type);
    },
    channelLabel() {
      return this.formatLabel(this.order.order_channel, 'POS');
    },
  },
};
</script>

<template>
  <PosLayout :store="store" :store-portal="storePortal" title="Receipt">
    <SpCard class="fd-pos-receipt">
      <div class="text-center mb-3">
        <div class="fw-bold fs-5">{{ store.name }}</div>
        <div class="sp-caption">{{ store.address }}</div>
      </div>

      <div class="d-flex justify-content-between small sp-caption mb-2">
        <span>#{{ order.order_no }}</span>
        <span>{{ new Date(order.created_at).toLocaleString() }}</span>
      </div>

      <div class="small mb-3">
        <div><strong>Channel:</strong> {{ channelLabel() }}</div>
        <div><strong>Type:</strong> {{ orderTypeLabel() }}</div>
        <div v-if="order.table_number"><strong>Table:</strong> {{ order.table_number }}</div>
        <div v-if="order.customer_name"><strong>Customer:</strong> {{ order.customer_name }}</div>
        <div v-if="order.customer_mobile"><strong>Mobile:</strong> {{ order.customer_mobile }}</div>
        <div v-if="order.delivery_address"><strong>Address:</strong> {{ order.delivery_address }}</div>
        <div><strong>Payment:</strong> {{ paymentLabel() }}</div>
      </div>

      <hr />

      <div v-for="item in order.items" :key="item.id" class="d-flex justify-content-between small py-1">
        <div>
          {{ item.quantity }} × {{ item.menu_item?.name || 'Item' }}
          <div v-if="lineMeta(item)" class="sp-caption">{{ lineMeta(item) }}</div>
        </div>
        <div>₹{{ Number(item.price).toFixed(2) }}</div>
      </div>

      <hr />

      <div class="small">
        <div class="d-flex justify-content-between"><span>Subtotal</span><span>₹{{ Number(order.base_price).toFixed(2) }}</span></div>
        <div v-if="order.delivery_fee > 0" class="d-flex justify-content-between"><span>Delivery</span><span>₹{{ Number(order.delivery_fee).toFixed(2) }}</span></div>
        <div v-if="order.service_tax > 0" class="d-flex justify-content-between"><span>Tax</span><span>₹{{ Number(order.service_tax).toFixed(2) }}</span></div>
        <div class="d-flex justify-content-between fw-bold fs-6 mt-2"><span>Total</span><span>₹{{ Number(order.total_price).toFixed(2) }}</span></div>
      </div>

      <div class="fd-pos-receipt__actions d-flex gap-2 mt-4">
        <SpButton variant="primary" class="flex-grow-1" @click="printReceipt">Print</SpButton>
        <Link href="/food-delivery/store/pos" class="sp-btn sp-btn--secondary flex-grow-1">
          New order
        </Link>
      </div>
    </SpCard>
  </PosLayout>
</template>
