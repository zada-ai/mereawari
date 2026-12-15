<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';

const PRESETS = [
  { key: 'today', label: 'Today' },
  { key: '7d', label: '7 days' },
  { key: '30d', label: '30 days' },
  { key: 'mtd', label: 'This month' },
  { key: 'custom', label: 'Custom' },
];

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    moduleName: { type: String, default: 'Ecommerce' },
    moduleVersion: { type: String, default: '' },
    dashboard: { type: Object, required: true },
  },
  data() {
    const f = this.dashboard.filters || {};

    return {
      presets: PRESETS,
      form: {
        preset: f.preset || '7d',
        date_from: f.date_from || '',
        date_to: f.date_to || '',
        seller_id: f.seller_id || '',
        zone_id: f.zone_id || '',
        payment_method: f.payment_method || '',
      },
      open: { sellers: true, recent: true, products: false, peak: false, zones: false, customers: false, drivers: false, cancels: false, returns: false, speed: false, catalog: false },
    };
  },
  computed: {
    d() {
      return this.dashboard;
    },
    healthFindings() {
      return this.d.health && this.d.health.ok === false ? this.d.health.findings || [] : [];
    },
    attentionItems() {
      return (this.d.attention.items || []).filter((i) => i.count > 0);
    },
    kpiCards() {
      const k = this.d.kpis;

      return [
        { label: 'Orders today', value: k.today_orders, prior: k.today_orders_prior, icon: 'ri-shopping-bag-3-line' },
        { label: 'GMV today', value: this.money(k.today_gmv), prior: k.today_gmv_prior, raw: k.today_gmv, icon: 'ri-money-rupee-circle-line' },
        { label: `Orders · ${this.d.period.label}`, value: k.period_orders, prior: k.period_orders_prior, icon: 'ri-stack-line' },
        { label: `GMV · ${this.d.period.label}`, value: this.money(k.period_gmv), prior: k.period_gmv_prior, raw: k.period_gmv, icon: 'ri-line-chart-line' },
        { label: 'Average order value', value: this.money(k.aov), icon: 'ri-price-tag-3-line' },
        { label: 'Platform commission', value: this.money(k.period_commission), icon: 'ri-percent-line' },
        { label: 'Cancellation rate', value: `${k.cancellation_rate}%`, prior: k.cancellation_rate_prior, raw: k.cancellation_rate, invert: true, icon: 'ri-close-circle-line' },
        { label: 'Sellers open now', value: `${k.open_now_sellers} / ${k.approved_sellers}`, icon: 'ri-store-2-line' },
      ];
    },
    trendSeries() {
      const t = this.d.trends.daily;

      return [
        { name: 'GMV', type: 'column', data: t.map((x) => x.gmv) },
        { name: 'Orders', type: 'line', data: t.map((x) => x.orders_count) },
      ];
    },
    trendOptions() {
      return {
        chart: { toolbar: { show: false }, stacked: false },
        stroke: { width: [0, 3], curve: 'smooth' },
        xaxis: { categories: this.d.trends.daily.map((x) => x.day.slice(5)), tickAmount: Math.min(this.d.trends.daily.length, 10) },
        yaxis: [{ title: { text: 'GMV' }, labels: { formatter: (v) => Math.round(v) } }, { opposite: true, title: { text: 'Orders' }, labels: { formatter: (v) => Math.round(v) } }],
        dataLabels: { enabled: false },
        legend: { position: 'top' },
        colors: ['#405189', '#0ab39c'],
      };
    },
    statusSeries() {
      return this.d.status_breakdown.map((s) => s.count);
    },
    statusOptions() {
      return { chart: { type: 'donut', width: '100%' }, labels: this.d.status_breakdown.map((s) => s.label), legend: { position: 'bottom' }, dataLabels: { enabled: false } };
    },
    peakSeries() {
      return [{ name: 'Orders', data: this.d.peak_hours.map((h) => h.orders_count) }];
    },
    peakOptions() {
      return {
        chart: { toolbar: { show: false } },
        xaxis: { categories: this.d.peak_hours.map((h) => h.hour), title: { text: 'Hour of day' } },
        dataLabels: { enabled: false },
        colors: ['#f7b84b'],
        plotOptions: { bar: { columnWidth: '70%' } },
      };
    },
    openTotal() {
      return Math.max(1, ...this.d.open_orders_by_status.map((s) => s.count));
    },
    hasData() {
      return this.d.kpis.period_orders > 0;
    },
    cod() {
      return this.d.cod || {};
    },
  },
  methods: {
    money(v) {
      return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    },
    delta(card) {
      if (card.prior === undefined || card.prior === null) return null;
      const now = card.raw !== undefined ? Number(card.raw) : Number(card.value);
      const before = Number(card.prior);
      if (!before) return now ? { text: 'new', good: !card.invert } : null;
      const pct = ((now - before) / before) * 100;
      if (Math.abs(pct) < 0.05) return { text: '0%', good: null };

      return { text: `${pct > 0 ? '+' : ''}${pct.toFixed(1)}%`, good: card.invert ? pct < 0 : pct > 0 };
    },
    apply() {
      const params = { ...this.form };
      Object.keys(params).forEach((k) => params[k] === '' && delete params[k]);
      if (params.preset !== 'custom') {
        delete params.date_from;
        delete params.date_to;
      }
      router.get('/ecommerce/admin/dashboard', params, { preserveState: true, preserveScroll: true, replace: true, only: ['dashboard'] });
    },
    pick(key) {
      this.form.preset = key;
      if (key !== 'custom') this.apply();
    },
    toggle(k) {
      this.open[k] = !this.open[k];
    },
    severityClass(s) {
      return { danger: 'text-danger', warning: 'text-warning', info: 'text-info' }[s] || 'text-muted';
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Ecommerce Dashboard" />
    <PageHeader title="Dashboard" :pageTitle="moduleName" />

    <div v-if="healthFindings.length" class="alert alert-danger" role="alert">
      <strong>Marketplace health check found problems</strong>
      (last run {{ d.health.checked_at }}). Run <code>php artisan ecommerce:health --fix</code> for the ones marked fixable.
      <ul class="mb-0 mt-2">
        <li v-for="f in healthFindings" :key="f.code">
          {{ f.code.replace(/_/g, ' ') }}: <strong>{{ f.count }}</strong>
          <span v-if="f.fixable" class="badge bg-info-subtle text-info ms-1">fixable</span>
          <span class="text-muted ms-1">e.g. {{ f.samples.join(', ') }}</span>
        </li>
      </ul>
    </div>

    <!-- Filters -->
    <BCard no-body>
      <BCardBody class="d-flex flex-wrap gap-2 align-items-end">
        <div class="btn-group" role="group" aria-label="Period">
          <button v-for="p in presets" :key="p.key" type="button" class="btn btn-sm" :class="form.preset === p.key ? 'btn-primary' : 'btn-outline-primary'" @click="pick(p.key)">{{ p.label }}</button>
        </div>
        <template v-if="form.preset === 'custom'">
          <input v-model="form.date_from" type="date" class="form-control form-control-sm w-auto" aria-label="From" />
          <input v-model="form.date_to" type="date" class="form-control form-control-sm w-auto" aria-label="To" />
        </template>
        <select v-model="form.seller_id" class="form-select form-select-sm w-auto" aria-label="Seller" @change="apply">
          <option value="">All sellers</option>
          <option v-for="s in d.filter_options.sellers" :key="s.id" :value="s.id">{{ s.name }}</option>
        </select>
        <select v-model="form.zone_id" class="form-select form-select-sm w-auto" aria-label="Zone" @change="apply">
          <option value="">All zones</option>
          <option v-for="z in d.filter_options.zones" :key="z.id" :value="z.id">{{ z.name }}</option>
        </select>
        <select v-model="form.payment_method" class="form-select form-select-sm w-auto" aria-label="Payment" @change="apply">
          <option value="">Any payment</option>
          <option value="cod">Cash on delivery</option>
          <option value="wallet">Wallet</option>
          <option value="online">Online</option>
        </select>
        <button v-if="form.preset === 'custom'" class="btn btn-sm btn-success" @click="apply">Apply</button>
        <small class="text-muted ms-auto">{{ d.period.from }} → {{ d.period.to }} · compared with {{ d.period.prior_from }} → {{ d.period.prior_to }}</small>
      </BCardBody>
    </BCard>

    <!-- KPIs -->
    <BRow>
      <BCol v-for="c in kpiCards" :key="c.label" xl="3" md="6">
        <BCard no-body class="card-animate">
          <BCardBody>
            <div class="d-flex align-items-center">
              <div class="flex-grow-1">
                <p class="text-uppercase fw-medium text-muted mb-2 fs-12">{{ c.label }}</p>
                <h3 class="mb-0">{{ c.value }}</h3>
                <small v-if="delta(c)" :class="delta(c).good === null ? 'text-muted' : delta(c).good ? 'text-success' : 'text-danger'">{{ delta(c).text }} <span class="text-muted">vs before</span></small>
              </div>
              <div class="avatar-sm flex-shrink-0"><span class="avatar-title bg-primary-subtle text-primary rounded fs-3"><i :class="c.icon"></i></span></div>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <!-- Needs attention + open funnel -->
    <BRow>
      <BCol lg="6">
        <BCard no-body class="h-100">
          <BCardHeader><h5 class="mb-0">Needs attention</h5></BCardHeader>
          <BCardBody>
            <ul v-if="attentionItems.length" class="list-unstyled mb-0">
              <li v-for="i in attentionItems" :key="i.key" class="d-flex justify-content-between align-items-center py-2 border-bottom">
                <Link :href="i.href" class="text-reset"><i class="ri-error-warning-line me-2" :class="severityClass(i.severity)"></i>{{ i.label }}</Link>
                <span class="badge rounded-pill" :class="i.severity === 'danger' ? 'bg-danger' : i.severity === 'warning' ? 'bg-warning' : 'bg-info'">{{ i.count }}</span>
              </li>
            </ul>
            <p v-else class="text-muted mb-0"><i class="ri-checkbox-circle-line text-success me-1"></i>Nothing needs a person right now.</p>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="6">
        <BCard no-body class="h-100">
          <BCardHeader class="d-flex justify-content-between"><h5 class="mb-0">Open orders now</h5><span class="text-muted">{{ d.attention.open_orders_total }} open</span></BCardHeader>
          <BCardBody>
            <div v-for="s in d.open_orders_by_status" :key="s.status" class="mb-2">
              <div class="d-flex justify-content-between"><span>{{ s.label }}</span><strong>{{ s.count }}</strong></div>
              <div class="progress" style="height: 6px"><div class="progress-bar" :style="{ width: (s.count / openTotal) * 100 + '%' }"></div></div>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <!-- Charts -->
    <BRow v-if="hasData">
      <BCol lg="8">
        <BCard no-body>
          <BCardHeader><h5 class="mb-0">Orders and GMV</h5></BCardHeader>
          <BCardBody><apexchart type="line" width="100%" height="300" :options="trendOptions" :series="trendSeries" /></BCardBody>
        </BCard>
      </BCol>
      <BCol lg="4">
        <BCard no-body>
          <BCardHeader><h5 class="mb-0">Order status</h5></BCardHeader>
          <BCardBody><apexchart type="donut" width="100%" height="auto" :options="statusOptions" :series="statusSeries" /></BCardBody>
        </BCard>
      </BCol>
    </BRow>
    <BCard v-else no-body>
      <BCardBody class="text-muted">No orders in this period for the chosen filters.</BCardBody>
    </BCard>

    <!-- COD health + payment mix + quick actions -->
    <BRow>
      <BCol lg="4">
        <BCard no-body class="h-100">
          <BCardHeader><h5 class="mb-0">Courier cash (COD)</h5></BCardHeader>
          <BCardBody>
            <template v-if="cod.available">
              <p class="mb-1">Owed by drivers: <strong>{{ cod.currency_symbol }}{{ money(cod.total_pending) }}</strong></p>
              <p class="mb-1">Drivers with a balance: <strong>{{ cod.drivers_with_outstanding }}</strong> · near limit: <strong>{{ cod.overdue_drivers }}</strong> · blocked: <strong>{{ cod.blocked_drivers }}</strong></p>
              <p class="mb-2">Settlement requests waiting: <strong>{{ cod.pending_settlement_requests }}</strong></p>
              <a href="/food-delivery/admin/cod-settlements" class="btn btn-sm btn-outline-primary">COD settlements</a>
            </template>
            <p v-else class="text-muted mb-0">COD settlements are managed in the Food module, which is not enabled.</p>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="4">
        <BCard no-body class="h-100">
          <BCardHeader><h5 class="mb-0">Payment mix</h5></BCardHeader>
          <BCardBody>
            <table v-if="d.payment_mix.length" class="table table-sm mb-0">
              <tbody>
                <tr v-for="p in d.payment_mix" :key="p.key"><td>{{ p.label }}</td><td class="text-end">{{ p.count }}</td><td class="text-end text-muted">{{ money(p.gmv) }}</td></tr>
              </tbody>
            </table>
            <p v-else class="text-muted mb-0">No orders in this period.</p>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="4">
        <BCard no-body class="h-100">
          <BCardHeader><h5 class="mb-0">Quick actions</h5></BCardHeader>
          <BCardBody class="d-flex flex-wrap gap-2">
            <Link href="/ecommerce/admin/orders" class="btn btn-sm btn-light">Orders</Link>
            <Link href="/ecommerce/admin/returns" class="btn btn-sm btn-light">Returns</Link>
            <Link href="/ecommerce/admin/payouts" class="btn btn-sm btn-light">Payouts</Link>
            <Link href="/ecommerce/admin/reports" class="btn btn-sm btn-light">Reports</Link>
            <Link href="/ecommerce/admin/products" class="btn btn-sm btn-light">Products</Link>
            <Link href="/ecommerce/admin/pending-store-owners" class="btn btn-sm btn-light">Approvals</Link>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <!-- Insights -->
    <BCard no-body>
      <BCardHeader role="button" @click="toggle('sellers')"><h5 class="mb-0">Top sellers <i :class="open.sellers ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.sellers">
        <table v-if="d.top_sellers.length" class="table table-sm mb-0">
          <thead><tr><th>Seller</th><th class="text-end">Orders</th><th class="text-end">GMV</th><th class="text-end">Cancel %</th><th class="text-end">Rating</th></tr></thead>
          <tbody><tr v-for="s in d.top_sellers" :key="s.id"><td>{{ s.name }}</td><td class="text-end">{{ s.orders_count }}</td><td class="text-end">{{ money(s.gmv) }}</td><td class="text-end">{{ s.cancel_rate }}</td><td class="text-end">{{ s.rating ?? '–' }}</td></tr></tbody>
        </table>
        <p v-else class="text-muted mb-0">No sales in this period.</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('recent')"><h5 class="mb-0">Recent orders <i :class="open.recent ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.recent">
        <table v-if="d.recent_orders.length" class="table table-sm mb-0">
          <thead><tr><th>Order</th><th>Seller</th><th>Customer</th><th>Status</th><th class="text-end">Total</th><th>Placed</th></tr></thead>
          <tbody>
            <tr v-for="o in d.recent_orders" :key="o.id">
              <td><Link :href="`/ecommerce/admin/orders/${o.id}`">{{ o.order_no }}</Link></td>
              <td>{{ o.store_name }}</td><td>{{ o.customer_name }}</td>
              <td><span class="badge bg-light text-body">{{ o.status_label }}</span></td>
              <td class="text-end">{{ money(o.total_price) }}</td><td class="text-muted">{{ o.created_at }}</td>
            </tr>
          </tbody>
        </table>
        <p v-else class="text-muted mb-0">No orders yet.</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('products')"><h5 class="mb-0">Best-selling products <i :class="open.products ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.products">
        <table v-if="d.top_products.length" class="table table-sm mb-0">
          <thead><tr><th>Product</th><th class="text-end">Units</th><th class="text-end">Revenue</th></tr></thead>
          <tbody><tr v-for="p in d.top_products" :key="p.name"><td>{{ p.name }}</td><td class="text-end">{{ p.quantity }}</td><td class="text-end">{{ money(p.revenue) }}</td></tr></tbody>
        </table>
        <p v-else class="text-muted mb-0">No sales in this period.</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('peak')"><h5 class="mb-0">Peak ordering hours <i :class="open.peak ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.peak"><apexchart type="bar" width="100%" height="240" :options="peakOptions" :series="peakSeries" /></BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('zones')"><h5 class="mb-0">Top delivery zones <i :class="open.zones ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.zones">
        <table v-if="d.zones.length" class="table table-sm mb-0">
          <thead><tr><th>Zone</th><th class="text-end">Orders</th><th class="text-end">GMV</th></tr></thead>
          <tbody><tr v-for="z in d.zones" :key="z.name"><td>{{ z.name }}</td><td class="text-end">{{ z.orders_count }}</td><td class="text-end">{{ money(z.gmv) }}</td></tr></tbody>
        </table>
        <p v-else class="text-muted mb-0">No zoned orders in this period.</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('customers')"><h5 class="mb-0">Customers <i :class="open.customers ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.customers">New customers: <strong>{{ d.customers.new }}</strong> · returning: <strong>{{ d.customers.returning }}</strong></BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('drivers')"><h5 class="mb-0">Driver deliveries <i :class="open.drivers ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.drivers">
        <table v-if="d.drivers.length" class="table table-sm mb-0">
          <thead><tr><th>Driver</th><th class="text-end">Deliveries</th><th class="text-end">GMV</th></tr></thead>
          <tbody><tr v-for="r in d.drivers" :key="r.driver_id"><td>{{ r.name }}</td><td class="text-end">{{ r.deliveries }}</td><td class="text-end">{{ money(r.gmv) }}</td></tr></tbody>
        </table>
        <p v-else class="text-muted mb-0">No deliveries in this period.</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('cancels')"><h5 class="mb-0">Cancellation reasons <i :class="open.cancels ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.cancels">
        <ul v-if="d.cancel_reasons.length" class="list-unstyled mb-0">
          <li v-for="r in d.cancel_reasons" :key="r.label + r.tag" class="d-flex justify-content-between py-1"><span>{{ r.label }} <span class="badge bg-light text-body">{{ r.tag }}</span></span><strong>{{ r.count }}</strong></li>
        </ul>
        <p v-else class="text-muted mb-0">No cancellations in this period.</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('returns')"><h5 class="mb-0">Return reasons <i :class="open.returns ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.returns">
        <ul v-if="d.return_reasons.length" class="list-unstyled mb-0">
          <li v-for="r in d.return_reasons" :key="r.reason + r.fault" class="d-flex justify-content-between py-1"><span class="text-capitalize">{{ r.reason }} <span class="badge bg-light text-body">{{ r.fault }}</span></span><strong>{{ r.count }}</strong></li>
        </ul>
        <p v-else class="text-muted mb-0">No returns in this period.</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('speed')"><h5 class="mb-0">Delivery speed <i :class="open.speed ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.speed">
        <table v-if="d.sla.available" class="table table-sm mb-0">
          <thead><tr><th>Step</th><th class="text-end">Average (min)</th><th class="text-end">Slowest 10% (min)</th><th class="text-end">Orders</th></tr></thead>
          <tbody><tr v-for="s in d.sla.steps" :key="s.label"><td>{{ s.label }}</td><td class="text-end">{{ s.avg_mins ?? '–' }}</td><td class="text-end">{{ s.p90_mins ?? '–' }}</td><td class="text-end">{{ s.samples }}</td></tr></tbody>
        </table>
        <p v-else class="text-muted mb-0">{{ d.sla.message }}</p>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader role="button" @click="toggle('catalog')"><h5 class="mb-0">Catalog <i :class="open.catalog ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i></h5></BCardHeader>
      <BCardBody v-if="open.catalog">
        <BRow>
          <BCol md="6">
            <ul class="list-unstyled mb-0">
              <li>Live branches: <strong>{{ d.counts.branches_live }}</strong></li>
              <li>Active products: <strong>{{ d.counts.products_active }}</strong> · hidden: <strong>{{ d.counts.products_hidden }}</strong></li>
              <li>Out-of-stock variants: <strong>{{ d.counts.out_of_stock }}</strong></li>
              <li>Categories: <strong>{{ d.counts.categories }}</strong> · brands: <strong>{{ d.counts.brands }}</strong></li>
            </ul>
          </BCol>
          <BCol md="6">
            <table v-if="d.top_categories.length" class="table table-sm mb-0">
              <tbody><tr v-for="r in d.top_categories" :key="r.name"><td>{{ r.name }}</td><td class="text-end fw-medium">{{ r.products }}</td></tr></tbody>
            </table>
            <p v-else class="text-muted mb-0">No products listed yet.</p>
          </BCol>
        </BRow>
      </BCardBody>
    </BCard>
  </Layout>
</template>
