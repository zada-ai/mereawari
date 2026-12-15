<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, reactive, ref, watch } from 'vue';

const emptyDashboard = () => ({
  filters: { preset: '7d' },
  period: { label: 'Last 7 days', from: '', to: '' },
  attention: {
    open_orders_total: 0,
    open_orders_by_status: [],
    unaccepted_placed_count: 0,
    unaccepted_threshold_mins: 15,
    pending_refunds_count: 0,
    cod_outstanding_sum: 0,
    pending_store_approvals: 0,
    pending_payout_amount: 0,
    items: [],
  },
  health: {},
  trends: { daily: [] },
  status_breakdown: [],
  recent_orders: [],
  payment_mix: [],
  channel_mix: [],
  top_restaurants: [],
  top_items: [],
  peak_hours: [],
  zones: [],
  customers: { new: 0, returning: 0 },
  cod: {},
  drivers: [],
  cancel_reasons: [],
  promo_effectiveness: [],
  sla_latency: { available: false, message: '' },
  lifetime_completed: 0,
  filter_options: { stores: [], zones: [] },
});

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    moduleVersion: { type: String, default: '0.1.0' },
    moduleName: { type: String, default: 'Food Delivery' },
    userWebEnabled: { type: Boolean, default: false },
    dashboard: { type: Object, default: emptyDashboard },
  },
  setup(props) {
    const d = computed(() => props.dashboard || emptyDashboard());
    const loading = ref(false);
    const insightsOpen = reactive({
      restaurants: true,
      recent: true,
      items: false,
      peak: false,
      zones: false,
      customers: false,
      drivers: false,
      cancels: false,
      promos: false,
      sla: false,
    });

    const form = reactive({
      preset: d.value.filters?.preset || '7d',
      date_from: d.value.filters?.date_from || '',
      date_to: d.value.filters?.date_to || '',
      store_id: d.value.filters?.store_id || '',
      zone_id: d.value.filters?.zone_id || '',
      payment_method: d.value.filters?.payment_method || '',
      channel: d.value.filters?.channel || '',
      status: d.value.filters?.status || '',
    });

    watch(
      () => props.dashboard?.filters,
      (f) => {
        if (!f) return;
        form.preset = f.preset || '7d';
        form.date_from = f.date_from || '';
        form.date_to = f.date_to || '';
        form.store_id = f.store_id || '';
        form.zone_id = f.zone_id || '';
        form.payment_method = f.payment_method || '';
        form.channel = f.channel || '';
        form.status = f.status || '';
      },
      { deep: true }
    );

    const currency = computed(() => d.value.cod?.currency_symbol || '₹');

    const money = (value) =>
      `${currency.value}${Number(value || 0).toLocaleString(undefined, {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
      })}`;

    const deltaPct = (current, prior) => {
      const c = Number(current || 0);
      const p = Number(prior || 0);
      if (p === 0) return c === 0 ? 0 : 100;
      return Math.round(((c - p) / Math.abs(p)) * 1000) / 10;
    };

    const deltaLabel = (current, prior) => {
      const pct = deltaPct(current, prior);
      if (pct === 0) return 'vs prior';
      return `${pct > 0 ? '+' : ''}${pct}% vs prior`;
    };

    const deltaClass = (current, prior) => {
      const pct = deltaPct(current, prior);
      if (pct > 0) return 'text-success';
      if (pct < 0) return 'text-danger';
      return 'text-muted';
    };

    const applyFilters = () => {
      loading.value = true;
      const params = {
        preset: form.preset,
        date_from: form.preset === 'custom' ? form.date_from : undefined,
        date_to: form.preset === 'custom' ? form.date_to : undefined,
        store_id: form.store_id || undefined,
        zone_id: form.zone_id || undefined,
        payment_method: form.payment_method || undefined,
        channel: form.channel || undefined,
        status: form.status || undefined,
      };
      router.get('/food-delivery/admin/dashboard', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onFinish: () => {
          loading.value = false;
        },
      });
    };

    const csvHref = computed(() => {
      const from = d.value.period?.from || form.date_from;
      const to = d.value.period?.to || form.date_to;
      const params = new URLSearchParams({ type: 'orders', preset: 'custom', date_from: from, date_to: to });
      return `/food-delivery/admin/reports?${params.toString()}`;
    });

    const trendChart = computed(() => {
      const daily = d.value.trends?.daily || [];
      return {
        series: [
          { name: 'Orders', type: 'column', data: daily.map((r) => r.orders_count) },
          { name: 'GMV (completed)', type: 'line', data: daily.map((r) => r.gmv) },
        ],
        options: {
          chart: { height: 320, toolbar: { show: false }, zoom: { enabled: false } },
          stroke: { width: [0, 3], curve: 'smooth' },
          dataLabels: { enabled: false },
          colors: ['#405189', '#0ab39c'],
          xaxis: { categories: daily.map((r) => r.day) },
          yaxis: [
            { title: { text: 'Orders' } },
            { opposite: true, title: { text: 'GMV' } },
          ],
          legend: { position: 'top' },
          noData: { text: 'No orders in this period' },
        },
      };
    });

    const paymentChart = computed(() => {
      const mix = d.value.payment_mix || [];
      return {
        series: mix.map((r) => r.count),
        options: {
          chart: { type: 'donut', height: 260 },
          labels: mix.map((r) => r.label),
          legend: { position: 'bottom' },
          colors: ['#405189', '#0ab39c', '#f7b84b', '#f06548', '#299cdb'],
          noData: { text: 'No completed orders' },
        },
      };
    });

    const peakChart = computed(() => {
      const hours = d.value.peak_hours || [];
      return {
        series: [{ name: 'Orders', data: hours.map((h) => h.orders_count) }],
        options: {
          chart: { type: 'bar', height: 260, toolbar: { show: false } },
          plotOptions: { bar: { columnWidth: '60%' } },
          dataLabels: { enabled: false },
          xaxis: { categories: hours.map((h) => h.label) },
          colors: ['#299cdb'],
          noData: { text: 'No order volume' },
        },
      };
    });

    const openStatusMax = computed(() =>
      Math.max(1, ...(d.value.attention?.open_orders_by_status || []).map((r) => r.count))
    );

    const hasPeriodOrders = computed(
      () => (d.value.health?.period_orders || 0) > 0 || (d.value.lifetime_completed || 0) > 0
    );

    const softLaunch = computed(
      () => (d.value.lifetime_completed || 0) === 0 && (d.value.attention?.open_orders_total || 0) === 0
    );

    const toggleInsight = (key) => {
      insightsOpen[key] = !insightsOpen[key];
    };

    const formatTime = (iso) => {
      if (!iso) return '—';
      try {
        return new Date(iso).toLocaleString(undefined, {
          month: 'short',
          day: 'numeric',
          hour: '2-digit',
          minute: '2-digit',
        });
      } catch (_) {
        return iso;
      }
    };

    return {
      d,
      form,
      loading,
      insightsOpen,
      money,
      deltaLabel,
      deltaClass,
      applyFilters,
      csvHref,
      trendChart,
      paymentChart,
      peakChart,
      openStatusMax,
      hasPeriodOrders,
      softLaunch,
      toggleInsight,
      formatTime,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="moduleName" />
    <PageHeader :title="moduleName" pageTitle="Dashboard" />

    <!-- Filters -->
    <BCard class="border-0 shadow-sm mb-3 fd-dash-filters">
      <BCardBody class="py-3">
        <div class="d-flex flex-wrap gap-2 align-items-end">
          <div>
            <label class="form-label small text-muted mb-1">Period</label>
            <select v-model="form.preset" class="form-select form-select-sm" @change="form.preset !== 'custom' && applyFilters()">
              <option value="today">Today</option>
              <option value="7d">Last 7 days</option>
              <option value="30d">Last 30 days</option>
              <option value="mtd">Month to date</option>
              <option value="custom">Custom</option>
            </select>
          </div>
          <template v-if="form.preset === 'custom'">
            <div>
              <label class="form-label small text-muted mb-1">From</label>
              <input v-model="form.date_from" type="date" class="form-control form-control-sm" />
            </div>
            <div>
              <label class="form-label small text-muted mb-1">To</label>
              <input v-model="form.date_to" type="date" class="form-control form-control-sm" />
            </div>
          </template>
          <div>
            <label class="form-label small text-muted mb-1">Restaurant</label>
            <select v-model="form.store_id" class="form-select form-select-sm" style="min-width: 140px">
              <option value="">All</option>
              <option v-for="s in d.filter_options?.stores || []" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
          </div>
          <div>
            <label class="form-label small text-muted mb-1">Zone</label>
            <select v-model="form.zone_id" class="form-select form-select-sm" style="min-width: 120px">
              <option value="">All</option>
              <option v-for="z in d.filter_options?.zones || []" :key="z.id" :value="z.id">{{ z.name }}</option>
            </select>
          </div>
          <div>
            <label class="form-label small text-muted mb-1">Payment</label>
            <select v-model="form.payment_method" class="form-select form-select-sm">
              <option value="">All</option>
              <option value="cash">Cash</option>
              <option value="card">Card</option>
              <option value="upi">UPI</option>
            </select>
          </div>
          <div>
            <label class="form-label small text-muted mb-1">Channel</label>
            <select v-model="form.channel" class="form-select form-select-sm">
              <option value="">All</option>
              <option value="online">Online</option>
              <option value="pos">POS</option>
            </select>
          </div>
          <button type="button" class="btn btn-primary btn-sm" :disabled="loading" @click="applyFilters">
            {{ loading ? 'Loading…' : 'Apply' }}
          </button>
          <a :href="csvHref" class="btn btn-outline-secondary btn-sm">Reports</a>
          <span class="small text-muted ms-auto">{{ d.period?.label }} · v{{ moduleVersion }}</span>
        </div>
      </BCardBody>
    </BCard>

    <div v-if="softLaunch" class="alert alert-info mb-3">
      Waiting for first completed orders — KPIs will fill in as the marketplace goes live.
    </div>

    <!-- Attention strip -->
    <div class="fd-kpi-scroll mb-3">
      <BRow class="g-3 flex-nowrap flex-md-wrap">
        <BCol md="3" sm="6" style="min-width: 200px">
          <BCard class="border-0 shadow-sm h-100" :class="{ 'border-start border-danger border-3': d.attention.unaccepted_placed_count > 0 }">
            <BCardBody>
              <div class="text-muted small">Unaccepted &gt; {{ d.attention.unaccepted_threshold_mins }} min</div>
              <div class="fs-3 fw-semibold" :class="{ 'text-danger': d.attention.unaccepted_placed_count > 0 }">
                {{ d.attention.unaccepted_placed_count }}
              </div>
              <Link href="/food-delivery/admin/orders" class="small">View orders</Link>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol md="3" sm="6" style="min-width: 200px">
          <BCard class="border-0 shadow-sm h-100" :class="{ 'border-start border-warning border-3': d.attention.pending_refunds_count > 0 }">
            <BCardBody>
              <div class="text-muted small">Pending refunds</div>
              <div class="fs-3 fw-semibold" :class="{ 'text-warning': d.attention.pending_refunds_count > 0 }">
                {{ d.attention.pending_refunds_count }}
              </div>
              <Link href="/food-delivery/admin/refund-requests" class="small">Refund queue</Link>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol md="3" sm="6" style="min-width: 200px">
          <BCard class="border-0 shadow-sm h-100" :class="{ 'border-start border-warning border-3': d.attention.cod_outstanding_sum > 0 }">
            <BCardBody>
              <div class="text-muted small">COD outstanding</div>
              <div class="fs-3 fw-semibold">{{ money(d.attention.cod_outstanding_sum) }}</div>
              <Link href="/food-delivery/admin/cod-settlements" class="small">Settlements</Link>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol md="3" sm="6" style="min-width: 200px">
          <BCard class="border-0 shadow-sm h-100" :class="{ 'border-start border-info border-3': d.attention.pending_store_approvals > 0 }">
            <BCardBody>
              <div class="text-muted small">Pending store approvals</div>
              <div class="fs-3 fw-semibold">{{ d.attention.pending_store_approvals }}</div>
              <Link href="/food-delivery/admin/pending-stores" class="small">Review stores</Link>
            </BCardBody>
          </BCard>
        </BCol>
      </BRow>
    </div>

    <!-- Health KPIs -->
    <div class="fd-kpi-scroll mb-3">
      <BRow class="g-3 flex-nowrap flex-md-wrap">
        <BCol lg="2" md="4" sm="6" style="min-width: 160px">
          <BCard class="border-0 shadow-sm h-100">
            <BCardBody>
              <div class="text-muted small">Today’s orders</div>
              <div class="fs-4 fw-semibold">{{ d.health.today_orders || 0 }}</div>
              <small :class="deltaClass(d.health.today_orders, d.health.today_orders_prior)">
                {{ deltaLabel(d.health.today_orders, d.health.today_orders_prior) }}
              </small>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol lg="2" md="4" sm="6" style="min-width: 160px">
          <BCard class="border-0 shadow-sm h-100">
            <BCardBody>
              <div class="text-muted small">Today’s GMV</div>
              <div class="fs-4 fw-semibold">{{ money(d.health.today_gmv) }}</div>
              <small class="text-muted d-block">Completed orders · total_price</small>
              <small :class="deltaClass(d.health.today_gmv, d.health.today_gmv_prior)">
                {{ deltaLabel(d.health.today_gmv, d.health.today_gmv_prior) }}
              </small>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol lg="2" md="4" sm="6" style="min-width: 160px">
          <BCard class="border-0 shadow-sm h-100">
            <BCardBody>
              <div class="text-muted small">Open orders</div>
              <div class="fs-4 fw-semibold">{{ d.attention.open_orders_total }}</div>
              <Link href="/food-delivery/admin/orders" class="small">Live funnel</Link>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol lg="2" md="4" sm="6" style="min-width: 160px">
          <BCard class="border-0 shadow-sm h-100">
            <BCardBody>
              <div class="text-muted small">Active restaurants</div>
              <div class="fs-4 fw-semibold">{{ d.health.active_restaurants || 0 }}</div>
              <small class="text-muted">{{ d.health.open_now_restaurants || 0 }} open now · {{ d.health.approved_restaurants || 0 }} approved</small>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol lg="2" md="4" sm="6" style="min-width: 160px">
          <BCard class="border-0 shadow-sm h-100">
            <BCardBody>
              <div class="text-muted small">Period GMV</div>
              <div class="fs-4 fw-semibold">{{ money(d.health.period_gmv) }}</div>
              <small :class="deltaClass(d.health.period_gmv, d.health.period_gmv_prior)">
                {{ deltaLabel(d.health.period_gmv, d.health.period_gmv_prior) }}
              </small>
            </BCardBody>
          </BCard>
        </BCol>
        <BCol lg="2" md="4" sm="6" style="min-width: 160px">
          <BCard class="border-0 shadow-sm h-100">
            <BCardBody>
              <div class="text-muted small">Cancel rate</div>
              <div class="fs-4 fw-semibold">{{ d.health.cancellation_rate || 0 }}%</div>
              <small :class="deltaClass(d.health.cancellation_rate_prior, d.health.cancellation_rate)">
                {{ deltaLabel(d.health.cancellation_rate, d.health.cancellation_rate_prior) }}
              </small>
            </BCardBody>
          </BCard>
        </BCol>
      </BRow>
    </div>

    <BRow class="g-3 mb-3">
      <!-- Main chart + status -->
      <BCol xl="8">
        <BCard class="border-0 shadow-sm mb-3">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between align-items-center">
            <div>
              <h5 class="card-title mb-0">Orders &amp; GMV trend</h5>
              <small class="text-muted">GMV = completed order total_price · Food GMV in tables uses store_price</small>
            </div>
            <span class="badge bg-light text-dark border">AOV {{ money(d.health.aov) }}</span>
          </BCardHeader>
          <BCardBody>
            <div v-if="!hasPeriodOrders" class="text-center text-muted py-5">
              No completed orders in this period. Adjust filters or wait for live traffic.
            </div>
            <apexchart
              v-else
              type="line"
              height="320"
              :options="trendChart.options"
              :series="trendChart.series"
            />
          </BCardBody>
        </BCard>

        <BRow class="g-3">
          <BCol md="6">
            <BCard class="border-0 shadow-sm h-100">
              <BCardHeader class="bg-transparent border-bottom">
                <h5 class="card-title mb-0">Open funnel (live)</h5>
              </BCardHeader>
              <BCardBody>
                <div v-for="row in d.attention.open_orders_by_status" :key="row.status" class="mb-2">
                  <div class="d-flex justify-content-between small mb-1">
                    <span>{{ row.label }}</span>
                    <strong>{{ row.count }}</strong>
                  </div>
                  <div class="progress" style="height: 6px">
                    <div
                      class="progress-bar"
                      role="progressbar"
                      :style="{ width: `${(row.count / openStatusMax) * 100}%` }"
                    />
                  </div>
                </div>
              </BCardBody>
            </BCard>
          </BCol>
          <BCol md="6">
            <BCard class="border-0 shadow-sm h-100">
              <BCardHeader class="bg-transparent border-bottom">
                <h5 class="card-title mb-0">Period status mix</h5>
              </BCardHeader>
              <BCardBody class="p-0">
                <div class="table-responsive" style="max-height: 280px">
                  <table class="table table-sm align-middle mb-0">
                    <thead class="table-light sticky-top">
                      <tr><th>Status</th><th class="text-end">Count</th></tr>
                    </thead>
                    <tbody>
                      <tr v-if="!(d.status_breakdown || []).length">
                        <td colspan="2" class="text-center text-muted py-4">No orders in period</td>
                      </tr>
                      <tr v-for="row in d.status_breakdown" :key="row.status">
                        <td>{{ row.label }}</td>
                        <td class="text-end fw-medium">{{ row.count }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </BCardBody>
            </BCard>
          </BCol>
        </BRow>
      </BCol>

      <!-- Sidebar -->
      <BCol xl="4">
        <BCard class="border-0 shadow-sm mb-3">
          <BCardHeader class="bg-transparent border-bottom">
            <h5 class="card-title mb-0">Needs attention</h5>
          </BCardHeader>
          <BCardBody>
            <div v-if="!(d.attention.items || []).length" class="text-success small">
              Nothing needs attention right now.
            </div>
            <div v-for="item in d.attention.items" :key="item.key" class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
              <div>
                <div class="fw-medium small">{{ item.label }}</div>
                <span class="badge" :class="`bg-${item.severity}-subtle text-${item.severity}`">{{ item.count }}</span>
              </div>
              <Link :href="item.href" class="btn btn-sm btn-soft-primary">Open</Link>
            </div>
            <div class="small text-muted mt-2">
              Pending payout exposure: <strong>{{ money(d.attention.pending_payout_amount) }}</strong>
              · Commission (period): <strong>{{ money(d.health.period_commission) }}</strong>
            </div>
          </BCardBody>
        </BCard>

        <BCard class="border-0 shadow-sm mb-3">
          <BCardHeader class="bg-transparent border-bottom">
            <h5 class="card-title mb-0">COD health</h5>
          </BCardHeader>
          <BCardBody>
            <div class="d-flex justify-content-between small mb-1"><span>Outstanding</span><strong>{{ money(d.cod.total_pending) }}</strong></div>
            <div class="d-flex justify-content-between small mb-1"><span>Remitted</span><strong>{{ money(d.cod.total_remitted) }}</strong></div>
            <div class="d-flex justify-content-between small mb-1"><span>Drivers with balance</span><strong>{{ d.cod.drivers_with_outstanding || 0 }}</strong></div>
            <div class="d-flex justify-content-between small mb-1"><span>Overdue</span><strong>{{ d.cod.overdue_drivers || 0 }}</strong></div>
            <div class="d-flex justify-content-between small mb-3"><span>Pending requests</span><strong>{{ d.cod.pending_settlement_requests || 0 }}</strong></div>
            <Link href="/food-delivery/admin/cod-settlements" class="btn btn-soft-secondary btn-sm w-100">Open COD settlements</Link>
          </BCardBody>
        </BCard>

        <BCard class="border-0 shadow-sm mb-3">
          <BCardHeader class="bg-transparent border-bottom">
            <h5 class="card-title mb-0">Payment mix</h5>
          </BCardHeader>
          <BCardBody>
            <apexchart
              v-if="(d.payment_mix || []).length"
              type="donut"
              height="260"
              :options="paymentChart.options"
              :series="paymentChart.series"
            />
            <div v-else class="text-muted small text-center py-4">No completed payments in period</div>
            <div class="mt-2">
              <div v-for="ch in d.channel_mix" :key="ch.key" class="d-flex justify-content-between small">
                <span>{{ ch.label }}</span>
                <span>{{ ch.count }} · {{ money(ch.food_gmv) }}</span>
              </div>
            </div>
          </BCardBody>
        </BCard>

        <BCard class="border-0 shadow-sm">
          <BCardBody>
            <h5 class="card-title mb-2">Quick actions</h5>
            <div class="d-grid gap-2">
              <Link href="/food-delivery/admin/orders" class="btn btn-soft-primary btn-sm">Orders</Link>
              <Link href="/food-delivery/admin/refund-requests" class="btn btn-soft-warning btn-sm">Refunds</Link>
              <Link href="/food-delivery/admin/payouts" class="btn btn-soft-success btn-sm">Store payouts</Link>
              <Link href="/food-delivery/admin/pending-stores" class="btn btn-soft-info btn-sm">Pending stores</Link>
              <Link href="/food-delivery/admin/promo-codes" class="btn btn-soft-secondary btn-sm">Promo codes</Link>
              <a
                v-if="userWebEnabled"
                href="/food-delivery"
                target="_blank"
                rel="noopener"
                class="btn btn-primary btn-sm"
              >Customer website</a>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <!-- Insights (collapsible) -->
    <h5 class="mb-3">Insights</h5>

    <BCard class="border-0 shadow-sm mb-3">
      <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('restaurants')">
        <h5 class="card-title mb-0">Top restaurants</h5>
        <i :class="insightsOpen.restaurants ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
      </BCardHeader>
      <BCardBody v-show="insightsOpen.restaurants" class="p-0">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Restaurant</th>
                <th class="text-end">Orders</th>
                <th class="text-end">Food GMV</th>
                <th class="text-end">Cancel %</th>
                <th class="text-end">Rating</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!(d.top_restaurants || []).length">
                <td colspan="5" class="text-center text-muted py-4">No restaurant sales in period</td>
              </tr>
              <tr v-for="row in d.top_restaurants" :key="row.id">
                <td>
                  <Link :href="`/food-delivery/admin/stores/edit/${row.id}`">{{ row.name }}</Link>
                </td>
                <td class="text-end">{{ row.orders_count }}</td>
                <td class="text-end">{{ money(row.food_gmv) }}</td>
                <td class="text-end">{{ row.cancel_rate }}%</td>
                <td class="text-end">{{ row.rating ?? '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </BCardBody>
    </BCard>

    <BCard class="border-0 shadow-sm mb-3">
      <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('recent')">
        <h5 class="card-title mb-0">Recent orders</h5>
        <i :class="insightsOpen.recent ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
      </BCardHeader>
      <BCardBody v-show="insightsOpen.recent" class="p-0">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Order</th>
                <th>Store</th>
                <th>Customer</th>
                <th>Status</th>
                <th class="text-end">Total</th>
                <th>When</th>
              </tr>
            </thead>
            <tbody>
              <tr v-if="!(d.recent_orders || []).length">
                <td colspan="6" class="text-center text-muted py-4">No recent orders</td>
              </tr>
              <tr v-for="row in d.recent_orders" :key="row.id">
                <td><code>{{ row.order_no }}</code></td>
                <td>{{ row.store_name || '—' }}</td>
                <td>{{ row.customer_name || '—' }}</td>
                <td><span class="badge bg-light text-dark border">{{ row.status_label }}</span></td>
                <td class="text-end">{{ money(row.total_price) }}</td>
                <td class="small text-muted">{{ formatTime(row.created_at) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </BCardBody>
    </BCard>

    <BRow class="g-3 mb-3">
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('items')">
            <h5 class="card-title mb-0">Best-selling items</h5>
            <i :class="insightsOpen.items ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.items" class="p-0">
            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Item</th><th class="text-end">Qty</th><th class="text-end">Revenue</th></tr></thead>
                <tbody>
                  <tr v-if="!(d.top_items || []).length"><td colspan="3" class="text-center text-muted py-3">No item sales</td></tr>
                  <tr v-for="(row, i) in d.top_items" :key="i">
                    <td>{{ row.name }}</td>
                    <td class="text-end">{{ row.quantity }}</td>
                    <td class="text-end">{{ money(row.revenue) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('peak')">
            <h5 class="card-title mb-0">Peak ordering hours</h5>
            <i :class="insightsOpen.peak ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.peak">
            <apexchart type="bar" height="260" :options="peakChart.options" :series="peakChart.series" />
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <BRow class="g-3 mb-3">
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('zones')">
            <h5 class="card-title mb-0">Top delivery zones</h5>
            <i :class="insightsOpen.zones ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.zones" class="p-0">
            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Zone</th><th class="text-end">Orders</th><th class="text-end">GMV</th></tr></thead>
                <tbody>
                  <tr v-if="!(d.zones || []).length"><td colspan="3" class="text-center text-muted py-3">No zone data</td></tr>
                  <tr v-for="(row, i) in d.zones" :key="i">
                    <td>{{ row.name }}</td>
                    <td class="text-end">{{ row.orders_count }}</td>
                    <td class="text-end">{{ money(row.gmv) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('customers')">
            <h5 class="card-title mb-0">Customer growth</h5>
            <i :class="insightsOpen.customers ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.customers">
            <div class="d-flex gap-4">
              <div>
                <div class="text-muted small">New customers</div>
                <div class="fs-3 fw-semibold">{{ d.customers?.new || 0 }}</div>
              </div>
              <div>
                <div class="text-muted small">Returning</div>
                <div class="fs-3 fw-semibold">{{ d.customers?.returning || 0 }}</div>
              </div>
            </div>
            <small class="text-muted">Based on first food order date vs selected period.</small>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <BRow class="g-3 mb-3">
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('drivers')">
            <h5 class="card-title mb-0">Driver deliveries</h5>
            <i :class="insightsOpen.drivers ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.drivers" class="p-0">
            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <thead class="table-light">
                  <tr><th>Driver</th><th class="text-end">Deliveries</th><th class="text-end">GMV</th><th class="text-end">Fee share</th></tr>
                </thead>
                <tbody>
                  <tr v-if="!(d.drivers || []).length"><td colspan="4" class="text-center text-muted py-3">No completed food trips with drivers</td></tr>
                  <tr v-for="row in d.drivers" :key="row.driver_id">
                    <td>{{ row.name }}</td>
                    <td class="text-end">{{ row.deliveries }}</td>
                    <td class="text-end">{{ money(row.gmv) }}</td>
                    <td class="text-end">{{ money(row.driver_fee) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('cancels')">
            <h5 class="card-title mb-0">Cancel reasons</h5>
            <i :class="insightsOpen.cancels ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.cancels" class="p-0">
            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Reason</th><th>Tag</th><th class="text-end">Count</th></tr></thead>
                <tbody>
                  <tr v-if="!(d.cancel_reasons || []).length"><td colspan="3" class="text-center text-muted py-3">No cancellations recorded</td></tr>
                  <tr v-for="(row, i) in d.cancel_reasons" :key="i">
                    <td>{{ row.label }}</td>
                    <td><code class="small">{{ row.tag }}</code></td>
                    <td class="text-end">{{ row.count }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <BRow class="g-3 mb-4">
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('promos')">
            <h5 class="card-title mb-0">Promo effectiveness</h5>
            <i :class="insightsOpen.promos ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.promos" class="p-0">
            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th>Code</th><th class="text-end">Uses</th><th class="text-end">Discount given</th></tr></thead>
                <tbody>
                  <tr v-if="!(d.promo_effectiveness || []).length"><td colspan="3" class="text-center text-muted py-3">No promo redemptions</td></tr>
                  <tr v-for="(row, i) in d.promo_effectiveness" :key="i">
                    <td><code>{{ row.code }}</code></td>
                    <td class="text-end">{{ row.uses }}</td>
                    <td class="text-end">{{ money(row.discount_total) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div class="px-3 py-2 small text-muted">
              Period promo discount on completed orders: {{ money(d.health.promo_discount_total) }}
            </div>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="6">
        <BCard class="border-0 shadow-sm h-100">
          <BCardHeader class="bg-transparent border-bottom d-flex justify-content-between" role="button" @click="toggleInsight('sla')">
            <h5 class="card-title mb-0">SLA latency</h5>
            <i :class="insightsOpen.sla ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'" />
          </BCardHeader>
          <BCardBody v-show="insightsOpen.sla">
            <div class="alert alert-secondary mb-0 small">
              {{ d.sla_latency?.message || 'Not available' }}
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>

<style scoped>
.fd-dash-filters {
  position: sticky;
  top: 64px;
  z-index: 20;
  border: 1px solid rgba(15, 23, 42, 0.08) !important;
  border-radius: 14px !important;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05) !important;
}

.fd-kpi-scroll :deep(.card) {
  border: 1px solid rgba(15, 23, 42, 0.08) !important;
  border-radius: 14px !important;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05) !important;
  transition: box-shadow 200ms ease, transform 200ms ease;
}

.fd-kpi-scroll :deep(.card:hover) {
  box-shadow: 0 4px 16px rgba(15, 23, 42, 0.07) !important;
  transform: translateY(-1px);
}

.fd-kpi-scroll :deep(.card-title),
:deep(.card-title) {
  font-size: 0.9375rem;
  font-weight: 600;
  letter-spacing: -0.015em;
}

.fd-kpi-scroll :deep(h3),
.fd-kpi-scroll :deep(.fs-3),
.fd-kpi-scroll :deep(.display-6) {
  font-weight: 600;
  letter-spacing: -0.03em;
  font-variant-numeric: tabular-nums;
}

@media (max-width: 767.98px) {
  .fd-kpi-scroll {
    overflow-x: auto;
    margin-left: -0.5rem;
    margin-right: -0.5rem;
    padding: 0 0.5rem 0.25rem;
  }
  .fd-dash-filters {
    position: static;
  }
}
</style>
