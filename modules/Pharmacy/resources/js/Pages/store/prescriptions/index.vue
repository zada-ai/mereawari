<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Head } from '@inertiajs/vue3';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpDataTable from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpDataTable.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpModal from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpModal.vue';

const columns = [
  { key: 'order', label: 'Order' },
  { key: 'customer', label: 'Customer' },
  { key: 'items', label: 'Items' },
  { key: 'status', label: 'Status' },
  { key: 'date', label: 'Uploaded' },
  { key: 'action', label: '' },
];

export default {
  components: { PharmacyStorePortalLayout, Head, SpListPageTemplate, SpDataTable, SpBadge, SpButton, SpModal },
  props: {
    storePortal: Object,
    app_for: String,
    statusOptions: { type: Array, default: () => [] },
  },
  setup() {
    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);
    const statusFilter = ref('');

    const detail = ref(null);
    const detailLoading = ref(false);
    const approvals = ref({});
    const rejectionReason = ref('');
    const saving = ref(false);
    const errorMessage = ref('');

    const fetchData = async (page = 1) => {
      loading.value = true;
      try {
        const { data } = await axios.get('/pharmacy-delivery/store/prescriptions/list', {
          params: { page, per_page: 15, status: statusFilter.value || undefined },
        });
        results.value = data.data || [];
        paginator.value = { current_page: data.current_page, total: data.total };
      } finally {
        loading.value = false;
      }
    };

    const applyFilter = () => fetchData(1);

    const formatDate = (d) => (d ? new Date(d).toLocaleString() : '—');

    const statusBadgeVariant = (status) => ({
      pending: 'warning',
      verified: 'success',
      rejected: 'danger',
    }[status] || 'neutral');

    const openDetail = async (row) => {
      detailLoading.value = true;
      errorMessage.value = '';
      try {
        const { data } = await axios.get(`/pharmacy-delivery/store/prescriptions/${row.id}`);
        detail.value = data;
        approvals.value = {};
        rejectionReason.value = '';
        (data.items || []).forEach((item) => {
          approvals.value[item.id] = item.quantity_approved ?? item.quantity_requested;
        });
      } finally {
        detailLoading.value = false;
      }
    };

    const closeDetail = () => {
      detail.value = null;
    };

    const rejectAllItems = () => {
      Object.keys(approvals.value).forEach((id) => { approvals.value[id] = 0; });
    };

    const submitReview = async () => {
      if (!detail.value) return;
      saving.value = true;
      errorMessage.value = '';
      try {
        const payload = {
          approvals: Object.entries(approvals.value).map(([item_id, quantity_approved]) => ({
            item_id: Number(item_id),
            quantity_approved: Number(quantity_approved),
          })),
          rejection_reason: rejectionReason.value || null,
        };
        const { data } = await axios.post(`/pharmacy-delivery/store/prescriptions/${detail.value.id}/review`, payload);
        detail.value = data.prescription;
        fetchData(paginator.value.current_page || 1);
      } catch (e) {
        errorMessage.value = e?.response?.data?.alertMessage || e?.response?.data?.message || 'Failed to save review.';
      } finally {
        saving.value = false;
      }
    };

    onMounted(() => fetchData(1));

    return {
      columns, results, paginator, loading, statusFilter, applyFilter, fetchData, formatDate, statusBadgeVariant,
      detail, detailLoading, openDetail, closeDetail, approvals, rejectionReason, rejectAllItems,
      submitReview, saving, errorMessage,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Prescriptions" :storePortal="storePortal" :app_for="app_for">
    <Head title="Prescriptions" />
    <SpListPageTemplate title="Prescription review" subtitle="Verify or reject prescriptions uploaded against orders for this branch">
      <div class="d-flex align-items-center gap-2 mb-3">
        <select v-model="statusFilter" class="form-select form-select-sm" style="max-width: 220px;" @change="applyFilter">
          <option v-for="opt in statusOptions" :key="opt.value || 'all'" :value="opt.value">{{ opt.label }}</option>
        </select>
      </div>

      <SpDataTable
        :columns="columns"
        :rows="results"
        :loading="loading"
        :pagination="{ page: paginator.current_page, limit: 15, total: paginator.total }"
        empty-title="No prescriptions uploaded yet"
        @page-change="fetchData"
      >
        <template #cell-order="{ row }"><code>#{{ row.order?.order_no }}</code></template>
        <template #cell-customer="{ row }">{{ row.user?.name || row.user?.mobile || '—' }}</template>
        <template #cell-items="{ row }">{{ row.item_count }}</template>
        <template #cell-status="{ row }">
          <SpBadge :variant="statusBadgeVariant(row.status)" class="text-capitalize">{{ row.status }}</SpBadge>
        </template>
        <template #cell-date="{ row }"><span class="sp-caption">{{ formatDate(row.created_at) }}</span></template>
        <template #cell-action="{ row }">
          <SpButton variant="secondary" size="sm" @click="openDetail(row)">Review</SpButton>
        </template>
      </SpDataTable>
    </SpListPageTemplate>

    <SpModal :model-value="Boolean(detail)" title="Prescription review" size="lg" @update:model-value="closeDetail">
      <div v-if="detailLoading" class="text-muted py-3 text-center">Loading…</div>
      <template v-else-if="detail">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div>
            <strong>{{ detail.user?.name }}</strong> ({{ detail.user?.mobile }})
            <div class="text-muted small">Order #{{ detail.order?.order_no }} — {{ detail.order?.status_label }}</div>
          </div>
          <a v-if="detail.file_url" :href="detail.file_url" target="_blank" class="sp-btn sp-btn--secondary sp-btn--sm">
            View uploaded file
          </a>
        </div>

        <div v-if="detail.status !== 'pending'" class="alert alert-warning small">
          Already reviewed ({{ detail.status }}). Reviewing again will overwrite the previous decision.
        </div>

        <table class="table table-sm align-middle">
          <thead>
            <tr>
              <th>Product</th>
              <th>Requested</th>
              <th style="width: 140px">Approve qty</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in detail.items" :key="item.id">
              <td>
                <div class="fw-medium">{{ item.product?.name }}</div>
                <small class="text-muted">{{ item.product?.generic_name }} {{ item.product?.strength }}</small>
              </td>
              <td>{{ item.quantity_requested }}</td>
              <td>
                <input
                  v-model.number="approvals[item.id]"
                  type="number"
                  min="0"
                  :max="item.quantity_requested"
                  class="form-control form-control-sm"
                />
              </td>
            </tr>
          </tbody>
        </table>

        <button type="button" class="sp-btn sp-btn--danger sp-btn--sm mb-3" @click="rejectAllItems">Reject all items</button>

        <div class="mb-3">
          <label class="form-label small text-muted mb-1">Rejection reason (if rejecting any item)</label>
          <textarea v-model="rejectionReason" class="form-control form-control-sm" rows="2"></textarea>
        </div>

        <div v-if="errorMessage" class="alert alert-danger small">{{ errorMessage }}</div>

        <div class="d-flex justify-content-end gap-2">
          <SpButton variant="secondary" size="sm" @click="closeDetail">Close</SpButton>
          <SpButton variant="primary" size="sm" :disabled="saving" @click="submitReview">
            {{ saving ? 'Saving...' : 'Save review' }}
          </SpButton>
        </div>
      </template>
    </SpModal>
  </PharmacyStorePortalLayout>
</template>
