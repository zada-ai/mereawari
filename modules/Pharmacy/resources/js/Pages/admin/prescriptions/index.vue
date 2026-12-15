<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head, Pagination },
  props: {
    statusOptions: { type: Array, default: () => [] },
  },
  setup(props) {
    const filters = ref({ status: '', search: '' });
    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);

    const detail = ref(null);
    const detailLoading = ref(false);
    const approvals = ref({});
    const rejectionReason = ref('');
    const saving = ref(false);
    const errorMessage = ref('');

    const buildParams = (page = 1) => {
      const params = { page };
      if (filters.value.status) params.status = filters.value.status;
      if (filters.value.search.trim()) params.search = filters.value.search.trim();
      return params;
    };

    const fetchData = async (page = 1) => {
      loading.value = true;
      try {
        const response = await axios.get('/pharmacy-delivery/admin/prescriptions/list', { params: buildParams(page) });
        results.value = response.data.data || [];
        paginator.value = {
          current_page: response.data.current_page,
          last_page: response.data.last_page,
          per_page: response.data.per_page,
          total: response.data.total,
        };
      } finally {
        loading.value = false;
      }
    };

    const applyFilters = () => fetchData(1);
    const clearFilters = () => {
      filters.value = { status: '', search: '' };
      fetchData(1);
    };
    const handlePageChanged = (page) => fetchData(page);

    const openDetail = async (row) => {
      detailLoading.value = true;
      errorMessage.value = '';
      try {
        const response = await axios.get(`/pharmacy-delivery/admin/prescriptions/${row.id}`);
        detail.value = response.data;
        approvals.value = {};
        rejectionReason.value = '';
        (detail.value.items || []).forEach((item) => {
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
        const response = await axios.post(`/pharmacy-delivery/admin/prescriptions/${detail.value.id}/review`, payload);
        detail.value = response.data.prescription;
        fetchData(paginator.value.current_page || 1);
      } catch (e) {
        errorMessage.value = e?.response?.data?.alertMessage || e?.response?.data?.message || 'Failed to save review.';
      } finally {
        saving.value = false;
      }
    };

    const statusBadge = (status) => ({
      pending: 'bg-warning-subtle text-warning',
      verified: 'bg-success-subtle text-success',
      rejected: 'bg-danger-subtle text-danger',
    }[status] || 'bg-secondary-subtle text-secondary');

    onMounted(() => fetchData());

    return {
      filters, results, paginator, loading, applyFilters, clearFilters, handlePageChanged,
      detail, detailLoading, openDetail, closeDetail, approvals, rejectionReason, rejectAllItems,
      submitReview, saving, errorMessage, statusBadge,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Pharmacy prescriptions" />
    <PageHeader title="Prescriptions" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/dashboard" />

    <div class="alert alert-info small mb-3">
      Interim admin review surface — the store-portal Pharmacist review workflow ships in a later phase and
      will call the same review logic used here.
    </div>

    <div class="card">
      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <h5 class="mb-0">Uploaded prescriptions</h5>
          <small v-if="paginator.total != null" class="text-muted">{{ paginator.total }} prescription(s)</small>
        </div>
      </div>

      <div class="card-body border-bottom">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small text-muted mb-1">Search</label>
            <input v-model="filters.search" type="search" class="form-control form-control-sm" placeholder="Order no, customer..." @keyup.enter="applyFilters" />
          </div>
          <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Status</label>
            <select v-model="filters.status" class="form-select form-select-sm">
              <option v-for="opt in statusOptions" :key="opt.value || 'all'" :value="opt.value">{{ opt.label }}</option>
            </select>
          </div>
          <div class="col-md-5 d-flex align-items-end gap-2">
            <button type="button" class="btn btn-primary btn-sm" :disabled="loading" @click="applyFilters">Apply</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">Clear</button>
          </div>
        </div>
      </div>

      <div class="card-body">
        <div v-if="loading" class="text-muted py-4 text-center">Loading&hellip;</div>
        <div v-else-if="!results.length" class="text-muted py-4 text-center">No prescriptions match your filters.</div>
        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle table-sm">
            <thead class="table-light">
              <tr>
                <th>Uploaded</th>
                <th>Order</th>
                <th>Store</th>
                <th>Customer</th>
                <th>Items</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td><small>{{ row.created_at || '—' }}</small></td>
                <td class="fw-medium">{{ row.order?.order_no || '—' }}</td>
                <td>{{ row.order?.store_name || '—' }}</td>
                <td>
                  <div>{{ row.user?.name || '—' }}</div>
                  <small class="text-muted">{{ row.user?.mobile }}</small>
                </td>
                <td>{{ row.item_count }}</td>
                <td><span class="badge" :class="statusBadge(row.status)">{{ row.status }}</span></td>
                <td class="text-end">
                  <button type="button" class="btn btn-sm btn-outline-primary" @click="openDetail(row)">Review</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination v-if="paginator.last_page > 1" :paginator="paginator" @page-changed="handlePageChanged" />
      </div>
    </div>

    <div v-if="detail" class="modal d-block" tabindex="-1" style="background: rgba(0,0,0,0.5)">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Prescription review — {{ detail.order?.order_no }}</h5>
            <button type="button" class="btn-close" @click="closeDetail"></button>
          </div>
          <div class="modal-body">
            <div v-if="detailLoading" class="text-muted py-3 text-center">Loading&hellip;</div>
            <template v-else>
              <div class="d-flex justify-content-between mb-3">
                <div>
                  <div><strong>{{ detail.user?.name }}</strong> ({{ detail.user?.mobile }})</div>
                  <div class="text-muted small">Order status: {{ detail.order?.status_label }}</div>
                </div>
                <a v-if="detail.file_url" :href="detail.file_url" target="_blank" class="btn btn-sm btn-outline-secondary">
                  View uploaded file
                </a>
              </div>

              <div class="alert alert-warning small" v-if="detail.status !== 'pending'">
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

              <button type="button" class="btn btn-sm btn-outline-danger mb-3" @click="rejectAllItems">Reject all items</button>

              <div class="mb-3">
                <label class="form-label small text-muted mb-1">Rejection reason (if rejecting any item)</label>
                <textarea v-model="rejectionReason" class="form-control form-control-sm" rows="2"></textarea>
              </div>

              <div v-if="errorMessage" class="alert alert-danger small">{{ errorMessage }}</div>
            </template>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" @click="closeDetail">Close</button>
            <button type="button" class="btn btn-primary" :disabled="saving || detailLoading" @click="submitReview">
              {{ saving ? 'Saving...' : 'Save review' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
