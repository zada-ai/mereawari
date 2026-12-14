<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';

const PRESET_LABELS = { today: 'Today', '7d': 'Last 7 days', '30d': 'Last 30 days', mtd: 'Month to date', custom: 'Custom range' };

export default {
  components: { Layout, PageHeader, Head },
  props: {
    app_for: String,
    sellers: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    payments: { type: Array, default: () => [] },
    presets: { type: Array, default: () => ['today', '7d', '30d', 'mtd', 'custom'] },
  },
  setup() {
    const today = new Date();
    const iso = (d) => d.toISOString().slice(0, 10);
    const filters = ref({ report: 'sales', preset: '30d', from: iso(new Date(today.getTime() - 29 * 86400000)), to: iso(today), seller_id: '', status: '', payment: '' });
    const data = ref(null);
    const loading = ref(false);
    const reports = [
      { value: 'sales', label: 'Sales by day' },
      { value: 'orders', label: 'Orders (one line per seller share)' },
      { value: 'finance', label: 'Finance (what the platform keeps)' },
      { value: 'refunds', label: 'Refunds & cancellations' },
      { value: 'sellers', label: 'Sellers' },
      { value: 'categories', label: 'Categories' },
      { value: 'payouts', label: 'Payouts' },
    ];
    // Seller / status / payment narrow only these reports.
    const filterable = computed(() => ['orders', 'finance', 'refunds'].includes(filters.value.report));
    const statusFilterable = computed(() => filters.value.report === 'orders');

    const query = () => {
      const p = { report: filters.value.report, preset: filters.value.preset };
      if (filters.value.preset === 'custom') {
        p.from = filters.value.from;
        p.to = filters.value.to;
      }
      if (filterable.value && filters.value.seller_id) p.seller_id = filters.value.seller_id;
      if (statusFilterable.value && filters.value.status) p.status = filters.value.status;
      if (statusFilterable.value && filters.value.payment) p.payment = filters.value.payment;
      return p;
    };

    const load = async () => {
      loading.value = true;
      try {
        data.value = (await axios.get('/ecommerce/admin/reports/data', { params: query() })).data;
      } finally {
        loading.value = false;
      }
    };
    const exportUrl = (format) => `/ecommerce/admin/reports/export?${new URLSearchParams({ ...query(), format }).toString()}`;
    const money = (key, v) => (/gmv|value|commission|refunded|earnings|net|owed|paid_out|revenue|amount|items|shipping|handling|tax|total|collected/.test(key) && typeof v === 'number' ? v.toFixed(2) : v);
    const choosePreset = (p) => {
      filters.value.preset = p;
      if (p !== 'custom') load();
    };

    onMounted(load);

    return { filters, data, loading, reports, load, exportUrl, money, filterable, statusFilterable, choosePreset, PRESET_LABELS };
  },
};
</script>

<template>
  <Layout>
    <Head title="Marketplace reports" />
    <PageHeader title="Reports" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />

    <div class="card">
      <div class="card-body border-bottom">
        <div class="d-flex flex-wrap gap-2 mb-3" data-presets>
          <button
            v-for="p in presets" :key="p" type="button" :data-preset="p"
            class="btn btn-sm" :class="filters.preset === p ? 'btn-primary' : 'btn-outline-secondary'"
            @click="choosePreset(p)"
          >{{ PRESET_LABELS[p] || p }}</button>
        </div>
        <div class="row g-3 align-items-end">
          <div class="col-md-3">
            <label class="form-label small text-muted mb-1">Report</label>
            <select v-model="filters.report" class="form-select form-select-sm" @change="load">
              <option v-for="r in reports" :key="r.value" :value="r.value">{{ r.label }}</option>
            </select>
          </div>
          <template v-if="filters.preset === 'custom'">
            <div class="col-md-2">
              <label class="form-label small text-muted mb-1">From</label>
              <input v-model="filters.from" type="date" class="form-control form-control-sm" />
            </div>
            <div class="col-md-2">
              <label class="form-label small text-muted mb-1">To</label>
              <input v-model="filters.to" type="date" class="form-control form-control-sm" />
            </div>
          </template>
          <div v-if="filterable" class="col-md-2">
            <label class="form-label small text-muted mb-1">Seller</label>
            <select v-model="filters.seller_id" class="form-select form-select-sm" data-filter="seller">
              <option value="">All sellers</option>
              <option v-for="s in sellers" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
          </div>
          <div v-if="statusFilterable" class="col-md-2">
            <label class="form-label small text-muted mb-1">Status</label>
            <select v-model="filters.status" class="form-select form-select-sm" data-filter="status">
              <option value="">Any status</option>
              <option v-for="s in statuses" :key="s" :value="s">{{ s.replace(/_/g, ' ') }}</option>
            </select>
          </div>
          <div v-if="statusFilterable" class="col-md-2">
            <label class="form-label small text-muted mb-1">Payment</label>
            <select v-model="filters.payment" class="form-select form-select-sm" data-filter="payment">
              <option value="">Any payment</option>
              <option v-for="p in payments" :key="p" :value="p">{{ p }}</option>
            </select>
          </div>
          <div class="col-md-auto d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm" :disabled="loading" data-action="apply" @click="load">Apply</button>
            <a :href="exportUrl('csv')" class="btn btn-outline-secondary btn-sm" data-action="csv">Download CSV</a>
            <a :href="exportUrl('xlsx')" class="btn btn-outline-success btn-sm" data-action="xlsx">Download Excel</a>
          </div>
        </div>
        <div v-if="data && data.range" class="small text-muted mt-2">{{ data.range.from }} to {{ data.range.to }}</div>
      </div>
      <div class="card-body">
        <div v-if="loading && !data" class="text-muted py-4 text-center">Loading&hellip;</div>
        <div v-else-if="data && !data.rows.length" class="text-muted py-4 text-center">Nothing in this period.</div>
        <div v-else-if="data" class="table-responsive">
          <div v-if="data.preview_limit && data.rows.length >= data.preview_limit" class="alert alert-info py-2 small">
            Showing the first {{ data.preview_limit }} lines. Download the CSV or Excel file to get them all.
          </div>
          <table class="table table-bordered table-sm align-middle">
            <thead class="table-light">
              <tr><th v-for="c in data.columns" :key="c.key">{{ c.label }}</th></tr>
            </thead>
            <tbody>
              <tr v-for="(row, i) in data.rows" :key="i">
                <td v-for="c in data.columns" :key="c.key">{{ money(c.key, row[c.key]) }}</td>
              </tr>
            </tbody>
            <tfoot class="table-light fw-bold">
              <tr>
                <td v-for="(c, i) in data.columns" :key="c.key">
                  <template v-if="i === 0">Total</template>
                  <template v-else-if="data.totals[c.key] !== undefined">{{ money(c.key, data.totals[c.key]) }}</template>
                </td>
              </tr>
            </tfoot>
          </table>
          <div v-if="data.totals.returns_not_refunded" class="small text-muted">
            {{ data.totals.returns_not_refunded }} return(s) asked for in this period are still open or were refused: nothing was refunded for them.
          </div>
          <div v-if="data.totals.ledger" class="small text-muted">
            Ledger (all time): total {{ data.totals.ledger.all_time_total }} = paid {{ data.totals.ledger.paid }} + in pending batches {{ data.totals.ledger.in_pending_batches }} + owed, not yet batched {{ data.totals.ledger.owed_not_yet_batched }}
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
