<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import { useSellerList } from '../../composables/useSellerList.js';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpSpinner from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';
import SpBadge from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

const TABS = [
  { key: 'action', label: 'Needs you' },
  { key: 'in_transit', label: 'On the way' },
  { key: 'history', label: 'History' },
];

export default {
  components: { EcommerceStorePortalLayout, SpListPageTemplate, SpSpinner, SpEmptyState, SpBadge, SpCard },
  props: { storePortal: Object, app_for: String },
  setup() {
    const list = useSellerList('/ecommerce/store/data/returns', 'action');
    const base = '/ecommerce/store/data/returns';
    const money = (n) => Number(n || 0).toFixed(2);

    const accept = async (r) => {
      const result = await Swal.fire({
        title: 'Parcel received',
        text: 'Can the goods go back on sale?',
        icon: 'question',
        showDenyButton: true,
        showCancelButton: true,
        confirmButtonText: 'Yes, resellable',
        denyButtonText: 'No, not resellable',
      });
      if (result.isDismissed) return;
      await list.act(r.id, `${base}/${r.id}/accept`, { resellable: result.isConfirmed });
    };

    return {
      ...list,
      TABS,
      money,
      approve: (r) => list.act(r.id, `${base}/${r.id}/approve`),
      reject: (r) => list.actWithText(r.id, `${base}/${r.id}/reject`, 'reason', 'Why are you refusing this return?'),
      accept,
      problem: (r) => list.actWithText(r.id, `${base}/${r.id}/problem`, 'note', 'What is wrong with the parcel? Support will review it.'),
    };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Returns" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Returns" subtitle="Answer change-of-mind requests and check parcels that came back">
      <div class="d-flex gap-2 mb-3 flex-wrap">
        <button
          v-for="t in TABS" :key="t.key" type="button" :data-tab="t.key"
          class="sp-btn sp-btn--sm" :class="tab === t.key ? 'sp-btn--primary' : 'sp-btn--secondary'"
          @click="setTab(t.key)"
        >{{ t.label }} <span v-if="meta.counts && meta.counts[t.key] !== undefined">({{ meta.counts[t.key] }})</span></button>
      </div>

      <SpSpinner v-if="loading" large />
      <SpEmptyState v-else-if="!items.length" icon="ri-arrow-go-back-line" title="No returns here" description="Return requests show up here." />

      <div v-else class="vstack gap-2">
        <SpCard v-for="r in items" :key="r.id">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
              <div class="sp-section-title">{{ r.return_no }} <span class="sp-caption">for {{ r.sub_order_no }}</span></div>
              <div class="sp-caption">{{ r.customer_name }} · {{ r.reason_code.replace(/_/g, ' ') }}<span v-if="r.answer_by"> · answer by {{ new Date(r.answer_by).toLocaleString() }}</span></div>
            </div>
            <SpBadge>{{ r.status_label }}</SpBadge>
          </div>
          <ul class="list-unstyled my-2 mb-0">
            <li v-for="i in r.items" :key="i.item_id">{{ i.quantity }} × {{ i.name }}<span v-if="i.label"> ({{ i.label }})</span></li>
          </ul>
          <div v-if="r.reason_note" class="sp-caption">“{{ r.reason_note }}”</div>
          <div v-if="r.photos && r.photos.length" class="d-flex gap-2 my-2">
            <a v-for="p in r.photos" :key="p" :href="p" target="_blank" rel="noopener"><img :src="p" alt="" style="width: 56px; height: 56px; object-fit: cover; border-radius: 8px" /></a>
          </div>
          <div v-if="r.receive_code" class="sp-caption">Give this code to the courier: <strong>{{ r.receive_code }}</strong></div>
          <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2">
            <div class="sp-caption">Refund to customer {{ money(r.refund_amount) }} · taken from you {{ money(r.seller_debit) }}</div>
            <div class="d-flex gap-2">
              <button v-if="r.can_approve" type="button" class="sp-btn sp-btn--primary sp-btn--sm" :disabled="busyId === r.id" data-action="approve" @click="approve(r)">Approve</button>
              <button v-if="r.can_reject" type="button" class="sp-btn sp-btn--danger sp-btn--sm" :disabled="busyId === r.id" data-action="reject" @click="reject(r)">Refuse</button>
              <button v-if="r.can_accept" type="button" class="sp-btn sp-btn--primary sp-btn--sm" :disabled="busyId === r.id" data-action="accept" @click="accept(r)">Accept parcel</button>
              <button v-if="r.can_report_problem" type="button" class="sp-btn sp-btn--danger sp-btn--sm" :disabled="busyId === r.id" data-action="problem" @click="problem(r)">Report a problem</button>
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
