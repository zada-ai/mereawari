<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import flatPickr from 'vue-flatpickr-component';
import 'flatpickr/dist/flatpickr.css';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import axios from 'axios';

const REPORT_TABS = [
  { key: 'orders', label: 'Orders / Sales' },
  { key: 'finance', label: 'Finance' },
  { key: 'stores', label: 'Store Performance' },
  { key: 'payouts', label: 'Store Payouts' },
  { key: 'cod', label: 'Driver COD' },
  { key: 'refunds', label: 'Refunds & Cancellations' },
];

const PRESETS = [
  { key: 'today', label: 'Today' },
  { key: '7d', label: 'Last 7 days' },
  { key: '30d', label: 'Last 30 days' },
  { key: 'mtd', label: 'Month to date' },
  { key: 'custom', label: 'Custom range' },
];

const COLUMN_MAP = {
  orders: [
    'order_no', 'created_at', 'store_name', 'zone', 'customer', 'status', 'channel',
    'payment_method', 'items_count', 'total_price', 'store_net_amount', 'admin_commission_amount', 'driver_name',
  ],
  finance: ['day', 'orders_count', 'gmv', 'commission', 'tax', 'store_net'],
  stores: [
    'store_name', 'zone', 'owner', 'total_orders', 'completed_orders', 'cancelled_orders',
    'cancellation_rate', 'gmv', 'store_net', 'avg_order_value', 'rating',
  ],
  payouts: [
    'reference_no', 'store_name', 'period_from', 'period_to', 'order_count', 'amount', 'status', 'paid_at',
  ],
  cod_pending: [
    'driver_name', 'mobile', 'outstanding_amount', 'lifetime_collected', 'lifetime_remitted', 'blocked',
  ],
  cod_paid: ['reference_no', 'driver_name', 'amount', 'method', 'paid_at'],
  cod_settlements: ['reference_no', 'driver_name', 'amount', 'method', 'status', 'paid_at', 'created_at'],
  refunds_refunds: [
    'order_no', 'store_name', 'user_name', 'original_amount', 'cancellation_fee', 'refund_amount', 'status', 'processed_at',
  ],
  refunds_cancellations: [
    'order_no', 'store_name', 'stage', 'reason', 'analytics_tag', 'cancelled_by', 'fee_charged', 'refund_amount',
  ],
};

