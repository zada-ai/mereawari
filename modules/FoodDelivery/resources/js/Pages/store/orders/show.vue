<script>
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { useStoreOrderRealtime } from '../../../composables/useStoreOrderRealtime.js';
import SpDetailPageTemplate from '../../../Components/store-ui/SpDetailPageTemplate.vue';
import SpCard from '../../../Components/store-ui/SpCard.vue';
import SpButton from '../../../Components/store-ui/SpButton.vue';
import SpBadge from '../../../Components/store-ui/SpBadge.vue';

const normalizeOrderStatus = (status) => {
  if (status && typeof status === 'object') {
    return String(status.value || status.name || '').toLowerCase();
  }

  return String(status || '').toLowerCase();
};

export default {
  components: { StorePortalLayout, Link, SpDetailPageTemplate, SpCard, SpButton, SpBadge },
  props: {
    order: Object,
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const { acknowledgeOrder } = useStoreOrderRealtime();

    const orderStatus = computed(() => normalizeOrderStatus(props.order?.status));

    const isPos = computed(() => (props.order?.order_channel?.value || props.order?.order_channel) === 'pos');

    const orderTypeLabel = computed(() => {
      const type = props.order?.order_type?.value || props.order?.order_type;
      return String(type || '').replaceAll('_', ' ');
    });

    const customerLabel = computed(
      () => props.order?.customer_name || props.order?.user?.name || props.order?.user?.mobile || 'Customer',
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
        await axios.post(`/food-delivery/store/orders/${props.order.id}/${path}`);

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
    const preparing = () => performAction('preparing', 'Mark as preparing?');
    const ready = () => performAction('ready', 'Mark ready for pickup?');
    const complete = () => performAction('complete', 'Mark order complete?');

    const printReceipt = () => {
      router.visit(`/food-delivery/store/pos/orders/${props.order.id}/receipt`);
    };

    return {
      orderStatus,
      isPos,
      orderTypeLabel,
      customerLabel,
      paymentLabel,
      accept,
      reject,
      preparing,
      ready,
      complete,
      printReceipt,
    };
  },
};
</script>

<template>
  <StorePortalLayout :title="`Order #${order.order_no}`" :store-portal="storePortal" :app_for="app_for">
    <SpDetailPageTemplate :title="`Order #${order.order_no}`" subtitle="Order details">
      <template #actions>
        <Link href="/food-delivery/store/orders" class="sp-btn sp-btn--ghost sp-btn--sm">← Back to orders</Link>
        <SpButton v-if="isPos" variant="secondary" size="sm" @click="printReceipt">Receipt</SpButton>
      </template>

      <template #main>
        <SpCard>
          <div class="sp-section-title mb-3">Items</div>
          <ul class="list-group list-group-flush">
            <li v-for="item in order.items" :key="item.id" class="list-group-item px-0 d-flex justify-content-between">
              <span>{{ item.quantity }} × {{ item.menu_item?.name || 'Item' }}</span>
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
              <SpBadge v-if="order.order_type" variant="neutral" class="text-capitalize">{{ orderTypeLabel }}</SpBadge>
            </div>
            <div><strong>Status:</strong> <span class="text-capitalize">{{ orderStatus }}</span></div>
            <div><strong>Customer:</strong> {{ customerLabel }}</div>
            <div v-if="order.customer_mobile"><strong>Mobile:</strong> {{ order.customer_mobile }}</div>
            <div v-if="order.table_number"><strong>Table:</strong> {{ order.table_number }}</div>
            <div><strong>Total:</strong> ₹{{ Number(order.total_price).toFixed(2) }}</div>
            <div v-if="order.delivery_address"><strong>Delivery:</strong> {{ order.delivery_address }}</div>
            <div v-if="isPos"><strong>Payment:</strong> {{ paymentLabel }}</div>
            <div class="d-flex flex-wrap gap-2 mt-2">
              <SpButton v-if="orderStatus === 'placed'" variant="primary" size="sm" @click.stop="accept">Accept</SpButton>
              <SpButton v-if="orderStatus === 'placed'" variant="danger" size="sm" @click.stop="reject">Reject</SpButton>
              <SpButton v-if="orderStatus === 'store_accepted'" variant="primary" size="sm" @click.stop="preparing">Preparing</SpButton>
              <SpButton v-if="orderStatus === 'store_accepted' || orderStatus === 'preparing'" variant="secondary" size="sm" @click.stop="ready">Ready</SpButton>
              <SpButton v-if="orderStatus === 'ready_for_pickup'" variant="primary" size="sm" @click.stop="complete">Complete</SpButton>
            </div>
          </div>
        </SpCard>
      </template>
    </SpDetailPageTemplate>
  </StorePortalLayout>
</template>
