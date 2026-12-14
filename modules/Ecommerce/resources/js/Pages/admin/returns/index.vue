<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Pagination },
  props: {
    app_for: String,
    can: { type: Object, default: () => ({ support: true, finance: true }) },
    statuses: { type: Array, default: () => [] },
  },
  setup(props) {
    const filters = ref({ status: 'needs_attention', search: '' });
    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);

    const fetchData = async (page = 1) => {
      loading.value = true;
      try {
        const params = { page };
        if (filters.value.status) params.status = filters.value.status;
        if (filters.value.search.trim()) params.search = filters.value.search.trim();
        const response = await axios.get('/ecommerce/admin/returns/list', { params });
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
      filters.value = { status: 'needs_attention', search: '' };
      fetchData(1);
    };
    const handlePageChanged = (page) => fetchData(page);

    const label = (value) => (value || '').replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
    const badge = (status) => ({
      refunded: 'bg-success-subtle text-success',
      disputed: 'bg-danger-subtle text-danger',
      rejected: 'bg-warning-subtle text-warning',
      admin_rejected: 'bg-secondary-subtle text-secondary',
      cancelled: 'bg-secondary-subtle text-secondary',
      lapsed: 'bg-secondary-subtle text-secondary',
    }[status] || 'bg-primary-subtle text-primary');
    const errorMessage = (error, fallback) => error.response?.data?.message
      || error.response?.data?.alertMessage
      || (error.response?.data?.errors ? Object.values(error.response.data.errors).flat().join(' ') : null)
      || fallback;

    const decide = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const result = await Swal.fire({
        title: `Decide ${row.return_no}`,
        html: `
          <p class="small text-start mb-2">Customer refund <strong>${Number(row.refund_amount).toFixed(2)}</strong> &middot; seller pays back <strong>${Number(row.seller_debit).toFixed(2)}</strong>${row.received ? ' &middot; <strong>parcel is back with the seller</strong>' : ''}</p>
          <label class="form-label text-start d-block small mb-1" for="swal-decision">Decision</label>
          <select id="swal-decision" class="form-select mb-2">
            <option value="approve">Approve${row.received ? ' and refund' : ' (arrange pickup)'}</option>
            <option value="refund_without_return">Refund and let the customer keep the goods</option>
            <option value="reject">Reject</option>
          </select>
          <label class="form-label text-start d-block small mb-1" for="swal-fault">Who pays for the return?</label>
          <select id="swal-fault" class="form-select mb-2">
            <option value="">Keep as is (${row.fault})</option>
            <option value="seller">Seller</option>
            <option value="platform">Platform</option>
            <option value="customer">Customer</option>
          </select>
          <label class="form-label text-start d-block small mb-1" for="swal-resell">Goods can be sold again?</label>
          <select id="swal-resell" class="form-select mb-2"><option value="0">No</option><option value="1">Yes</option></select>
          <label class="form-label text-start d-block small mb-1" for="swal-note">Note (shown in the history)</label>
          <textarea id="swal-note" class="form-control" rows="2"></textarea>`,
        showCancelButton: true,
        confirmButtonText: 'Save decision',
        focusConfirm: false,
        preConfirm: () => {
          const note = document.getElementById('swal-note')?.value?.trim() || '';
          if (note.length < 3) {
            Swal.showValidationMessage('A note is required');
            return false;
          }
          return {
            decision: document.getElementById('swal-decision').value,
            fault: document.getElementById('swal-fault').value || null,
            resellable: document.getElementById('swal-resell').value === '1',
            note,
          };
        },
      });
      if (!result.isConfirmed || !result.value) return;
      try {
        await axios.post(`/ecommerce/admin/returns/${row.id}/decide`, result.value);
        Swal.fire('Saved', 'The decision was applied.', 'success');
        fetchData(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'Unable to apply the decision.'), 'error');
      }
    };

    const retryPickup = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      try {
        await axios.post(`/ecommerce/admin/returns/${row.id}/retry-pickup`);
        Swal.fire('Done', 'The pickup was offered to couriers again.', 'success');
        fetchData(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'Unable to offer the pickup again.'), 'error');
      }
    };

    onMounted(() => fetchData());

    return { filters, results, paginator, loading, applyFilters, clearFilters, handlePageChanged, label, badge, decide, retryPickup };
  },
};
</script>

