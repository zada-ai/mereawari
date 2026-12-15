<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { usePharmacyStoreOrderRealtime } from '../../../composables/usePharmacyStoreOrderRealtime.js';
import SpDetailPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpDetailPageTemplate.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';

const normalizeOrderStatus = (status) => {
  if (status && typeof status === 'object') {
    return String(status.value || status.name || '').toLowerCase();
  }

  return String(status || '').toLowerCase();
};

export default {
  components: { PharmacyStorePortalLayout, Link, SpDetailPageTemplate, SpCard, SpButton, SpBadge },
  props: {
    order: Object,
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const { acknowledgeOrder } = usePharmacyStoreOrderRealtime();

    const orderStatus = computed(() => normalizeOrderStatus(props.order?.status));

    const orderTypeLabel = computed(() => {
      const type = props.order?.type?.value || props.order?.type;
      return String(type || '').replaceAll('_', ' ');
    });

    const isPickup = computed(() => (props.order?.type?.value || props.order?.type) === 'pickup');

    const isPos = computed(() => (props.order?.channel?.value || props.order?.channel) === 'pos');

    const printReceipt = () => {
      router.visit(`/pharmacy-delivery/store/pos/orders/${props.order.id}/receipt`);
    };

    const customerLabel = computed(
      () => props.order?.user?.name || props.order?.user?.mobile || 'Customer',
    );

    const paymentLabel = computed(() => {
      const method = props.order?.payment_method?.value || props.order?.payment_method;
      return method ? String(method).toUpperCase() : '—';
    });

    const performAction = async (path, confirmText) => {
      if (!props.order?.id) {
        Swal.fire('Error', 'Order id is missing. Refresh the page and try again.', 'error');
        return;
      }

      const result = await Swal.fire({
        title: confirmText,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes',
        cancelButtonText: 'Cancel',
      });

      if (!result.isConfirmed) {
        return;
      }

      try {
        await axios.post(`/pharmacy-delivery/store/orders/${props.order.id}/${path}`);

        if (['accept', 'reject'].includes(path)) {
          await acknowledgeOrder(props.order.id);
        }

        router.reload();
      } catch (error) {
        Swal.fire(
          'Error',
          error.response?.data?.message
            || error.response?.data?.alertMessage
            || 'Unable to update order status.',
          'error',
        );
      }
    };

    const accept = () => performAction('accept', 'Accept this order?');
    const reject = () => performAction('reject', 'Reject this order?');
    const dispensing = () => performAction('dispensing', 'Mark as dispensing?');
    const ready = () => performAction('ready', 'Mark ready?');
    const complete = () => performAction('complete', 'Mark order complete?');

    const needsRxReview = computed(() => orderStatus.value === 'awaiting_rx_verification');

    return {
      orderStatus,
      orderTypeLabel,
      isPickup,
      isPos,
      printReceipt,
      customerLabel,
      paymentLabel,
      accept,
      reject,
      dispensing,
      ready,
      complete,
      needsRxReview,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout :title="`Order #${order.order_no}`" :store-portal="storePortal" :app_for="app_for">
    <SpDetailPageTemplate :title="`Order #${order.order_no}`" subtitle="Order details">
      <template #actions>
        <Link href="/pharmacy-delivery/store/orders" class="sp-btn sp-btn--ghost sp-btn--sm">← Back to orders</Link>
        <SpButton v-if="isPos" variant="secondary" size="sm" @click="printReceipt">Receipt</SpButton>
      </template>

      <template #main>
        <SpCard>
          <div class="sp-section-title mb-3">Items</div>
          <ul class="list-group list-group-flush">
            <li v-for="item in order.items" :key="item.id" class="list-group-item px-0 d-flex justify-content-between">
              <span>{{ item.quantity }} × {{ item.product?.name || 'Item' }}</span>
              <span>₹{{ Number(item.price).toFixed(2) }}</span>
            </li>
          </ul>
        </SpCard>
      </template>

      <template #sidebar>
        <SpCard>
          <div class="vstack gap-2">
            <div class="d-flex flex-wrap gap-1">
              <SpBadge v-if="isPos" variant="primary">POS</SpBadge>
              <SpBadge v-else variant="neutral">Online</SpBadge>
              <SpBadge v-if="order.type" variant="neutral" class="text-capitalize">{{ orderTypeLabel }}</SpBadge>
            </div>
            <div><strong>Status:</strong> <span class="text-capitalize">{{ orderStatus }}</span></div>
            <div><strong>Customer:</strong> {{ customerLabel }}</div>
            <div v-if="order.user?.mobile"><strong>Mobile:</strong> {{ order.user.mobile }}</div>
            <div><strong>Total:</strong> ₹{{ Number(order.total_price).toFixed(2) }}</div>
            <div v-if="order.delivery_address"><strong>Delivery:</strong> {{ order.delivery_address }}</div>
            <div><strong>Payment:</strong> {{ paymentLabel }}</div>
            <div v-if="order.otp"><strong>OTP:</strong> {{ order.otp }}</div>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <Link v-if="needsRxReview" href="/pharmacy-delivery/store/prescriptions" class="sp-btn sp-btn--secondary sp-btn--sm">Review Rx</Link>
              <SpButton v-if="orderStatus === 'placed'" variant="primary" size="sm" @click.stop="accept">Accept</SpButton>
              <SpButton v-if="orderStatus === 'placed' || orderStatus === 'store_accepted'" variant="danger" size="sm" @click.stop="reject">Reject</SpButton>
              <SpButton v-if="orderStatus === 'store_accepted'" variant="primary" size="sm" @click.stop="dispensing">Dispensing</SpButton>
              <SpButton v-if="orderStatus === 'dispensing'" variant="secondary" size="sm" @click.stop="ready">Ready</SpButton>
              <SpButton v-if="orderStatus === 'ready_for_pickup' && isPickup" variant="primary" size="sm" @click.stop="complete">Complete</SpButton>
            </div>
          </div>
        </SpCard>
      </template>
    </SpDetailPageTemplate>
  </PharmacyStorePortalLayout>
</template>
