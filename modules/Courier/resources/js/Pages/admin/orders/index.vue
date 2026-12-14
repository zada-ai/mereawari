<script>
import { Head, Link, router } from '@inertiajs/vue3';
import CourierLayout from '../../../Components/CourierLayout.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import searchbar from '@/Components/widgets/searchbar.vue';
import { onMounted, ref } from 'vue';
import axios from 'axios';
import { ORDER_STATUSES, formatMoney, statusBadge, statusLabel } from '../../../composables/courierStatus';

export default {
  components: { CourierLayout, PageHeader, Head, Link, Pagination, searchbar },
  props: { app_for: String, portal: { type: String, default: 'admin' }, base: { type: String, default: '/courier/admin' } },
  setup(props) {
    const initialStatus = new URLSearchParams(window.location.search).get('status') || '';
    const status = ref(initialStatus);
    const searchTerm = ref('');
    const channel = ref('');
    const paymentMethod = ref('');
    const hasCod = ref(false);
    const from = ref('');
    const to = ref('');
    const limit = ref(10);
    const results = ref([]);
    const tabs = ref({});
    const paginator = ref({});
    const loadError = ref('');

    const fetchDatas = async (page = 1) => {
      try {
        const response = await axios.get(`${props.base}/orders/list`, {
          params: {
            search: searchTerm.value, limit: limit.value, page, status: status.value || undefined,
            channel: channel.value || undefined, payment_method: paymentMethod.value || undefined,
            cod: hasCod.value ? 1 : undefined, from: from.value || undefined, to: to.value || undefined,
          },
        });
        results.value = response.data.results;
        paginator.value = response.data.paginator;
        tabs.value = response.data.tabs || {};
        loadError.value = '';
      } catch (e) {
        loadError.value = 'Could not load courier jobs.';
      }
    };

    const anyFilter = () => !!(status.value || channel.value || paymentMethod.value || hasCod.value || from.value || to.value);
    const clearFilters = () => {
      status.value = ''; channel.value = ''; paymentMethod.value = ''; hasCod.value = false; from.value = ''; to.value = '';
      fetchDatas(1);
    };

    const TABS = [
      { value: '', key: 'all', label: 'All' },
      { value: 'active', key: 'active', label: 'Active' },
      { value: 'completed', key: 'completed', label: 'Completed' },
      { value: 'cancelled', key: 'cancelled', label: 'Cancelled' },
      { value: 'failed', key: 'failed', label: 'Failed' },
    ];
    const pickTab = (value) => { status.value = value; fetchDatas(1); };

    const fetchSearch = (value) => { searchTerm.value = value; fetchDatas(1); };
    const handlePageChanged = (page) => fetchDatas(page);
    const view = (row) => router.get(`${props.base}/orders/view/${row.id}`);

    onMounted(() => fetchDatas(1));

    return {
      tabs, TABS, pickTab, status, channel, paymentMethod, hasCod, from, to, anyFilter, clearFilters, limit, results, paginator, loadError,
      fetchDatas, fetchSearch, handlePageChanged, view,
      ORDER_STATUSES, formatMoney, statusBadge, statusLabel,
    };
  },
};
</script>

