<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import FoodRefundHelp from '../../../Components/FoodRefundHelp.vue';
import { computed, ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Pagination,
    FoodRefundHelp,
  },
  props: {
    app_for: String,
    zones: {
      type: Array,
      default: () => [],
    },
    stores: {
      type: Array,
      default: () => [],
    },
    statuses: {
      type: Array,
      default: () => [],
    },
    cancelledByOptions: {
      type: Array,
      default: () => [],
    },
  },
  setup(props) {
    const filters = ref({
      status: 'requested',
      zone_id: '',
      food_store_id: '',
      cancelled_by: '',
      date_from: '',
      date_to: '',
      search: '',
    });

    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);
    const showFilters = ref(true);

    const filteredStores = computed(() => {
      if (!filters.value.zone_id) {
        return props.stores;
      }
      return props.stores.filter((store) => store.zone_id === filters.value.zone_id);
    });

    const hasActiveFilters = computed(() => {
      return filters.value.status !== 'requested'
        || filters.value.zone_id
        || filters.value.food_store_id
        || filters.value.cancelled_by
        || filters.value.date_from
        || filters.value.date_to
        || filters.value.search.trim();
    });

    const activeFilterCount = computed(() => {
      let count = 0;
      if (filters.value.status && filters.value.status !== 'requested') count++;
      if (filters.value.zone_id) count++;
      if (filters.value.food_store_id) count++;
      if (filters.value.cancelled_by) count++;
      if (filters.value.date_from) count++;
      if (filters.value.date_to) count++;
      if (filters.value.search.trim()) count++;
      return count;
    });

    const buildParams = (page = 1) => {
      const params = { page };
      if (filters.value.status) params.status = filters.value.status;
      if (filters.value.zone_id) params.zone_id = filters.value.zone_id;
      if (filters.value.food_store_id) params.food_store_id = filters.value.food_store_id;
      if (filters.value.cancelled_by) params.cancelled_by = filters.value.cancelled_by;
      if (filters.value.date_from) params.date_from = filters.value.date_from;
      if (filters.value.date_to) params.date_to = filters.value.date_to;
      if (filters.value.search.trim()) params.search = filters.value.search.trim();
      return params;
    };

    const fetchDatas = async (page = 1) => {
      loading.value = true;
      try {
        const response = await axios.get('/food-delivery/admin/refund-requests/list', {
          params: buildParams(page),
        });
        results.value = response.data.data || [];
        paginator.value = {
          current_page: response.data.current_page,
          last_page: response.data.last_page,
          per_page: response.data.per_page,
          total: response.data.total,
        };
      } catch (error) {
        console.error('Failed to fetch refund requests', error);
      } finally {
        loading.value = false;
      }
    };

    const applyFilters = () => {
      fetchDatas(1);
    };

    const clearFilters = () => {
      filters.value = {
        status: 'requested',
        zone_id: '',
        food_store_id: '',
        cancelled_by: '',
        date_from: '',
        date_to: '',
        search: '',
      };
      fetchDatas(1);
    };

    const setDatePreset = (days) => {
      const to = new Date();
      const from = new Date();
      from.setDate(from.getDate() - (days - 1));
      filters.value.date_from = from.toISOString().slice(0, 10);
      filters.value.date_to = to.toISOString().slice(0, 10);
      applyFilters();
    };

    const onZoneChange = () => {
      if (filters.value.food_store_id) {
        const store = props.stores.find((s) => String(s.id) === String(filters.value.food_store_id));
        if (store && store.zone_id !== filters.value.zone_id) {
          filters.value.food_store_id = '';
        }
      }
    };

    const handlePageChanged = (page) => {
      fetchDatas(page);
    };

    const formatStatus = (status) => {
      const map = {
        requested: 'Requested',
        completed: 'Completed',
        declined: 'Declined',
      };
      return map[status] || status;
    };

    const formatCancelledBy = (value) => {
      const map = { store: 'Store', user: 'Customer', auto: 'Auto' };
      return map[value] || value || '—';
    };

    const approve = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title: 'Mark refunded (manual PSP)',
        html: `
          <p class="mb-3 text-start small">
            Confirm you already refunded <strong>₹${Number(row.refund_amount).toFixed(2)}</strong>
            in the payment gateway. This only updates our records — it does <strong>not</strong> call the gateway.
          </p>
          <label class="form-label text-start d-block small mb-1" for="swal-psp-ref">PSP reference</label>
          <input id="swal-psp-ref" class="swal2-input m-0 mb-2 w-100" placeholder="Gateway refund / chargeback ID" />
          <label class="form-label text-start d-block small mb-1" for="swal-admin-notes">Admin notes (optional)</label>
          <textarea id="swal-admin-notes" class="swal2-textarea m-0 w-100" rows="2" placeholder="Confirmation details"></textarea>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Mark refunded (manual PSP)',
        focusConfirm: false,
        preConfirm: () => {
          const pspReference = document.getElementById('swal-psp-ref')?.value?.trim() || '';
          const adminNotes = document.getElementById('swal-admin-notes')?.value?.trim() || '';
          if (!pspReference) {
            Swal.showValidationMessage('PSP reference is required for card refunds');
            return false;
          }
          return {
            psp_reference: pspReference,
            admin_notes: adminNotes || null,
          };
        },
      });

      if (!result.isConfirmed || !result.value) {
        return;
      }

      try {
        const response = await axios.post(
          `/food-delivery/admin/refund-requests/${row.id}/approve`,
          result.value,
        );
        Swal.fire(
          'Marked refunded',
          response.data?.message
            || 'Marked as refunded after manual PSP. This did not trigger an automatic gateway refund.',
          'success',
        );
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        const message = error.response?.data?.message
          || error.response?.data?.alertMessage
          || (error.response?.data?.errors
            ? Object.values(error.response.data.errors).flat().join(' ')
            : null)
          || 'Unable to mark refund as completed.';
        Swal.fire('Error', message, 'error');
      }
    };

    const decline = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title: 'Decline refund?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Decline',
      });

      if (!result.isConfirmed) {
        return;
      }

      try {
        await axios.post(`/food-delivery/admin/refund-requests/${row.id}/decline`);
        Swal.fire('Declined', 'Refund request declined.', 'success');
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to decline refund.', 'error');
      }
    };

    onMounted(() => {
      fetchDatas();
    });

    return {
      filters,
      results,
      paginator,
      loading,
      showFilters,
      filteredStores,
      hasActiveFilters,
      activeFilterCount,
      fetchDatas,
      applyFilters,
      clearFilters,
      setDatePreset,
      onZoneChange,
      handlePageChanged,
      formatStatus,
      formatCancelledBy,
      approve,
      decline,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Food refund requests" />
    <PageHeader title="Food refund requests" pageTitle="Food Delivery" />

    <FoodRefundHelp context="adminRefundRequests" />

    <div class="card border-0 shadow-sm">
      <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <h5 class="card-title mb-0">Gateway refund queue</h5>
          <small v-if="paginator.total != null" class="text-muted">{{ paginator.total }} request(s)</small>
        </div>
        <button
          type="button"
          class="btn btn-sm btn-soft-secondary"
          @click="showFilters = !showFilters"
        >
          <i class="ri-filter-3-line me-1"></i>
          Filters
          <span v-if="activeFilterCount" class="badge bg-primary ms-1">{{ activeFilterCount }}</span>
        </button>
      </div>

      <div v-show="showFilters" class="card-body border-bottom bg-light-subtle">
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Search</label>
            <input
              v-model="filters.search"
              type="search"
              class="form-control form-control-sm"
              placeholder="Order no, customer, store..."
              @keyup.enter="applyFilters"
            />
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Status</label>
            <select v-model="filters.status" class="form-select form-select-sm">
              <option v-for="opt in statuses" :key="opt.value || 'all'" :value="opt.value">
                {{ opt.label }}
              </option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Zone</label>
            <select v-model="filters.zone_id" class="form-select form-select-sm" @change="onZoneChange">
              <option value="">All zones</option>
              <option v-for="zone in zones" :key="zone.id" :value="zone.id">{{ zone.name }}</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Store</label>
            <select v-model="filters.food_store_id" class="form-select form-select-sm">
              <option value="">All stores</option>
              <option v-for="store in filteredStores" :key="store.id" :value="store.id">
                {{ store.name }}{{ store.branch_code ? ` (${store.branch_code})` : '' }}
              </option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">Cancelled by</label>
            <select v-model="filters.cancelled_by" class="form-select form-select-sm">
              <option v-for="opt in cancelledByOptions" :key="opt.value || 'all'" :value="opt.value">
                {{ opt.label }}
              </option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">From date</label>
            <input v-model="filters.date_from" type="date" class="form-control form-control-sm" />
          </div>
          <div class="col-md-2">
            <label class="form-label small text-muted mb-1">To date</label>
            <input v-model="filters.date_to" type="date" class="form-control form-control-sm" />
          </div>
          <div class="col-md-4 d-flex align-items-end flex-wrap gap-2">
            <button type="button" class="btn btn-primary btn-sm" :disabled="loading" @click="applyFilters">
              Apply
            </button>
            <button
              v-if="hasActiveFilters"
              type="button"
              class="btn btn-soft-secondary btn-sm"
              @click="clearFilters"
            >
              Clear
            </button>
            <button type="button" class="btn btn-soft-info btn-sm" @click="setDatePreset(7)">Last 7 days</button>
            <button type="button" class="btn btn-soft-info btn-sm" @click="setDatePreset(30)">Last 30 days</button>
          </div>
        </div>
      </div>

      <div class="card-body">
        <div v-if="loading" class="text-muted py-4 text-center">Loading…</div>
        <div v-else-if="!results.length" class="text-muted py-4 text-center">No refund requests match your filters.</div>
        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle table-sm">
            <thead class="table-light">
              <tr>
                <th>Requested</th>
                <th>Order</th>
                <th>Store</th>
                <th>Zone</th>
                <th>Customer</th>
                <th>Original</th>
                <th>Fee</th>
                <th>Refund</th>
                <th>Cancelled by</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td>
                  <small>{{ row.created_at || '—' }}</small>
                </td>
                <td>
                  <div class="fw-medium">{{ row.order?.order_no || '—' }}</div>
                </td>
                <td>{{ row.store?.name || '—' }}</td>
                <td>{{ row.zone?.name || '—' }}</td>
                <td>
                  <div>{{ row.user?.name || '—' }}</div>
                  <small class="text-muted">{{ row.user?.mobile || row.user?.email }}</small>
                </td>
                <td>₹{{ Number(row.original_amount).toFixed(2) }}</td>
                <td>₹{{ Number(row.cancellation_fee).toFixed(2) }}</td>
                <td><strong>₹{{ Number(row.refund_amount).toFixed(2) }}</strong></td>
                <td>{{ formatCancelledBy(row.cancelled_by) }}</td>
                <td>
                  <span
                    class="badge"
                    :class="{
                      'bg-warning-subtle text-warning': row.status === 'requested',
                      'bg-success-subtle text-success': row.status === 'completed',
                      'bg-danger-subtle text-danger': row.status === 'declined',
                    }"
                  >
                    {{ formatStatus(row.status) }}
                  </span>
                </td>
                <td>
                  <template v-if="row.status === 'requested'">
                    <button type="button" class="btn btn-success btn-sm me-1" @click="approve(row)">
                      Mark refunded (manual PSP)
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm" @click="decline(row)">Decline</button>
                  </template>
                  <span v-else class="text-muted">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination
          v-if="paginator.last_page > 1"
          :paginator="paginator"
          @page-changed="handlePageChanged"
        />
      </div>
    </div>
  </Layout>
</template>