<template>
  <Layout>
    <Head title="Marketplace returns" />
    <PageHeader title="Returns" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />

    <div class="alert alert-info small mb-3">
      Defect claims are approved automatically; change-of-mind returns wait for the seller (silence approves them). Money moves
      only when the seller accepts the parcel, an admin decides, or the release days pass. <strong>Needs attention</strong>
      shows disputes, rejections the customer can still appeal, and pickups no courier took.
    </div>

    <div class="card">
      <div class="card-header">
        <h5 class="mb-0">Returns</h5>
        <small v-if="paginator.total != null" class="text-muted">{{ paginator.total }} return(s)</small>
      </div>
      <div class="card-body border-bottom">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small text-muted mb-1">Search</label>
            <input v-model="filters.search" type="search" class="form-control form-control-sm" placeholder="Return no, order no, customer" @keyup.enter="applyFilters" />
          </div>
          <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Status</label>
            <select v-model="filters.status" class="form-select form-select-sm">
              <option v-for="opt in statuses" :key="opt.value || 'all'" :value="opt.value">{{ opt.label }}</option>
            </select>
          </div>
          <div class="col-md-3 d-flex align-items-end gap-2">
            <button type="button" class="btn btn-primary btn-sm" :disabled="loading" @click="applyFilters">Apply</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">Clear</button>
          </div>
        </div>
      </div>
      <div class="card-body">
        <div v-if="loading" class="text-muted py-4 text-center">Loading&hellip;</div>
        <div v-else-if="!results.length" class="text-muted py-4 text-center">No returns match your filters.</div>
        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle table-sm">
            <thead class="table-light">
              <tr>
                <th>Requested</th>
                <th>Return</th>
                <th>Seller / customer</th>
                <th>Why</th>
                <th>Money</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td><small>{{ row.created_at }}</small></td>
                <td class="fw-medium">
                  {{ row.return_no }}
                  <div class="small text-muted">{{ row.sub_order_no }}</div>
                  <div class="small">{{ row.items.join(', ') }}</div>
                </td>
                <td>
                  <div>{{ row.seller || '—' }}</div>
                  <small class="text-muted">{{ row.customer }}</small>
                  <div class="small" :class="row.customer_risk && row.customer_risk.flagged ? 'text-danger fw-medium' : 'text-muted'">
                    Returns {{ row.customer_risk ? row.customer_risk.returns : 0 }} of {{ row.customer_risk ? row.customer_risk.deliveries : 0 }} deliveries ({{ row.customer_risk ? row.customer_risk.rate : 0 }}%, {{ row.customer_risk ? row.customer_risk.days : 90 }} days)
                  </div>
                </td>
                <td>
                  <div>{{ label(row.reason_code) }} <span class="text-muted">({{ row.fault }} pays)</span></div>
                  <small v-if="row.reason_note" class="text-muted d-block">{{ row.reason_note }}</small>
                  <small v-if="row.dispute_note" class="text-danger d-block">{{ row.dispute_by }}: {{ row.dispute_note }}</small>
                  <small v-if="row.reject_reason" class="text-muted d-block">Seller: {{ row.reject_reason }}</small>
                  <a v-for="(p, i) in row.photos" :key="i" :href="p" target="_blank" class="me-2 small">Photo {{ i + 1 }}</a>
                </td>
                <td>
                  <div>Refund <strong>{{ Number(row.refund_amount).toFixed(2) }}</strong></div>
                  <small class="text-muted">Seller pays {{ Number(row.seller_debit).toFixed(2) }}</small>
                </td>
                <td>
                  <span class="badge" :class="badge(row.status)">{{ row.status_label }}</span>
                  <div v-if="row.pickup_unavailable_at" class="small text-danger">no courier since {{ row.pickup_unavailable_at }}</div>
                </td>
                <td>
                  <button v-if="can.support && row.can_decide" type="button" class="btn btn-warning btn-sm me-1" @click="decide(row)">Decide</button>
                  <button v-if="can.support && row.can_retry_pickup" type="button" class="btn btn-outline-primary btn-sm" @click="retryPickup(row)">Offer pickup again</button>
                  <span v-if="!can.support || (!row.can_decide && !row.can_retry_pickup)" class="text-muted">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <Pagination v-if="paginator.last_page > 1" :paginator="paginator" @page-changed="handlePageChanged" />
      </div>
    </div>
  </Layout>
</template>
