<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import { onMounted, onUnmounted, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpSpinner from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';
import SpBadge from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpAlert from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

export default {
  components: { EcommerceStorePortalLayout, SpListPageTemplate, SpSpinner, SpEmptyState, SpBadge, SpCard, SpAlert },
  props: { storePortal: Object, app_for: String },
  setup() {
    const data = ref(null);
    const payouts = ref([]);
    const loading = ref(true);

    const load = async () => {
      loading.value = true;
      try {
        const [e, p] = await Promise.all([axios.get('/ecommerce/store/data/earnings'), axios.get('/ecommerce/store/data/payouts')]);
        data.value = e.data.data;
        payouts.value = p.data.data;
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to load earnings.', 'error');
      } finally {
        loading.value = false;
      }
    };
    onMounted(() => {
      load();
      window.addEventListener('ecommerce-store-branch-changed', load);
    });
    onUnmounted(() => window.removeEventListener('ecommerce-store-branch-changed', load));

    const money = (n) => Number(n || 0).toFixed(2);
    const variant = (s) => ({ payable: 'success', pending: 'warning', in_payout: 'info', paid: 'neutral' }[s] || 'neutral');
    return { data, payouts, loading, money, variant };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Earnings" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Earnings" subtitle="What you have earned, what is on hold and what was paid out">
      <SpSpinner v-if="loading" large />
      <template v-else-if="data">
        <SpAlert v-if="data.withheld" variant="warning" title="Payouts paused">Payouts for this branch are on hold. Contact support.</SpAlert>
        <SpAlert v-else-if="!data.has_payout_account" variant="info" title="Add a payout account">Add your bank details under Payout so we can pay you.</SpAlert>

        <div class="row g-2 my-2">
          <div class="col-6 col-md-3" v-for="(label, key) in { available: 'Ready to pay', pending: 'On hold', held: 'Held back', paid_out: 'Paid out' }" :key="key">
            <SpCard><div class="sp-caption">{{ label }}</div><div class="fs-4 fw-semibold" :data-summary="key">{{ money(data.summary[key]) }}</div></SpCard>
          </div>
        </div>
        <div class="sp-caption mb-3">Sales are released {{ data.hold_days }} days after delivery. Payouts run weekly once you have at least {{ money(data.minimum_payout) }} ready.</div>

        <div class="d-flex justify-content-between align-items-center mb-2">
          <h6 class="mb-0">Recent activity</h6>
          <a class="sp-btn sp-btn--secondary sp-btn--sm" href="/ecommerce/store/data/earnings/export" data-action="statement">Download statement (CSV)</a>
        </div>
        <SpEmptyState v-if="!data.entries.length" icon="ri-wallet-3-line" title="No earnings yet" description="Delivered sales appear here." />
        <div v-else class="vstack gap-2 mb-4">
          <SpCard v-for="e in data.entries" :key="e.id">
            <div class="d-flex justify-content-between align-items-center gap-2">
              <div><div class="fw-semibold">{{ e.note || e.type }}</div><div class="sp-caption">{{ new Date(e.created_at).toLocaleDateString() }}</div></div>
              <div class="text-end"><div :class="e.amount < 0 ? 'text-danger' : ''">{{ money(e.amount) }}</div><SpBadge :variant="variant(e.status)">{{ e.status.replace('_', ' ') }}</SpBadge></div>
            </div>
          </SpCard>
        </div>

        <h6>Payouts</h6>
        <SpEmptyState v-if="!payouts.length" icon="ri-bank-line" title="No payouts yet" description="Your payouts are listed here." />
        <div v-else class="vstack gap-2">
          <SpCard v-for="p in payouts" :key="p.id">
            <div class="d-flex justify-content-between"><div class="fw-semibold">{{ p.payout_no }}<span v-if="p.reference_no" class="sp-caption"> · ref {{ p.reference_no }}</span></div><div>{{ money(p.amount) }} <SpBadge>{{ p.status }}</SpBadge></div></div>
          </SpCard>
        </div>
      </template>
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
