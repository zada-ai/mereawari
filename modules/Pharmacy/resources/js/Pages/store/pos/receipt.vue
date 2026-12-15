<script>
import PharmacyPosLayout from '../../../Components/PharmacyPosLayout.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import { Link } from '@inertiajs/vue3';

export default {
  components: { PharmacyPosLayout, Link, SpButton, SpCard },
  props: {
    order: Object,
    store: Object,
    storePortal: Object,
  },
  methods: {
    printReceipt() {
      window.print();
    },
    formatLabel(value, fallback = '—') {
      const raw = value?.label || value?.value || value;
      if (!raw) return fallback;
      return String(raw).replaceAll('_', ' ').replace(/\b\w/g, (c) => c.toUpperCase());
    },
    paymentLabel() {
      return this.formatLabel(this.order.payment_method, 'Paid');
    },
    channelLabel() {
      return this.formatLabel(this.order.channel, 'POS');
    },
  },
};
</script>

<template>
  <PharmacyPosLayout :store="store" :store-portal="storePortal" title="Receipt">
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
        <div v-if="order.customer_name"><strong>Customer:</strong> {{ order.customer_name }}</div>
        <div v-if="order.customer_mobile"><strong>Mobile:</strong> {{ order.customer_mobile }}</div>
        <div><strong>Payment:</strong> {{ paymentLabel() }}</div>
      </div>

      <hr />

      <div v-for="item in order.items" :key="item.id" class="d-flex justify-content-between small py-1">
        <div>{{ item.quantity }} × {{ item.product?.name || 'Item' }}</div>
        <div>₹{{ Number(item.price).toFixed(2) }}</div>
      </div>

      <hr />

      <div class="small">
        <div class="d-flex justify-content-between fw-bold fs-6 mt-2"><span>Total</span><span>₹{{ Number(order.total_price).toFixed(2) }}</span></div>
      </div>

      <div class="fd-pos-receipt__actions d-flex gap-2 mt-4">
        <SpButton variant="primary" class="flex-grow-1" @click="printReceipt">Print</SpButton>
        <Link href="/pharmacy-delivery/store/pos" class="sp-btn sp-btn--secondary flex-grow-1">
          New order
        </Link>
      </div>
    </SpCard>
  </PharmacyPosLayout>
</template>
