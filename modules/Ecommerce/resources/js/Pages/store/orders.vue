<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import { useSellerList } from '../../composables/useSellerList.js';
import SpListPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpSpinner from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';
import SpBadge from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

const TABS = [
  { key: 'new', label: 'New' },
  { key: 'to_pack', label: 'To pack' },
  { key: 'packed', label: 'Packed' },
  { key: 'history', label: 'History' },
];

export default {
  components: { EcommerceStorePortalLayout, SpListPageTemplate, SpSpinner, SpEmptyState, SpBadge, SpCard },
  props: { storePortal: Object, app_for: String },
  setup() {
    const list = useSellerList('/ecommerce/store/data/orders', 'new');
    const base = '/ecommerce/store/data/orders';
    const money = (n) => Number(n || 0).toFixed(2);
    const variant = (s) => ({ placed: 'warning', seller_confirmed: 'info', packed: 'info', delivered: 'success', cancelled: 'neutral', seller_rejected: 'neutral' }[s] || 'neutral');
    return {
      ...list,
      TABS,
      money,
      variant,
      confirm: (o) => list.act(o.id, `${base}/${o.id}/confirm`),
      pack: (o) => list.act(o.id, `${base}/${o.id}/pack`),
      reject: (o) => list.actWithText(o.id, `${base}/${o.id}/reject`, 'reason', 'Why are you rejecting this order?'),
    };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Orders" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Orders" subtitle="Orders from customers for this branch">
      <div class="d-flex gap-2 mb-3 flex-wrap">
        <button
          v-for="t in TABS" :key="t.key" type="button" :data-tab="t.key"
          class="sp-btn sp-btn--sm" :class="tab === t.key ? 'sp-btn--primary' : 'sp-btn--secondary'"
          @click="setTab(t.key)"
        >{{ t.label }} <span v-if="meta.counts && meta.counts[t.key] !== undefined && t.key !== 'history'">({{ meta.counts[t.key] }})</span></button>
      </div>

      <SpSpinner v-if="loading" large />
      <SpEmptyState v-else-if="!items.length" icon="ri-shopping-bag-3-line" title="Nothing here" description="Orders in this state will show up here." />

      <div v-else class="vstack gap-2">
        <SpCard v-for="o in items" :key="o.id">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
              <div class="sp-section-title">{{ o.sub_order_no }}</div>
              <div class="sp-caption">{{ o.customer_name }} · {{ o.payment_method === 'cod' ? 'Cash on delivery' : 'Paid online' }}<span v-if="o.seller_confirm_by"> · confirm by {{ new Date(o.seller_confirm_by).toLocaleString() }}</span></div>
            </div>
            <SpBadge :variant="variant(o.status)">{{ o.status_label }}</SpBadge>
          </div>
          <ul class="list-unstyled my-2 mb-0">
            <li v-for="i in o.items" :key="i.id">{{ i.quantity }} × {{ i.name }}<span v-if="i.label"> ({{ i.label }})</span> <span class="sp-caption">{{ i.sku }}</span></li>
          </ul>
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2">
            <div class="sp-caption">Total {{ money(o.total) }} · commission {{ money(o.commission_amount) }} · you receive <strong>{{ money(o.seller_net) }}</strong></div>
            <div class="d-flex gap-2">
              <button v-if="o.can_confirm" type="button" class="sp-btn sp-btn--primary sp-btn--sm" :disabled="busyId === o.id" data-action="confirm" @click="confirm(o)">Confirm</button>
              <button v-if="o.can_pack" type="button" class="sp-btn sp-btn--primary sp-btn--sm" :disabled="busyId === o.id" data-action="pack" @click="pack(o)">Mark packed</button>
              <button v-if="o.can_reject" type="button" class="sp-btn sp-btn--danger sp-btn--sm" :disabled="busyId === o.id" data-action="reject" @click="reject(o)">Reject</button>
            </div>
          </div>
        </SpCard>

        <div v-if="meta.last_page > 1" class="d-flex justify-content-center gap-2 mt-2">
          <button type="button" class="sp-btn sp-btn--secondary sp-btn--sm" :disabled="meta.current_page <= 1" @click="load(meta.current_page - 1)">Previous</button>
          <span class="sp-caption align-self-center">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
          <button type="button" class="sp-btn sp-btn--secondary sp-btn--sm" :disabled="meta.current_page >= meta.last_page" @click="load(meta.current_page + 1)">Next</button>
        </div>
      </div>
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