<template>
  <CourierLayout :portal="portal">
    <Head title="Courier Jobs" />
    <PageHeader title="Courier Jobs" pageTitle="Courier" :pageLink="portal === 'admin' ? '/courier/admin/dashboard' : `${base}/orders`" />

    <div v-if="loadError" class="alert alert-danger">{{ loadError }}</div>

    <ul class="nav nav-pills mb-3 gap-1">
      <li v-for="t in TABS" :key="t.key" class="nav-item">
        <a href="#" class="nav-link py-1 px-3" :class="{ active: status === t.value }" @click.prevent="pickTab(t.value)">
          {{ t.label }} <span class="badge bg-light text-dark ms-1">{{ tabs[t.key] ?? 0 }}</span>
        </a>
      </li>
    </ul>

    <BCard no-body>
      <BCardHeader class="border-0">
        <BRow class="g-2 align-items-center">
          <BCol md="auto">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <select v-model="status" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
                <option value="">All statuses</option>
                <option value="active">Active (in flight)</option>
                <option v-for="s in ORDER_STATUSES" :key="s.value" :value="s.value">{{ s.label }}</option>
              </select>
              <select v-model="channel" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
                <option value="">Any source</option>
                <option value="app">Customer app</option>
                <option value="dispatcher">Dispatcher / admin</option>
              </select>
              <select v-model="paymentMethod" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
                <option value="">Any payment</option>
                <option value="cash">Cash</option>
                <option value="wallet">Wallet</option>
              </select>
              <div class="form-check mb-0">
                <input id="f-cod" v-model="hasCod" type="checkbox" class="form-check-input" @change="fetchDatas(1)" />
                <label for="f-cod" class="form-check-label small">Goods cash (COD)</label>
              </div>
              <input v-model="from" type="date" class="form-control form-control-sm w-auto" title="Created from" @change="fetchDatas(1)" />
              <input v-model="to" type="date" class="form-control form-control-sm w-auto" title="Created until" @change="fetchDatas(1)" />
              <BButton v-if="anyFilter()" variant="light" size="sm" @click="clearFilters">Clear</BButton>
              <select v-model="limit" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
                <option :value="10">10</option>
                <option :value="25">25</option>
                <option :value="50">50</option>
              </select>
            </div>
          </BCol>
          <BCol md="auto" class="ms-auto">
            <div class="d-flex align-items-center gap-2">
              <searchbar @search="fetchSearch" />
              <Link :href="`${base}/orders/create`">
                <BButton variant="primary"><i class="ri-add-line align-bottom me-1"></i> New job</BButton>
              </Link>
            </div>
          </BCol>
        </BRow>
      </BCardHeader>

      <BCardBody class="border border-dashed border-end-0 border-start-0">
        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active">
              <tr>
                <th>Job</th>
                <th>Status</th>
                <th>Customer</th>
                <th>Driver</th>
                <th>Stops / Parcels</th>
                <th>Total</th>
                <th>COD</th>
                <th>Created</th>
                <th></th>
              </tr>
            </thead>
            <tbody v-if="results.length">
              <tr v-for="row in results" :key="row.id">
                <td>
                  <div class="fw-semibold">{{ row.order_no }} <span v-if="row.is_return" class="badge bg-info ms-1">Return</span></div>
                  <small class="text-muted text-capitalize">{{ row.channel }} · {{ row.service_level }}</small>
                </td>
                <td><span :class="statusBadge(row.status)">{{ statusLabel(row.status) }}</span></td>
                <td>
                  <template v-if="row.customer">{{ row.customer.name }}<br /><small class="text-muted">{{ row.customer.mobile }}</small></template>
                  <span v-else class="text-muted">Walk-in</span>
                </td>
                <td>
                  <template v-if="row.driver">{{ row.driver.name }}<br /><small class="text-muted">{{ row.driver.mobile }}</small></template>
                  <span v-else class="text-muted">—</span>
                </td>
                <td>{{ row.stops_count }} / {{ row.parcels_count }}</td>
                <td>{{ formatMoney(row.total_price) }}</td>
                <td>{{ row.cod_amount > 0 ? formatMoney(row.cod_amount) : '—' }}</td>
                <td class="small text-muted">{{ row.created_at }}</td>
                <td>
                  <BButton class="btn btn-soft-primary btn-sm" @click.prevent="view(row)"><i class="ri-eye-line"></i></BButton>
                </td>
              </tr>
            </tbody>
            <tbody v-else>
              <tr><td colspan="9" class="text-center py-4"><h5 class="text-muted mb-0">No courier jobs found</h5></td></tr>
            </tbody>
          </table>
        </div>
      </BCardBody>
    </BCard>

    <Pagination :paginator="paginator" @page-changed="handlePageChanged" />
  </CourierLayout>
</template>
