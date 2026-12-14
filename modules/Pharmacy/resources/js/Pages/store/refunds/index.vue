<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpDataTable from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpDataTable.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';

const columns = [
  { key: 'order', label: 'Order' },
  { key: 'customer', label: 'Customer' },
  { key: 'amount', label: 'Amount' },
  { key: 'status', label: 'Status' },
  { key: 'reason', label: 'Reason' },
  { key: 'date', label: 'Date' },
  { key: 'action', label: '' },
];

export default {
  components: { PharmacyStorePortalLayout, Head, Link, SpListPageTemplate, SpDataTable, SpBadge, SpButton },
  props: { storePortal: Object, app_for: String },
  setup() {
    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);

    const fetchDatas = async (page = 1) => {
      loading.value = true;
      try {
        const { data } = await axios.get('/pharmacy-delivery/store/refunds/list', { params: { page, limit: 15 } });
        results.value = data.results;
        paginator.value = data.paginator;
      } finally {
        loading.value = false;
      }
    };

    const statusLabel = (status) => String(status || '').replaceAll('_', ' ');
    const formatDate = (d) => (d ? new Date(d).toLocaleString() : '—');
    const money = (v) => `₹${Number(v || 0).toFixed(2)}`;

    onMounted(() => fetchDatas(1));

    return { columns, results, paginator, loading, fetchDatas, statusLabel, formatDate, money };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Refunds" :storePortal="storePortal" :app_for="app_for">
    <Head title="Refunds" />
    <SpListPageTemplate title="Refunds & cancellations" subtitle="Read-only view of refund requests linked to your orders">
      <SpDataTable
        :columns="columns"
        :rows="results"
        :loading="loading"
        :pagination="{ page: paginator.current_page, limit: 15, total: paginator.total }"
        empty-title="No refund requests yet"
        @page-change="fetchDatas"
      >
        <template #cell-order="{ row }"><code>#{{ row.order?.order_no }}</code></template>
        <template #cell-customer="{ row }">{{ row.user?.name || row.user?.mobile || '—' }}</template>
        <template #cell-amount="{ row }">{{ money(row.refund_amount) }}</template>
        <template #cell-status="{ row }">
          <SpBadge variant="neutral" class="text-capitalize">{{ statusLabel(row.status) }}</SpBadge>
        </template>
        <template #cell-reason="{ row }"><span class="sp-caption">{{ row.reason || '—' }}</span></template>
        <template #cell-date="{ row }"><span class="sp-caption">{{ formatDate(row.created_at) }}</span></template>
        <template #cell-action="{ row }">
          <Link v-if="row.order?.id" :href="`/pharmacy-delivery/store/orders/${row.order.id}`" class="sp-btn sp-btn--secondary sp-btn--sm">Order</Link>
        </template>
      </SpDataTable>
    </SpListPageTemplate>
  </PharmacyStorePortalLayout>
</template>
