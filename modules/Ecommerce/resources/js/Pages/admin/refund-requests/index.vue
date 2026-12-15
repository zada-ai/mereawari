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
    can: { type: Object, default: () => ({ finance: true }) },
    statuses: { type: Array, default: () => [] },
  },
  setup(props) {
    const filters = ref({ status: 'requested', date_from: '', date_to: '', search: '' });
    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);

    const fetchData = async (page = 1) => {
      loading.value = true;
      try {
        const params = { page };
        if (filters.value.status) params.status = filters.value.status;
        if (filters.value.date_from) params.date_from = filters.value.date_from;
        if (filters.value.date_to) params.date_to = filters.value.date_to;
        if (filters.value.search.trim()) params.search = filters.value.search.trim();
        const response = await axios.get('/ecommerce/admin/refund-requests/list', { params });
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
      filters.value = { status: 'requested', date_from: '', date_to: '', search: '' };
      fetchData(1);
    };
    const handlePageChanged = (page) => fetchData(page);

    const formatStatus = (status) => ({ requested: 'Requested', completed: 'Completed', declined: 'Declined' }[status] || status);
    const formatBy = (value) => ({ seller: 'Seller', customer: 'Customer', system: 'System', admin: 'Admin' }[value] || value || '—');
    const errorMessage = (error, fallback) => error.response?.data?.message
      || error.response?.data?.alertMessage
      || (error.response?.data?.errors ? Object.values(error.response.data.errors).flat().join(' ') : null)
      || fallback;

    const approve = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const result = await Swal.fire({
        title: 'Mark refunded',
        html: `
          <p class="mb-3 text-start small">
            Confirm you already refunded <strong>${Number(row.refund_amount).toFixed(2)}</strong> to the customer through the
            payment provider. This only updates our records &mdash; it does <strong>not</strong> call the gateway.
          </p>
          <label class="form-label text-start d-block small mb-1" for="swal-psp-ref">Payment provider reference</label>
          <input id="swal-psp-ref" class="swal2-input m-0 mb-2 w-100" placeholder="Refund / transaction ID" />
          <label class="form-label text-start d-block small mb-1" for="swal-admin-notes">Notes (optional)</label>
          <textarea id="swal-admin-notes" class="swal2-textarea m-0 w-100" rows="2"></textarea>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Mark refunded',
        focusConfirm: false,
        preConfirm: () => {
          const psp = document.getElementById('swal-psp-ref')?.value?.trim() || '';
          const notes = document.getElementById('swal-admin-notes')?.value?.trim() || '';
          if (!psp) {
            Swal.showValidationMessage('The payment provider reference is required');
            return false;
          }
          return { psp_reference: psp, admin_notes: notes || null };
        },
      });
      if (!result.isConfirmed || !result.value) return;
      try {
        const response = await axios.post(`/ecommerce/admin/refund-requests/${row.id}/approve`, result.value);
        Swal.fire('Marked refunded', response.data?.message || 'Done.', 'success');
        fetchData(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'Unable to mark the refund as completed.'), 'error');
      }
    };

    const decline = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const result = await Swal.fire({
        title: 'Decline this refund?',
        input: 'textarea',
        inputLabel: 'Reason (kept in the admin notes)',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Decline',
      });
      if (!result.isConfirmed) return;
      try {
        await axios.post(`/ecommerce/admin/refund-requests/${row.id}/decline`, { admin_notes: result.value || null });
        Swal.fire('Declined', 'Refund request declined.', 'success');
        fetchData(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'Unable to decline the refund.'), 'error');
      }
    };

    onMounted(() => fetchData());

    return { filters, results, paginator, loading, applyFilters, clearFilters, handlePageChanged, formatStatus, formatBy, approve, decline };
  },
};
</script>

<template>
  <Layout>
    <Head title="Marketplace refund requests" />
    <PageHeader title="Refund requests" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />

    <div class="alert alert-info small mb-3">
      Customers who paid from their wallet are refunded straight away and do not appear here. When a customer who paid
      through the payment gateway has a seller's share rejected, cancelled or expired (or paid for an order that no
      longer existed), a request appears as <strong>Requested</strong>. Refund it in the payment provider's dashboard,
      then record it here with the provider's reference. Nothing on this page moves money.
    </div>

    <div class="card">
      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <h5 class="mb-0">Refund requests</h5>
          <small v-if="paginator.total != null" class="text-muted">{{ paginator.total }} refund(s)</small>
        </div>
      </div>

      <div class="card-body border-bottom">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Search</label>
            <input v-model="filters.search" type="search" class="form-control form-control-sm" placeholder="Order no, customer, reference" @keyup.enter="applyFilters" />
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Status</label>
            <select v-model="filters.status" class="form-select form-select-sm">
              <option v-for="opt in statuses" :key="opt.value || 'all'" :value="opt.value">{{ opt.label }}</option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">From</label>
            <input v-model="filters.date_from" type="date" class="form-control form-control-sm" />
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">To</label>
            <input v-model="filters.date_to" type="date" class="form-control form-control-sm" />
          </div>
          <div class="col-md-3 d-flex align-items-end gap-2">
            <button type="button" class="btn btn-primary btn-sm" :disabled="loading" @click="applyFilters">Apply</button>
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearFilters">Clear</button>
          </div>
        </div>
      </div>

      <div class="card-body">
        <div v-if="loading" class="text-muted py-4 text-center">Loading&hellip;</div>
        <div v-else-if="!results.length" class="text-muted py-4 text-center">No refunds match your filters.</div>
        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle table-sm">
            <thead class="table-light">
              <tr>
                <th>Requested</th>
                <th>Order</th>
                <th>Seller</th>
                <th>Customer</th>
                <th>Refund</th>
                <th>Why</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td><small>{{ row.created_at || '—' }}</small></td>
                <td class="fw-medium">
                  {{ row.sub_order_no || row.order_no || '—' }}
                  <div v-if="!row.sub_order_no" class="small text-muted">whole-order payment</div>
                </td>
                <td>{{ row.seller || '—' }}</td>
                <td>
                  <div>{{ row.user?.name || '—' }}</div>
                  <small class="text-muted">{{ row.user?.mobile || row.user?.email }}</small>
                </td>
                <td><strong>{{ Number(row.refund_amount).toFixed(2) }}</strong></td>
                <td>
                  <div>{{ formatBy(row.cancelled_by) }}</div>
                  <small class="text-muted">{{ row.reason || '' }}</small>
                </td>
                <td>
                  <span
                    class="badge"
                    :class="{
                      'bg-warning-subtle text-warning': row.status === 'requested',
                      'bg-success-subtle text-success': row.status === 'completed',
                      'bg-danger-subtle text-danger': row.status === 'declined',
                    }"
                  >{{ formatStatus(row.status) }}</span>
                  <div v-if="row.psp_reference" class="small text-muted">Ref: {{ row.psp_reference }}</div>
                </td>
                <td>
                  <template v-if="can.finance && row.status === 'requested'">
                    <button type="button" class="btn btn-success btn-sm me-1" @click="approve(row)">Mark refunded</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" @click="decline(row)">Decline</button>
                  </template>
                  <span v-else class="text-muted">—</span>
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
