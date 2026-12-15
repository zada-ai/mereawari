<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link, Pagination },
  props: {
    app_for: String,
    can: { type: Object, default: () => ({ support: true, finance: true }) },
    statuses: { type: Array, default: () => [] },
  },
  setup(props) {
    const filters = ref({ status: 'needs_attention', date_from: '', date_to: '', search: '' });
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
        const response = await axios.get('/ecommerce/admin/orders/list', { params });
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
      filters.value = { status: 'needs_attention', date_from: '', date_to: '', search: '' };
      fetchData(1);
    };
    const handlePageChanged = (page) => fetchData(page);

    const label = (status) => (status || '').replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
    const badge = (status) => ({
      delivered: 'bg-success-subtle text-success',
      cancelled: 'bg-secondary-subtle text-secondary',
      rejected: 'bg-secondary-subtle text-secondary',
      expired: 'bg-secondary-subtle text-secondary',
      courier_unavailable: 'bg-danger-subtle text-danger',
      delivery_failed: 'bg-danger-subtle text-danger',
      returning_to_seller: 'bg-warning-subtle text-warning',
      returned_to_seller: 'bg-info-subtle text-info',
    }[status] || 'bg-primary-subtle text-primary');
    const errorMessage = (error, fallback) => error.response?.data?.message
      || error.response?.data?.alertMessage
      || (error.response?.data?.errors ? Object.values(error.response.data.errors).flat().join(' ') : null)
      || fallback;

    const guardDemo = () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return true;
      }
      return false;
    };

    const retry = async (row) => {
      if (guardDemo()) return;
      const result = await Swal.fire({
        title: 'Offer to couriers again?',
        text: `No courier took ${row.sub_order_no}. A new job is created at the same delivery price.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Offer again',
      });
      if (!result.isConfirmed) return;
      try {
        await axios.post(`/ecommerce/admin/orders/${row.id}/retry-courier`);
        Swal.fire('Done', 'The job was offered again.', 'success');
        fetchData(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'Unable to offer the job again.'), 'error');
      }
    };

    const cancel = async (row) => {
      if (guardDemo()) return;
      const result = await Swal.fire({
        title: `Cancel ${row.sub_order_no}?`,
        text: 'The courier job is withdrawn, stock goes back and the customer is refunded in full.',
        input: 'text',
        inputLabel: 'Reason (shown to the customer and seller)',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Cancel order',
        preConfirm: (value) => {
          if (!value || !value.trim()) {
            Swal.showValidationMessage('A reason is required');
            return false;
          }
          return value.trim();
        },
      });
      if (!result.isConfirmed || !result.value) return;
      try {
        await axios.post(`/ecommerce/admin/orders/${row.id}/cancel`, { reason: result.value });
        Swal.fire('Cancelled', 'The order was cancelled and refunded.', 'success');
        fetchData(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'Unable to cancel the order.'), 'error');
      }
    };

    onMounted(() => fetchData());

    return { filters, results, paginator, loading, applyFilters, clearFilters, handlePageChanged, label, badge, retry, cancel };
  },
};
</script>

<template>
  <Layout>
    <Head title="Marketplace orders" />
    <PageHeader title="Marketplace orders" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />

    <div class="alert alert-info small mb-3">
      One row per seller share. Delivery is run by the Courier module, so a courier job's progress appears here on its
      own. <strong>Needs attention</strong> shows shares no courier took, failed deliveries and goods on their way back
      to the seller.
    </div>

    <div class="card">
      <div class="card-header">
        <h5 class="mb-0">Orders</h5>
        <small v-if="paginator.total != null" class="text-muted">{{ paginator.total }} order(s)</small>
      </div>

      <div class="card-body border-bottom">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Search</label>
            <input v-model="filters.search" type="search" class="form-control form-control-sm" placeholder="Order no, customer, seller" @keyup.enter="applyFilters" />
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
        <div v-else-if="!results.length" class="text-muted py-4 text-center">No orders match your filters.</div>
        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle table-sm">
            <thead class="table-light">
              <tr>
                <th>Placed</th>
                <th>Order</th>
                <th>Seller</th>
                <th>Customer</th>
                <th>Total</th>
                <th>Status</th>
                <th>Courier</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td><small>{{ row.created_at || '—' }}</small></td>
                <td class="fw-medium">
                  {{ row.sub_order_no }}
                  <div class="small text-muted text-uppercase">{{ row.payment_method }}</div>
                </td>
                <td>{{ row.seller || '—' }}</td>
                <td>
                  <div>{{ row.customer?.name || '—' }}</div>
                  <small class="text-muted">{{ row.customer?.mobile }}</small>
                </td>
                <td>
                  <strong>{{ Number(row.total).toFixed(2) }}</strong>
                  <div v-if="row.refunded_amount > 0" class="small text-muted">refunded {{ Number(row.refunded_amount).toFixed(2) }}</div>
                </td>
                <td>
                  <span class="badge" :class="badge(row.status)">{{ label(row.status) }}</span>
                  <div v-if="row.delivery_failure_code" class="small text-muted">
                    {{ label(row.delivery_failure_code) }} ({{ row.delivery_fault }} fault)
                  </div>
                </td>
                <td>
                  <div>{{ row.driver_name || '—' }}</div>
                  <small v-if="row.courier_unavailable_at" class="text-danger">no courier since {{ row.courier_unavailable_at }}</small>
                  <small v-else-if="row.courier_return_order_id" class="text-muted">return job started</small>
                </td>
                <td>
                  <Link :href="`/ecommerce/admin/orders/${row.id}`" class="btn btn-outline-primary btn-sm me-1">View</Link>
                  <button v-if="can.support && row.can_retry" type="button" class="btn btn-warning btn-sm me-1" @click="retry(row)">Offer again</button>
                  <button v-if="can.support && row.can_cancel" type="button" class="btn btn-outline-danger btn-sm" @click="cancel(row)">Cancel</button>
                  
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
