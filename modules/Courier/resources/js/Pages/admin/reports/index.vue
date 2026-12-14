<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { onMounted, reactive, ref, watch } from 'vue';
import axios from 'axios';

const PRESETS = [
  { key: 'today', label: 'Today' },
  { key: '7d', label: 'Last 7 days' },
  { key: '30d', label: 'Last 30 days' },
  { key: 'mtd', label: 'Month to date' },
  { key: 'custom', label: 'Custom range' },
];

const humanize = (key) => key.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());

export default {
  components: { Layout, PageHeader, Head },
  props: {
    filters: { type: Object, default: () => ({}) },
    filterOptions: { type: Object, default: () => ({ zones: [] }) },
    initialType: { type: String, default: 'orders' },
    types: { type: Array, default: () => [] },
  },
  setup(props) {
    const activeType = ref(props.initialType);
    const loading = ref(false);
    const exporting = ref(false);
    const error = ref('');
    const columns = ref([]);
    const summary = ref({});
    const rows = ref([]);
    const total = ref(0);

    const form = reactive({
      preset: props.filters.preset || '7d',
      date_from: props.filters.date_from || '',
      date_to: props.filters.date_to || '',
      zone_id: '',
      status: '',
      payment_method: '',
      file_format: 'csv',
    });

    const params = () => ({
      type: activeType.value,
      preset: form.preset,
      zone_id: form.zone_id || undefined,
      status: form.status || undefined,
      payment_method: form.payment_method || undefined,
      ...(form.preset === 'custom' ? { date_from: form.date_from, date_to: form.date_to } : {}),
    });

    const load = async () => {
      loading.value = true;
      error.value = '';
      try {
        const { data } = await axios.get('/courier/admin/reports/data', { params: params() });
        columns.value = data.columns;
        summary.value = data.summary;
        rows.value = data.rows;
        total.value = data.total;
        form.date_from = data.filters.date_from;
        form.date_to = data.filters.date_to;
      } catch (e) {
        error.value = e?.response?.data?.message || 'Could not load the report.';
        columns.value = [];
        summary.value = {};
        rows.value = [];
        total.value = 0;
      } finally {
        loading.value = false;
      }
    };

    const download = async () => {
      exporting.value = true;
      error.value = '';
      try {
        const { data } = await axios.post('/courier/admin/reports/export', { ...params(), file_format: form.file_format }, { responseType: 'blob' });
        const url = window.URL.createObjectURL(new Blob([data]));
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', `courier-${activeType.value}-${form.date_from}-to-${form.date_to}.${form.file_format}`);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
      } catch (e) {
        error.value = 'The download failed. Please try again.';
      } finally {
        exporting.value = false;
      }
    };

    watch(activeType, load);
    watch(() => form.preset, (v) => { if (v !== 'custom') load(); });
    onMounted(load);

    return { PRESETS, activeType, form, loading, exporting, error, columns, summary, rows, total, load, download, humanize };
  },
};
</script>

<template>
  <Layout>
    <Head title="Courier Reports" />
    <PageHeader title="Reports" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <ul class="nav nav-pills mb-3 flex-wrap gap-1">
      <li v-for="t in types" :key="t.key" class="nav-item">
        <button class="nav-link" :class="{ active: activeType === t.key }" @click="activeType = t.key">{{ t.label.replace('Courier ', '') }}</button>
      </li>
    </ul>

    <div class="card border-0 shadow-sm mb-3">
      <div class="card-body">
        <div class="row g-2 align-items-end">
          <div class="col-md-2">
            <label class="form-label small mb-1">Period</label>
            <select v-model="form.preset" class="form-select"><option v-for="p in PRESETS" :key="p.key" :value="p.key">{{ p.label }}</option></select>
          </div>
          <template v-if="form.preset === 'custom'">
            <div class="col-md-2"><label class="form-label small mb-1">From</label><input v-model="form.date_from" type="date" class="form-control" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">To</label><input v-model="form.date_to" type="date" class="form-control" /></div>
          </template>
          <div class="col-md-2">
            <label class="form-label small mb-1">Zone</label>
            <select v-model="form.zone_id" class="form-select"><option value="">All zones</option><option v-for="z in filterOptions.zones" :key="z.id" :value="z.id">{{ z.name }}</option></select>
          </div>
          <div class="col-md-2">
            <label class="form-label small mb-1">Payment</label>
            <select v-model="form.payment_method" class="form-select"><option value="">Any</option><option value="cash">Cash</option><option value="wallet">Wallet</option><option value="online">Online</option></select>
          </div>
          <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-primary" :disabled="loading" @click="load">Apply</button>
          </div>
          <div class="col-md-2 ms-auto d-flex gap-2">
            <select v-model="form.file_format" class="form-select"><option value="csv">CSV</option><option value="xlsx">Excel</option><option value="pdf">PDF</option></select>
            <button class="btn btn-success" :disabled="exporting" @click="download">Download</button>
          </div>
        </div>
      </div>
    </div>

    <div v-if="error" class="alert alert-danger py-2">{{ error }}</div>

    <div class="row g-3 mb-3">
      <div v-for="(value, key) in summary" :key="key" class="col-6 col-md-3 col-xl-2">
        <div class="card border-0 shadow-sm"><div class="card-body py-2"><div class="small text-muted">{{ humanize(key) }}</div><div class="fs-5 fw-semibold">{{ value }}</div></div></div>
      </div>
    </div>

    <div class="card border-0 shadow-sm">
      <div class="card-header d-flex justify-content-between">
        <h6 class="mb-0">{{ total }} row{{ total === 1 ? '' : 's' }}<small v-if="total > rows.length" class="text-muted"> · showing the first {{ rows.length }}, download for all</small></h6>
        <span v-if="loading" class="spinner-border spinner-border-sm" />
      </div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-active"><tr><th v-for="c in columns" :key="c.key" class="text-nowrap">{{ c.label }}</th></tr></thead>
          <tbody v-if="rows.length">
            <tr v-for="(r, i) in rows" :key="i"><td v-for="c in columns" :key="c.key" class="text-nowrap">{{ r[c.key] }}</td></tr>
          </tbody>
          <tbody v-else><tr><td :colspan="Math.max(columns.length, 1)" class="text-center text-muted py-4">{{ loading ? 'Loading…' : 'Nothing in this period.' }}</td></tr></tbody>
        </table>
      </div>
    </div>
  </Layout>
</template>
