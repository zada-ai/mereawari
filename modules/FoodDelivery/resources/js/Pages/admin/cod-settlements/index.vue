<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import FoodCodSettlementHelp from '../../../Components/FoodCodSettlementHelp.vue';
import { computed, onMounted, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, FoodCodSettlementHelp },
  props: {
    app_for: String,
    stats: { type: Object, default: () => ({}) },
    currency_symbol: { type: String, default: '' },
  },
  setup(props) {
    const kpis = ref({ ...props.stats });
    const currencySymbol = ref(props.currency_symbol || props.stats?.currency_symbol || '');
    const tab = ref('drivers');
    const driverFilter = ref('outstanding');
    const search = ref('');
    const drivers = ref([]);
    const driverPaginator = ref({});
    const settlements = ref([]);
    const settlementFilter = ref('pending');
    const detail = ref(null);
    const loading = ref(false);

    const markForm = ref({
      amount: '',
      method: 'cash_office',
      notes: '',
      external_ref: '',
    });

    const adjustForm = ref({
      amount: '',
      reason_code: 'manual_adjust',
      notes: '',
      increase_payable: false,
    });

    const money = (value) => {
      const n = Number(value || 0);
      const formatted = n.toLocaleString(undefined, {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      });
      return currencySymbol.value ? `${currencySymbol.value}${formatted}` : formatted;
    };

    const refreshStats = async () => {
      const { data } = await axios.get('/food-delivery/admin/cod-settlements/dashboard');
      kpis.value = data.stats || {};
      if (data.currency_symbol || data.stats?.currency_symbol) {
        currencySymbol.value = data.currency_symbol || data.stats.currency_symbol;
      }
    };

    const fetchDrivers = async (page = 1) => {
      loading.value = true;
      try {
        const { data } = await axios.get('/food-delivery/admin/cod-settlements/drivers', {
          params: { status: driverFilter.value, search: search.value, page },
        });
        drivers.value = data.results || [];
        driverPaginator.value = data.paginator || {};
      } finally {
        loading.value = false;
      }
    };

    const fetchSettlements = async (page = 1) => {
      loading.value = true;
      try {
        const { data } = await axios.get('/food-delivery/admin/cod-settlements/settlements', {
          params: { status: settlementFilter.value, page },
        });
        settlements.value = data.results || [];
      } finally {
        loading.value = false;
      }
    };

    const openDriver = async (driverId) => {
      const { data } = await axios.get(`/food-delivery/admin/cod-settlements/drivers/${driverId}`);
      detail.value = data;
      if (data.dashboard?.currency_symbol) {
        currencySymbol.value = data.dashboard.currency_symbol;
      }
      markForm.value = {
        amount: String(data.dashboard?.outstanding_amount ?? ''),
        method: 'cash_office',
        notes: '',
        external_ref: '',
      };
      adjustForm.value = {
        amount: '',
        reason_code: 'manual_adjust',
        notes: '',
        increase_payable: false,
      };
    };

    const markPaid = async () => {
      if (props.app_for === 'demo' || !detail.value) return;
      try {
        await axios.post('/food-delivery/admin/cod-settlements/mark-paid', {
          driver_id: detail.value.driver.id,
          amount: Number(markForm.value.amount),
          method: markForm.value.method,
          notes: markForm.value.notes || null,
          external_ref: markForm.value.external_ref || null,
        });
        Swal.fire('Saved', 'Settlement recorded.', 'success');
        await openDriver(detail.value.driver.id);
        await refreshStats();
        await fetchDrivers();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || 'Failed', 'error');
      }
    };

    const walletOffset = async () => {
      if (props.app_for === 'demo' || !detail.value) return;
      try {
        await axios.post('/food-delivery/admin/cod-settlements/wallet-offset', {
          driver_id: detail.value.driver.id,
          amount: Number(markForm.value.amount),
          notes: markForm.value.notes || null,
        });
        Swal.fire('Saved', 'Wallet offset applied.', 'success');
        await openDriver(detail.value.driver.id);
        await refreshStats();
        await fetchDrivers();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || 'Failed', 'error');
      }
    };

    const applyAdjust = async () => {
      if (props.app_for === 'demo' || !detail.value) return;
      try {
        await axios.post('/food-delivery/admin/cod-settlements/adjust', {
          driver_id: detail.value.driver.id,
          amount: Number(adjustForm.value.amount),
          reason_code: adjustForm.value.reason_code,
          notes: adjustForm.value.notes || null,
          increase_payable: adjustForm.value.increase_payable,
        });
        Swal.fire('Saved', 'Adjustment applied.', 'success');
        await openDriver(detail.value.driver.id);
        await refreshStats();
        await fetchDrivers();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || 'Failed', 'error');
      }
    };

    const approveSettlement = async (row) => {
      if (props.app_for === 'demo') return;
      try {
        await axios.post(`/food-delivery/admin/cod-settlements/settlements/${row.id}/approve`, {});
        Swal.fire('Approved', 'Settlement approved.', 'success');
        fetchSettlements();
        refreshStats();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || 'Failed', 'error');
      }
    };

    const rejectSettlement = async (row) => {
      if (props.app_for === 'demo') return;
      const { value: reason } = await Swal.fire({
        title: 'Reject settlement',
        input: 'text',
        inputPlaceholder: 'Reason',
        showCancelButton: true,
      });
      if (!reason) return;
      try {
        await axios.post(`/food-delivery/admin/cod-settlements/settlements/${row.id}/reject`, { reason });
        fetchSettlements();
        refreshStats();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || 'Failed', 'error');
      }
    };

    const exportCsv = () => {
      const type = tab.value === 'settlements' ? 'settlements' : 'pending';
      window.location.href = `/food-delivery/admin/cod-settlements/reports?type=${type}&format=csv`;
    };

    const floatHint = computed(() => money(kpis.value.cod_store_float || 0));

    onMounted(async () => {
      await Promise.all([fetchDrivers(), fetchSettlements(), refreshStats()]);
    });

    return {
      kpis,
      currencySymbol,
      money,
      tab,
      driverFilter,
      search,
      drivers,
      settlements,
      settlementFilter,
      detail,
      loading,
      markForm,
      adjustForm,
      floatHint,
      fetchDrivers,
      fetchSettlements,
      openDriver,
      markPaid,
      walletOffset,
      applyAdjust,
      approveSettlement,
      rejectSettlement,
      exportCsv,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="COD Settlements" />
    <PageHeader title="COD Cash Settlements" pageTitle="Food Delivery" />

    <FoodCodSettlementHelp />

    <div class="row g-3 mb-3">
      <div class="col-md-3" v-for="card in [
        { label: 'Pending outstanding', value: kpis.total_pending, money: true },
        { label: 'Lifetime collected', value: kpis.total_cod_collected, money: true },
        { label: 'Drivers with balance', value: kpis.drivers_with_outstanding, money: false },
        { label: 'Pending requests', value: kpis.pending_settlement_requests, money: false },
      ]" :key="card.label">
        <div class="card card-body">
          <div class="text-muted small">{{ card.label }}</div>
          <div class="fs-4 fw-semibold">{{ card.money ? money(card.value) : Number(card.value || 0).toLocaleString() }}</div>
        </div>
      </div>
    </div>

    <div class="alert alert-warning py-2">
      COD store payout float (unsettled restaurant net on COD): <strong>{{ floatHint }}</strong>
      · Blocked drivers: {{ kpis.blocked_drivers || 0 }} · Overdue: {{ kpis.overdue_drivers || 0 }}
    </div>

    <div class="card">
      <div class="card-header d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <ul class="nav nav-tabs card-header-tabs">
          <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'drivers' }" @click="tab = 'drivers'">Drivers</button>
          </li>
          <li class="nav-item">
            <button class="nav-link" :class="{ active: tab === 'settlements' }" @click="tab = 'settlements'; fetchSettlements()">
              Settlement queue
            </button>
          </li>
        </ul>
        <button class="btn btn-soft-secondary btn-sm" @click="exportCsv">Export CSV</button>
      </div>

      <div class="card-body" v-if="tab === 'drivers'">
        <div class="row g-2 mb-3">
          <div class="col-md-3">
            <select v-model="driverFilter" class="form-select" @change="fetchDrivers()">
              <option value="outstanding">Outstanding</option>
              <option value="blocked">Blocked</option>
              <option value="overdue">Overdue</option>
              <option value="">All</option>
            </select>
          </div>
          <div class="col-md-4">
            <input v-model="search" class="form-control" placeholder="Search driver" @keyup.enter="fetchDrivers()" />
          </div>
          <div class="col-md-2">
            <button class="btn btn-primary w-100" @click="fetchDrivers()">Search</button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead>
              <tr>
                <th>Driver</th>
                <th>Outstanding</th>
                <th>Collected</th>
                <th>Remitted</th>
                <th>Last COD</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in drivers" :key="row.driver_id">
                <td>
                  <div class="fw-semibold">{{ row.name }}</div>
                  <div class="text-muted small">{{ row.mobile }}</div>
                </td>
                <td>{{ money(row.outstanding_amount) }}</td>
                <td>{{ money(row.lifetime_collected) }}</td>
                <td>{{ money(row.lifetime_remitted) }}</td>
                <td>{{ row.last_cod_at || '—' }}</td>
                <td>
                  <span v-if="row.cod_blocked" class="badge bg-danger">Blocked</span>
                  <span v-else class="badge bg-success">OK</span>
                </td>
                <td>
                  <button class="btn btn-soft-primary btn-sm" @click="openDriver(row.driver_id)">Open</button>
                </td>
              </tr>
              <tr v-if="!loading && drivers.length === 0">
                <td colspan="7" class="text-center text-muted py-4">No drivers found.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card-body" v-else>
        <div class="mb-3" style="max-width: 220px">
          <select v-model="settlementFilter" class="form-select" @change="fetchSettlements()">
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
            <option value="">All</option>
          </select>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead>
              <tr>
                <th>Reference</th>
                <th>Driver</th>
                <th>Amount</th>
                <th>Method</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in settlements" :key="row.id">
                <td>{{ row.reference_no }}</td>
                <td>{{ row.driver?.name || row.driver_id }}</td>
                <td>{{ money(row.amount) }}</td>
                <td>{{ row.method }}</td>
                <td>{{ row.status }}</td>
                <td class="text-end" v-if="row.status === 'pending'">
                  <button class="btn btn-success btn-sm me-1" @click="approveSettlement(row)">Approve</button>
                  <button class="btn btn-soft-danger btn-sm" @click="rejectSettlement(row)">Reject</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div v-if="detail" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.45)">
      <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ detail.driver?.name }} · COD ledger</h5>
            <button type="button" class="btn-close" @click="detail = null"></button>
          </div>
          <div class="modal-body">
            <div class="row g-3 mb-3">
              <div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Outstanding</div><strong>{{ money(detail.dashboard?.outstanding_amount) }}</strong></div></div>
              <div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Wallet</div><strong>{{ money(detail.dashboard?.wallet_balance) }}</strong></div></div>
              <div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Collected life</div><strong>{{ money(detail.dashboard?.lifetime_collected) }}</strong></div></div>
              <div class="col-md-3"><div class="border rounded p-2"><div class="small text-muted">Remitted life</div><strong>{{ money(detail.dashboard?.lifetime_remitted) }}</strong></div></div>
            </div>

            <h6>Mark paid / partial</h6>
            <div class="row g-2 mb-3">
              <div class="col-md-2"><input v-model="markForm.amount" type="number" step="0.01" class="form-control" placeholder="Amount" /></div>
              <div class="col-md-3">
                <select v-model="markForm.method" class="form-select">
                  <option value="cash_office">Cash office</option>
                  <option value="bank_transfer">Bank transfer</option>
                  <option value="upi">UPI</option>
                  <option value="wallet_adjust">Wallet adjust</option>
                </select>
              </div>
              <div class="col-md-3"><input v-model="markForm.external_ref" class="form-control" placeholder="UTR / Ref" /></div>
              <div class="col-md-4"><input v-model="markForm.notes" class="form-control" placeholder="Notes" /></div>
              <div class="col-12 d-flex gap-2">
                <button class="btn btn-primary btn-sm" @click="markPaid">Mark paid</button>
                <button class="btn btn-soft-primary btn-sm" @click="walletOffset">Wallet offset</button>
              </div>
            </div>

            <h6>Manual adjustment</h6>
            <div class="row g-2 mb-3">
              <div class="col-md-2"><input v-model="adjustForm.amount" type="number" step="0.01" class="form-control" placeholder="Amount" /></div>
              <div class="col-md-3"><input v-model="adjustForm.reason_code" class="form-control" placeholder="Reason code" /></div>
              <div class="col-md-4"><input v-model="adjustForm.notes" class="form-control" placeholder="Notes" /></div>
              <div class="col-md-3 d-flex align-items-center">
                <div class="form-check">
                  <input id="incPay" v-model="adjustForm.increase_payable" class="form-check-input" type="checkbox" />
                  <label class="form-check-label" for="incPay">Increase payable</label>
                </div>
              </div>
              <div class="col-12">
                <button class="btn btn-soft-warning btn-sm" @click="applyAdjust">Apply adjustment</button>
              </div>
            </div>

            <h6>Recent COD orders</h6>
            <div class="table-responsive mb-3">
              <table class="table table-sm">
                <thead><tr><th>Module</th><th>Order</th><th>Total</th><th>Store net</th><th>Driver fee</th><th>Settled</th></tr></thead>
                <tbody>
                  <tr v-for="o in detail.cod_orders || []" :key="`${o.module}-${o.id}`">
                    <td class="text-capitalize">{{ o.module }}</td>
                    <td>{{ o.order_no }}</td>
                    <td>{{ money(o.total_price) }}</td>
                    <td>{{ money(o.store_net_amount || 0) }}</td>
                    <td>{{ money(o.delivery_fee_driver_amount || 0) }}</td>
                    <td>{{ o.settlement_finalized_at || '—' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <h6>Ledger</h6>
            <div class="table-responsive">
              <table class="table table-sm">
                <thead><tr><th>When</th><th>Type</th><th>Dir</th><th>Amount</th><th>Balance</th></tr></thead>
                <tbody>
                  <tr v-for="l in detail.ledger || []" :key="l.id">
                    <td>{{ l.created_at || '—' }}</td>
                    <td>{{ l.entry_type }}</td>
                    <td>{{ l.direction }}</td>
                    <td>{{ money(l.amount) }}</td>
                    <td>{{ money(l.balance_after) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
