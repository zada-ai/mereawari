<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Link,
    Pagination,
  },
  props: {
    statuses: {
      type: Array,
      default: () => [],
    },
    app_for: String,
  },
  setup(props) {
    const statusFilter = ref('');
    const search = ref('');
    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);
    const driverSearch = ref('');
    const driverOptions = ref([]);
    const selectedOrder = ref(null);
    const selectedDriverId = ref('');

    const TERMINAL_STATUSES = new Set([
      'delivered',
      'rated',
      'cancelled_by_user',
      'cancelled_by_store',
      'cancelled_by_driver',
      'cancelled_by_admin',
      'auto_cancelled',
      'failed_delivery',
    ]);

    const isTerminalOrder = (row) => TERMINAL_STATUSES.has(String(row?.status || '').toLowerCase());

    const canAssignDriver = (row) => {
      if (isTerminalOrder(row)) return false;
      const status = String(row?.status || '').toLowerCase();
      return status === 'ready_for_pickup' || status === 'driver_assigned';
    };

    const canUnassignDriver = (row) => canAssignDriver(row) && Boolean(row?.driver);

    const canRedispatch = (row) => {
      if (isTerminalOrder(row)) return false;
      const status = String(row?.status || '').toLowerCase();
      return status === 'ready_for_pickup' || status === 'driver_assigned';
    };

    const canAccept = (row) => String(row?.status || '').toLowerCase() === 'placed';
    const canMarkPreparing = (row) => String(row?.status || '').toLowerCase() === 'store_accepted';
    const canMarkReady = (row) => ['store_accepted', 'preparing'].includes(String(row?.status || '').toLowerCase());

    const runKitchenAction = async (row, action, title) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title,
        input: 'text',
        inputLabel: 'Audit note (optional)',
        inputPlaceholder: 'Why admin is advancing this order',
        showCancelButton: true,
        confirmButtonText: 'Confirm',
      });

      if (!result.isConfirmed) {
        return;
      }

      try {
        const response = await axios.post(`/food-delivery/admin/orders/${row.id}/${action}`, {
          note: result.value?.trim() || null,
        });
        Swal.fire('Success', response.data?.successMessage || 'Updated.', 'success');
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire(
          'Error',
          error.response?.data?.message || error.response?.data?.alertMessage || 'Unable to update order.',
          'error',
        );
      }
    };

    const fetchDatas = async (page = 1) => {
      loading.value = true;
      try {
        const response = await axios.get('/food-delivery/admin/orders/list', {
          params: {
            status: statusFilter.value || undefined,
            search: search.value || undefined,
            page,
          },
        });
        results.value = response.data.data || [];
        paginator.value = {
          current_page: response.data.current_page,
          last_page: response.data.last_page,
          per_page: response.data.per_page,
          total: response.data.total,
        };
      } catch (error) {
        console.error('Failed to fetch food orders', error);
      } finally {
        loading.value = false;
      }
    };

    const searchDrivers = async () => {
      try {
        const response = await axios.get('/food-delivery/admin/orders/eligible-drivers', {
          params: {
            search: driverSearch.value || undefined,
            order_id: selectedOrder.value?.id || undefined,
          },
        });
        driverOptions.value = response.data.drivers || [];
      } catch (error) {
        driverOptions.value = [];
      }
    };

    const openAssignModal = async (row) => {
      selectedOrder.value = row;
      selectedDriverId.value = row.driver?.id != null ? String(row.driver.id) : '';
      driverSearch.value = '';
      await searchDrivers();
    };

    const assignDriver = async () => {
      if (!selectedOrder.value || !selectedDriverId.value) {
        Swal.fire('Error', 'Select a driver first.', 'error');
        return;
      }

      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      try {
        await axios.post(`/food-delivery/admin/orders/${selectedOrder.value.id}/assign-driver`, {
          driver_id: String(selectedDriverId.value),
        });
        Swal.fire('Success', 'Driver assigned.', 'success');
        selectedOrder.value = null;
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        const message =
          error.response?.data?.message
          || error.response?.data?.errors?.driver_id?.[0]
          || 'Unable to assign driver.';
        Swal.fire('Error', message, 'error');
      }
    };

    const unassignDriver = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title: 'Unassign driver?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Unassign',
      });

      if (!result.isConfirmed) {
        return;
      }

      try {
        await axios.post(`/food-delivery/admin/orders/${row.id}/unassign-driver`);
        Swal.fire('Success', 'Driver unassigned.', 'success');
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to unassign driver.', 'error');
      }
    };

    const redispatch = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      try {
        await axios.post(`/food-delivery/admin/orders/${row.id}/redispatch`);
        Swal.fire('Success', 'Driver search restarted.', 'success');
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to redispatch.', 'error');
      }
    };

    onMounted(() => {
      fetchDatas();
    });

    return {
      statusFilter,
      search,
      results,
      paginator,
      loading,
      driverSearch,
      driverOptions,
      selectedOrder,
      selectedDriverId,
      fetchDatas,
      searchDrivers,
      openAssignModal,
      assignDriver,
      unassignDriver,
      redispatch,
      canAssignDriver,
      canUnassignDriver,
      canRedispatch,
      canAccept,
      canMarkPreparing,
      canMarkReady,
      runKitchenAction,
      isTerminalOrder,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Food Orders" />
    <PageHeader title="Food Orders" pageTitle="Food Delivery" />

    <div class="card">
      <div class="card-body">
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <input
              v-model="search"
              type="text"
              class="form-control"
              placeholder="Search order no, customer, store..."
              @keyup.enter="fetchDatas(1)"
            />
          </div>
          <div class="col-md-3">
            <select v-model="statusFilter" class="form-select" @change="fetchDatas(1)">
              <option value="">All statuses</option>
              <option v-for="status in statuses" :key="status.value" :value="status.value">
                {{ status.label }}
              </option>
            </select>
          </div>
          <div class="col-md-2">
            <button class="btn btn-primary w-100" @click="fetchDatas(1)">Filter</button>
          </div>
        </div>

        <div v-if="loading" class="text-center py-4">Loading...</div>

        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle">
            <thead>
              <tr>
                <th>Order</th>
                <th>Store</th>
                <th>Customer</th>
                <th>Status</th>
                <th>Driver</th>
                <th>Trip</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!results.length">
                <td colspan="7" class="text-center text-muted">No delivery orders found.</td>
              </tr>
              <tr v-for="row in results" :key="row.id">
                <td>
                  <div class="fw-semibold">
                    <Link :href="row.view_url || `/food-delivery/admin/orders/view/${row.id}`">
                      {{ row.order_no }}
                    </Link>
                  </div>
                  <small class="text-muted">{{ row.created_at }}</small>
                </td>
                <td>{{ row.store?.name || '—' }}</td>
                <td>
                  <div>{{ row.customer?.name || '—' }}</div>
                  <small class="text-muted">{{ row.customer?.mobile || '' }}</small>
                </td>
                <td><span class="badge bg-secondary-subtle text-secondary">{{ row.status_label }}</span></td>
                <td>
                  <div v-if="row.driver">{{ row.driver.name }}</div>
                  <small v-if="row.driver" class="text-muted">{{ row.driver.mobile }}</small>
                  <span v-else class="text-muted">Unassigned</span>
                </td>
                <td>
                  <code v-if="row.request_id">{{ row.request_id }}</code>
                  <span v-else class="text-muted">—</span>
                </td>
                <td>
                  <div class="d-flex flex-wrap gap-1">
                    <Link
                      :href="row.view_url || `/food-delivery/admin/orders/view/${row.id}`"
                      class="btn btn-sm btn-outline-dark"
                    >
                      View
                    </Link>
                    <a
                      v-if="row.can_download_customer_invoice"
                      :href="`/food-delivery/admin/orders/download-invoice/${row.id}?invoice_type=user`"
                      class="btn btn-sm btn-outline-success"
                      target="_blank"
                    >
                      Invoice
                    </a>
                    <a
                      v-if="row.can_download_driver_invoice"
                      :href="`/food-delivery/admin/orders/download-invoice/${row.id}?invoice_type=driver`"
                      class="btn btn-sm btn-outline-success"
                      target="_blank"
                    >
                      Driver invoice
                    </a>
                    <button
                      v-if="canAccept(row)"
                      class="btn btn-sm btn-outline-success"
                      @click="runKitchenAction(row, 'accept', 'Accept order on behalf of store?')"
                    >
                      Accept
                    </button>
                    <button
                      v-if="canMarkPreparing(row)"
                      class="btn btn-sm btn-outline-info"
                      @click="runKitchenAction(row, 'mark-preparing', 'Mark preparing?')"
                    >
                      Preparing
                    </button>
                    <button
                      v-if="canMarkReady(row)"
                      class="btn btn-sm btn-outline-primary"
                      @click="runKitchenAction(row, 'mark-ready', 'Mark ready for pickup?')"
                    >
                      Ready
                    </button>
                    <template v-if="canAssignDriver(row)">
                      <button class="btn btn-sm btn-outline-primary" @click="openAssignModal(row)">
                        {{ row.driver ? 'Reassign' : 'Assign' }}
                      </button>
                      <button
                        v-if="canUnassignDriver(row)"
                        class="btn btn-sm btn-outline-warning"
                        @click="unassignDriver(row)"
                      >
                        Unassign
                      </button>
                      <button
                        v-if="canRedispatch(row)"
                        class="btn btn-sm btn-outline-secondary"
                        @click="redispatch(row)"
                      >
                        Redispatch
                      </button>
                    </template>
                    <span
                      v-if="!canAccept(row) && !canMarkPreparing(row) && !canMarkReady(row) && !canAssignDriver(row)"
                      class="text-muted small"
                    >—</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination
          v-if="paginator.last_page > 1"
          :paginator="paginator"
          @page-changed="fetchDatas"
        />
      </div>
    </div>

    <div v-if="selectedOrder" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.5)">
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Assign driver — {{ selectedOrder.order_no }}</h5>
            <button type="button" class="btn-close" @click="selectedOrder = null"></button>
          </div>
          <div class="modal-body">
            <label class="form-label">Search eligible drivers</label>
            <input
              v-model="driverSearch"
              type="text"
              class="form-control mb-2"
              placeholder="Name or mobile"
              @keyup.enter="searchDrivers"
            />
            <button class="btn btn-sm btn-light mb-3" @click="searchDrivers">Search</button>
            <select v-model="selectedDriverId" class="form-select">
              <option value="">Select driver</option>
              <option v-for="driver in driverOptions" :key="driver.id" :value="String(driver.id)">
                {{ driver.name }} — {{ driver.mobile }}
              </option>
            </select>
          </div>
          <div class="modal-footer">
            <button class="btn btn-light" @click="selectedOrder = null">Cancel</button>
            <button class="btn btn-primary" @click="assignDriver">Assign</button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
