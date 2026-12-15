<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import PharmacyPayoutHelp from '../../../Components/PharmacyPayoutHelp.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref, onMounted, watch } from 'vue';
import axios from 'axios';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpStatCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpStatCard.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpSpinner from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';

const periods = [
  { key: 'today', label: 'Today' },
  { key: '7d', label: 'Last 7 days' },
  { key: '30d', label: 'Last 30 days' },
  { key: 'custom', label: 'Custom range' },
];

const PAYMENT_LABELS = {
  cash: 'Cash / COD',
  wallet: 'Wallet',
  online: 'Online (Card / UPI)',
};

export default {
  components: {
    PharmacyStorePortalLayout, Head, Link, PharmacyPayoutHelp,
    SpListPageTemplate, SpStatCard, SpCard, SpAlert, SpButton, SpSpinner, SpBadge,
  },
  props: { storePortal: Object, app_for: String, payoutSummary: Object },
  setup(props) {
    const period = ref('today');
    const dateFrom = ref('');
    const dateTo = ref('');
    const loading = ref(false);
    const stats = ref(null);
    const topItems = ref([]);
    const payout = ref({ ...(props.payoutSummary || {}) });
    const payoutHistory = ref([]);
    const earningsOrders = ref([]);

    const load = async () => {
      loading.value = true;
      try {
        const params = { period: period.value };
        if (period.value === 'custom') {
          params.date_from = dateFrom.value;
          params.date_to = dateTo.value;
        }
        const [dataRes, historyRes, breakdownRes] = await Promise.all([
          axios.get('/pharmacy-delivery/store/reports/data', { params }),
          axios.get('/pharmacy-delivery/store/reports/payout-history'),
          axios.get('/pharmacy-delivery/store/reports/earnings-breakdown'),
        ]);
        stats.value = dataRes.data.stats;
        topItems.value = dataRes.data.top_items || [];
        payout.value = dataRes.data.payout || payout.value;
        payoutHistory.value = historyRes.data.results || [];
        earningsOrders.value = breakdownRes.data.orders || [];
      } finally {
        loading.value = false;
      }
    };

    watch(period, () => {
      if (period.value !== 'custom') load();
    });

    onMounted(load);

    const money = (v) => `₹${Number(v || 0).toFixed(0)}`;
    const moneyExact = (v) => `₹${Number(v || 0).toFixed(2)}`;
    const paymentLabel = (method) => {
      const key = method?.value || method;
      return PAYMENT_LABELS[key] || 'Other';
    };
    const scheduleLabel = (s) => ({ daily: 'Daily', weekly: 'Weekly', manual: 'Manual (admin triggered)' }[s] || s);

    return {
      periods, period, dateFrom, dateTo, loading, stats, topItems, payout, payoutHistory, earningsOrders,
      load, money, moneyExact, paymentLabel, scheduleLabel,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Reports & Earnings" :storePortal="storePortal" :app_for="app_for">
    <Head title="Reports" />
    <SpListPageTemplate title="Sales reports & payouts" subtitle="Net pharmacy earnings for this branch">
      <template #actions>
        <Link href="/pharmacy-delivery/store/dashboard" class="sp-btn sp-btn--secondary sp-btn--sm">Back to dashboard</Link>
      </template>

      <PharmacyPayoutHelp context="storeReports" />

      <SpAlert v-if="payout.amount_until_minimum > 0" variant="info" class="mb-3">
        ₹{{ Number(payout.amount_until_minimum).toFixed(0) }} more until minimum payout (₹{{ Number(payout.minimum_payout_amount || 0).toFixed(0) }}).
        Schedule: {{ scheduleLabel(payout.payout_schedule) }}.
      </SpAlert>
      <SpAlert v-if="!payout.has_payout_account" variant="warning" title="Payout account missing" class="mb-3">
        Add your branch payout details on the <Link href="/pharmacy-delivery/store/payout">Payout</Link> page to receive payouts.
      </SpAlert>

      <div class="sp-stat-grid sp-stat-grid--3 mb-4">
        <SpStatCard label="Pending payout" :value="money(payout.pending_amount)" icon="ri-time-line">
          <small class="sp-caption">{{ payout.pending_count || 0 }} orders</small>
        </SpStatCard>
        <SpStatCard label="Paid out" :value="money(payout.paid_amount)" icon="ri-check-double-line">
          <small class="sp-caption">{{ payout.paid_count || 0 }} orders</small>
        </SpStatCard>
        <SpStatCard label="Total net earnings" :value="money(payout.total_earnings)" icon="ri-money-rupee-circle-line">
          <small class="sp-caption">After commission &amp; discounts</small>
        </SpStatCard>
      </div>

      <SpCard class="mb-4">
        <template #header>
          <div class="sp-section-title">Payout history</div>
        </template>
        <div class="sp-table-wrap">
          <div class="sp-table-desktop table-responsive">
            <table class="sp-table">
              <thead><tr><th>Date</th><th>Amount</th><th>Orders</th><th>Status</th><th>Reference</th></tr></thead>
              <tbody>
                <tr v-for="row in payoutHistory" :key="row.id">
                  <td>{{ row.scheduled_at ? new Date(row.scheduled_at).toLocaleDateString() : '—' }}</td>
                  <td>{{ moneyExact(row.amount) }}</td>
                  <td>{{ row.order_count }}</td>
                  <td><SpBadge variant="neutral" class="text-capitalize">{{ row.status }}</SpBadge></td>
                  <td>{{ row.reference_no || '—' }}</td>
                </tr>
                <tr v-if="!payoutHistory.length"><td colspan="5" class="sp-caption">No payout batches yet.</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </SpCard>

      <SpCard class="mb-4">
        <template #header>
          <div class="sp-section-title">Recent order earnings breakdown</div>
        </template>
        <div class="sp-table-wrap">
          <div class="sp-table-desktop table-responsive">
            <table class="sp-table">
              <thead>
                <tr><th>Order</th><th>Payment</th><th>Gross</th><th>Commission</th><th>Promo</th><th>Net</th><th>Paid out</th></tr>
              </thead>
              <tbody>
                <tr v-for="row in earningsOrders" :key="row.id">
                  <td>#{{ row.order_no }}</td>
                  <td>{{ paymentLabel(row.payment_method) }}</td>
                  <td>{{ moneyExact(row.store_price) }}</td>
                  <td>{{ moneyExact(row.admin_commission_amount) }}</td>
                  <td>{{ moneyExact(row.promo_discount_amount) }}</td>
                  <td>{{ moneyExact(row.store_net_amount) }}</td>
                  <td>{{ row.is_payout ? 'Yes' : 'Pending' }}</td>
                </tr>
                <tr v-if="!earningsOrders.length"><td colspan="7" class="sp-caption">Complete orders will appear here after delivery.</td></tr>
              </tbody>
            </table>
          </div>
        </div>
      </SpCard>

      <SpCard>
        <template #header>
          <div class="d-flex flex-wrap gap-2 align-items-end">
            <SpButton
              v-for="p in periods"
              :key="p.key"
              size="sm"
              :variant="period === p.key ? 'primary' : 'secondary'"
              @click="period = p.key"
            >
              {{ p.label }}
            </SpButton>
            <template v-if="period === 'custom'">
              <input v-model="dateFrom" type="date" class="sp-input sp-input--sm" style="width: auto" />
              <input v-model="dateTo" type="date" class="sp-input sp-input--sm" style="width: auto" />
              <SpButton variant="primary" size="sm" @click="load">Apply</SpButton>
            </template>
          </div>
        </template>

        <SpSpinner v-if="loading" />
        <template v-else-if="stats">
          <div class="sp-stat-grid sp-stat-grid--4 mb-4">
            <SpStatCard label="Gross revenue" :value="money(stats.revenue)" icon="ri-money-rupee-circle-line" />
            <SpStatCard label="Orders" :value="stats.total_orders" icon="ri-shopping-bag-3-line" />
            <SpStatCard label="Avg order value" :value="money(stats.avg_order_value)" icon="ri-bar-chart-line" />
            <SpStatCard label="Cancellation rate" :value="`${stats.cancellation_rate}%`" icon="ri-close-circle-line" />
          </div>

          <div class="row g-3">
            <div class="col-lg-6">
              <div class="sp-section-title mb-2">Daily trend</div>
              <div class="sp-table-wrap">
                <div class="sp-table-desktop table-responsive">
                  <table class="sp-table sp-table--sm">
                    <thead><tr><th>Date</th><th>Orders</th><th>Revenue</th></tr></thead>
                    <tbody>
                      <tr v-for="row in stats.daily_trend" :key="row.day">
                        <td>{{ row.day }}</td><td>{{ row.orders_count }}</td><td>{{ money(row.revenue) }}</td>
                      </tr>
                      <tr v-if="!stats.daily_trend?.length"><td colspan="3" class="sp-caption">No data</td></tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
            <div class="col-lg-6">
              <div class="sp-section-title mb-2">Top selling products</div>
              <div class="sp-table-wrap">
                <div class="sp-table-desktop table-responsive">
                  <table class="sp-table sp-table--sm">
                    <thead><tr><th>Product</th><th>Qty</th><th>Revenue</th></tr></thead>
                    <tbody>
                      <tr v-for="item in topItems" :key="item.name">
                        <td>{{ item.name }}</td><td>{{ item.quantity }}</td><td>{{ money(item.revenue) }}</td>
                      </tr>
                      <tr v-if="!topItems.length"><td colspan="3" class="sp-caption">No products sold in this period</td></tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </template>
      </SpCard>
    </SpListPageTemplate>
  </PharmacyStorePortalLayout>
</template>
