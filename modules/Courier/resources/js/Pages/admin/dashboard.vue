<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import axios from 'axios';
import { ORDER_STATUSES, formatMoney, statusBadge } from '../../composables/courierStatus';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: { app_for: String },
  setup() {
    const stats = ref(null);
    const failed = ref(false);
    let timer = null;

    const load = async () => {
      try {
        const { data } = await axios.get('/courier/admin/dashboard/stats');
        stats.value = data;
        failed.value = false;
      } catch (e) {
        failed.value = true;
      }
    };

    onMounted(() => {
      load();
      timer = setInterval(load, 30000);
    });
    onBeforeUnmount(() => clearInterval(timer));

    return { stats, failed, load, ORDER_STATUSES, formatMoney, statusBadge };
  },
};
</script>

<template>
  <Layout>
    <Head title="Courier Dashboard" />
    <PageHeader title="Dashboard" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div v-if="failed" class="alert alert-warning d-flex align-items-center justify-content-between">
      <span>Could not load the latest numbers.</span>
      <button class="btn btn-sm btn-outline-secondary" @click="load">Retry</button>
    </div>

    <div v-if="!stats && !failed" class="text-muted py-5 text-center">Loading…</div>

    <template v-if="stats">
      <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
          <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">Created today</div>
            <div class="fs-3 fw-semibold">{{ stats.created_today }}</div>
          </div></div>
        </div>
        <div class="col-6 col-lg-3">
          <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">Completed today</div>
            <div class="fs-3 fw-semibold">{{ stats.completed_today }}</div>
          </div></div>
        </div>
        <div class="col-6 col-lg-3">
          <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">Revenue today</div>
            <div class="fs-3 fw-semibold">{{ formatMoney(stats.revenue_today) }}</div>
          </div></div>
        </div>
        <div class="col-6 col-lg-3">
          <div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="text-muted small">COD awaiting collection</div>
            <div class="fs-3 fw-semibold">{{ formatMoney(stats.cod_pending) }}</div>
          </div></div>
        </div>
      </div>

      <div v-if="stats.partial_refunds_manual.count > 0" class="alert alert-warning d-flex align-items-center justify-content-between">
        <span><strong>{{ stats.partial_refunds_manual.count }}</strong> walk-in customer refund(s) for undelivered parcels need paying by hand ({{ formatMoney(stats.partial_refunds_manual.amount) }}).</span>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
          <div class="text-muted small">Goods cash waiting to be paid to senders</div>
          <div class="fs-4 fw-semibold">{{ formatMoney(stats.cod_payouts.held) }}</div>
        </div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
          <div class="text-muted small">Needs a manual payout ({{ stats.cod_payouts.manual_count }} walk-in job{{ stats.cod_payouts.manual_count === 1 ? '' : 's' }})</div>
          <div class="fs-4 fw-semibold" :class="stats.cod_payouts.manual > 0 ? 'text-warning' : ''">{{ formatMoney(stats.cod_payouts.manual) }}</div>
        </div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
          <div class="text-muted small">Withheld (disputes)</div>
          <div class="fs-4 fw-semibold" :class="stats.cod_payouts.withheld > 0 ? 'text-danger' : ''">{{ formatMoney(stats.cod_payouts.withheld) }}</div>
        </div></div></div>
      </div>

      <div class="card border-0 shadow-sm">
        <div class="card-header d-flex align-items-center justify-content-between">
          <h5 class="mb-0">Jobs by status</h5>
          <Link href="/courier/admin/orders/create" class="btn btn-primary btn-sm">
            <i class="ri-add-line align-bottom me-1"></i> New job
          </Link>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <div v-for="s in ORDER_STATUSES" :key="s.value" class="col-6 col-md-3">
              <Link :href="`/courier/admin/orders?status=${s.value}`" class="text-decoration-none">
                <div class="border rounded p-3 h-100">
                  <span :class="statusBadge(s.value)">{{ s.label }}</span>
                  <div class="fs-4 fw-semibold text-body mt-2">{{ stats.by_status[s.value] ?? 0 }}</div>
                </div>
              </Link>
            </div>
          </div>
        </div>
      </div>
    </template>
  </Layout>
</template>