export default {
  components: { Layout, PageHeader, Head, Link, flatPickr },
  props: {
    filters: { type: Object, default: () => ({}) },
    filterOptions: { type: Object, default: () => ({ stores: [], zones: [] }) },
    initialType: { type: String, default: 'orders' },
  },
  setup(props) {
    const activeType = ref(props.initialType || 'orders');
    const codSubtype = ref('pending');
    const refundSubtype = ref('refunds');
    const loading = ref(false);
    const exporting = ref(false);
    const summary = ref({});
    const rows = ref([]);
    const total = ref(0);
    const error = ref('');

    const form = reactive({
      preset: props.filters?.preset || '7d',
      date_from: props.filters?.date_from || '',
      date_to: props.filters?.date_to || '',
      store_id: props.filters?.store_id || '',
      zone_id: props.filters?.zone_id || '',
      payment_method: props.filters?.payment_method || '',
      channel: props.filters?.channel || '',
      status: props.filters?.status || '',
      file_format: 'xlsx',
    });

    const dateRange = ref(
      form.date_from && form.date_to ? `${form.date_from} to ${form.date_to}` : '',
    );

    const flatpickrConfig = {
      mode: 'range',
      dateFormat: 'Y-m-d',
      altInput: true,
      altFormat: 'd M, Y',
    };

    const currentSubtype = computed(() => {
      if (activeType.value === 'cod') return codSubtype.value;
      if (activeType.value === 'refunds') return refundSubtype.value;
      return '';
    });

    const previewColumns = computed(() => {
      if (activeType.value === 'cod') {
        return COLUMN_MAP[`cod_${codSubtype.value}`] || COLUMN_MAP.cod_pending;
      }
      if (activeType.value === 'refunds') {
        return COLUMN_MAP[`refunds_${refundSubtype.value}`] || COLUMN_MAP.refunds_refunds;
      }
      return COLUMN_MAP[activeType.value] || [];
    });

    const summaryCards = computed(() => {
      const s = summary.value || {};
      switch (activeType.value) {
        case 'orders':
          return [
            { label: 'Total orders', value: s.total_orders ?? 0 },
            { label: 'Completed', value: s.completed_orders ?? 0 },
            { label: 'GMV', value: money(s.gmv) },
            { label: 'Commission', value: money(s.commission) },
          ];
        case 'finance':
          return [
            { label: 'GMV', value: money(s.gmv) },
            { label: 'Commission', value: money(s.admin_commission) },
            { label: 'Store net', value: money(s.store_net_total) },
            { label: 'Net platform', value: money(s.net_platform_revenue) },
          ];
        case 'stores':
          return [
            { label: 'Stores', value: s.store_count ?? 0 },
            { label: 'Total orders', value: s.total_orders ?? 0 },
            { label: 'Total GMV', value: money(s.total_gmv) },
          ];
        case 'payouts':
          return [
            { label: 'Batches', value: s.batch_count ?? 0 },
            { label: 'Paid amount', value: money(s.paid_amount) },
            { label: 'Pending amount', value: money(s.pending_amount) },
            { label: 'Pending batches', value: s.pending_batches ?? 0 },
          ];
        case 'cod':
          return [
            { label: 'Rows', value: s.row_count ?? 0 },
            { label: 'Total outstanding', value: money(s.total_outstanding) },
          ];
        case 'refunds':
          return refundSubtype.value === 'cancellations'
            ? [
                { label: 'Cancellations', value: s.cancellation_count ?? 0 },
                { label: 'Total fees', value: money(s.total_fees) },
                { label: 'Total refunds', value: money(s.total_refunds) },
              ]
            : [
                { label: 'Refund requests', value: s.refund_count ?? 0 },
                { label: 'Pending', value: s.pending_count ?? 0 },
                { label: 'Approved total', value: money(s.approved_total) },
              ];
        default:
          return [];
      }
    });

    const money = (v) => {
      const n = Number(v || 0);
      return `₹${n.toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
    };

    const labelize = (key) => key.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

    const buildParams = () => {
      const params = {
        type: activeType.value,
        preset: form.preset,
        store_id: form.store_id || undefined,
        zone_id: form.zone_id || undefined,
        payment_method: form.payment_method || undefined,
        channel: form.channel || undefined,
        status: form.status || undefined,
      };
      if (currentSubtype.value) params.subtype = currentSubtype.value;
      if (form.preset === 'custom') {
        params.date_from = form.date_from;
        params.date_to = form.date_to;
      }
      return params;
    };

    const syncCustomDates = () => {
      if (form.preset !== 'custom') return;
      const parts = (dateRange.value || '').split(' to ').map((s) => s.trim()).filter(Boolean);
      form.date_from = parts[0] || '';
      form.date_to = parts[1] || parts[0] || '';
    };

    const loadPreview = async () => {
      if (form.preset === 'custom') syncCustomDates();
      loading.value = true;
      error.value = '';
      try {
        const { data } = await axios.get('/food-delivery/admin/reports/data', { params: buildParams() });
        summary.value = data.summary || {};
        rows.value = data.rows || [];
        total.value = data.total || 0;
      } catch (e) {
        error.value = e?.response?.data?.message || 'Failed to load report preview.';
        summary.value = {};
        rows.value = [];
        total.value = 0;
      } finally {
        loading.value = false;
      }
    };

    const exportReport = async () => {
      if (form.preset === 'custom') syncCustomDates();
      exporting.value = true;
      error.value = '';
      try {
        const payload = { ...buildParams(), file_format: form.file_format };
        const response = await axios.post('/food-delivery/admin/reports/export', payload, {
          responseType: 'blob',
        });
        const ext = form.file_format;
        const url = window.URL.createObjectURL(new Blob([response.data]));
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', `food-${activeType.value}-${form.date_from || 'report'}.${ext}`);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);
      } catch (e) {
        error.value = 'Export failed. Please try again.';
      } finally {
        exporting.value = false;
      }
    };

    watch(activeType, () => loadPreview());
    watch(codSubtype, () => { if (activeType.value === 'cod') loadPreview(); });
    watch(refundSubtype, () => { if (activeType.value === 'refunds') loadPreview(); });
    watch(() => form.preset, (val) => {
      if (val !== 'custom') loadPreview();
    });

    onMounted(loadPreview);

    return {
      REPORT_TABS,
      PRESETS,
      activeType,
      codSubtype,
      refundSubtype,
      loading,
      exporting,
      summary,
      rows,
      total,
      error,
      form,
      dateRange,
      flatpickrConfig,
      previewColumns,
      summaryCards,
      labelize,
      loadPreview,
      exportReport,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Food Delivery Reports" />
    <PageHeader title="Reports" pageTitle="Food Delivery" />

    <div class="row">
      <div class="col-12">
        <div class="card">
          <div class="card-body">
            <ul class="nav nav-tabs nav-tabs-custom mb-3 flex-wrap">
              <li v-for="tab in REPORT_TABS" :key="tab.key" class="nav-item">
                <button
                  type="button"
                  class="nav-link"
                  :class="{ active: activeType === tab.key }"
                  @click="activeType = tab.key"
                >
                  {{ tab.label }}
                </button>
              </li>
            </ul>

            <div class="row g-3 mb-3 align-items-end">
              <div class="col-md-2">
                <label class="form-label">Period</label>
                <select v-model="form.preset" class="form-select">
                  <option v-for="p in PRESETS" :key="p.key" :value="p.key">{{ p.label }}</option>
                </select>
              </div>
              <div v-if="form.preset === 'custom'" class="col-md-3">
                <label class="form-label">Date range</label>
                <flat-pickr v-model="dateRange" :config="flatpickrConfig" class="form-control" />
              </div>
              <div class="col-md-2">
                <label class="form-label">Store</label>
                <select v-model="form.store_id" class="form-select">
                  <option value="">All stores</option>
                  <option v-for="s in filterOptions.stores || []" :key="s.id" :value="s.id">{{ s.name }}</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Zone</label>
                <select v-model="form.zone_id" class="form-select">
                  <option value="">All zones</option>
                  <option v-for="z in filterOptions.zones || []" :key="z.id" :value="z.id">{{ z.name }}</option>
                </select>
              </div>
              <div v-if="activeType === 'orders'" class="col-md-2">
                <label class="form-label">Channel</label>
                <select v-model="form.channel" class="form-select">
                  <option value="">All</option>
                  <option value="online">Online</option>
                  <option value="pos">POS</option>
                  <option value="whatsapp">WhatsApp</option>
                </select>
              </div>
              <div v-if="activeType === 'cod'" class="col-md-2">
                <label class="form-label">COD view</label>
                <select v-model="codSubtype" class="form-select">
                  <option value="pending">Outstanding</option>
                  <option value="paid">Paid settlements</option>
                  <option value="settlements">All settlements</option>
                </select>
              </div>
              <div v-if="activeType === 'refunds'" class="col-md-2">
                <label class="form-label">View</label>
                <select v-model="refundSubtype" class="form-select">
                  <option value="refunds">Refund requests</option>
                  <option value="cancellations">Cancellations</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label">Export format</label>
                <select v-model="form.file_format" class="form-select">
                  <option value="xlsx">Excel (.xlsx)</option>
                  <option value="csv">CSV</option>
                  <option value="pdf">PDF</option>
                </select>
              </div>
              <div class="col-md-auto d-flex gap-2">
                <button type="button" class="btn btn-soft-primary" :disabled="loading" @click="loadPreview">
                  <span v-if="loading" class="spinner-border spinner-border-sm me-1" />
                  Refresh
                </button>
                <button type="button" class="btn btn-success" :disabled="exporting" @click="exportReport">
                  <span v-if="exporting" class="spinner-border spinner-border-sm me-1" />
                  Export
                </button>
              </div>
            </div>

            <div v-if="error" class="alert alert-danger">{{ error }}</div>

            <div v-if="summaryCards.length" class="row g-3 mb-4">
              <div v-for="card in summaryCards" :key="card.label" class="col-md-3 col-sm-6">
                <div class="border rounded p-3 h-100">
                  <div class="text-muted small">{{ card.label }}</div>
                  <div class="fs-5 fw-semibold">{{ card.value }}</div>
                </div>
              </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-2">
              <div class="text-muted small">
                Showing {{ rows.length }} of {{ total }} rows (preview limited to 50)
              </div>
              <Link href="/food-delivery/admin/dashboard" class="btn btn-sm btn-soft-secondary">Back to dashboard</Link>
            </div>

            <div class="table-responsive">
              <table class="table table-sm table-bordered table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th v-for="col in previewColumns" :key="col">{{ labelize(col) }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="loading">
                    <td :colspan="previewColumns.length" class="text-center py-4 text-muted">Loading…</td>
                  </tr>
                  <tr v-else-if="!rows.length">
                    <td :colspan="previewColumns.length" class="text-center py-4 text-muted">No data for selected filters</td>
                  </tr>
                  <tr v-for="(row, idx) in rows" v-else :key="idx">
                    <td v-for="col in previewColumns" :key="col">{{ row[col] ?? '—' }}</td>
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
