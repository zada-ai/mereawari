<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref } from 'vue';
import axios from 'axios';
import { errorText } from '../../../composables/courierStatus';

const REASON_LABELS = {
  damaged: 'Parcel damaged',
  not_received: 'Parcel not received',
  wrong_charge: 'Charged the wrong amount',
  driver_conduct: 'Driver conduct',
  other: 'Something else',
};

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    disputes: { type: Object, required: true },
    status: { type: String, default: 'open' },
    counts: { type: Object, default: () => ({}) },
    can_charge_driver: { type: Boolean, default: false },
  },
  setup(props) {
    // The decision being typed, per report.
    const drafts = ref({});
    const busy = ref(null);
    const error = ref('');

    const draft = (d) => {
      if (!drafts.value[d.id]) {
        drafts.value[d.id] = { amount: d.max_refund, charge_driver: false, admin_note: '' };
      }
      return drafts.value[d.id];
    };
    const open = (s) => router.get('/courier/admin/disputes', { status: s }, { preserveState: false });
    const page = (n) => router.get('/courier/admin/disputes', { status: props.status, page: n }, { preserveState: true });

    const send = async (d, kind) => {
      error.value = '';
      busy.value = d.id;
      try {
        const f = draft(d);
        await axios.post(`/courier/admin/disputes/${d.id}/${kind}`, kind === 'approve'
          ? { amount: f.amount, charge_driver: f.charge_driver, admin_note: f.admin_note || null }
          : { admin_note: f.admin_note });
        router.reload({ preserveScroll: true });
      } catch (e) {
        error.value = errorText(e);
      } finally {
        busy.value = null;
      }
    };

    return { drafts, draft, busy, error, open, page, send, reasonLabel: (c) => REASON_LABELS[c] || c };
  },
};
</script>

<template>
  <Layout>
    <Head title="Courier Problem Reports" />
    <PageHeader title="Problem reports" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div class="btn-group mb-3">
      <button v-for="s in ['open', 'approved', 'rejected']" :key="s" class="btn text-capitalize" :class="status === s ? 'btn-primary' : 'btn-light'" @click="open(s)">
        {{ s === 'rejected' ? 'Declined' : s }} <span class="badge bg-light text-dark ms-1">{{ counts[s] || 0 }}</span>
      </button>
    </div>
    <div v-if="error" class="alert alert-danger py-2">{{ error }}</div>

    <div v-if="!disputes.data.length" class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">No reports here.</div></div>

    <div v-for="d in disputes.data" :key="d.id" class="card border-0 shadow-sm mb-3">
      <div class="card-body">
        <div class="d-flex flex-wrap justify-content-between gap-2">
          <div>
            <Link :href="`/courier/admin/orders/view/${d.order_id}`" class="fw-semibold">{{ d.order_no }}</Link>
            <span class="badge bg-warning text-dark ms-2">{{ reasonLabel(d.reason_code) }}</span>
            <div class="small text-muted">
              {{ d.customer?.name }} <span v-if="d.customer?.mobile">· {{ d.customer.mobile }}</span>
              · Driver: {{ d.driver ? d.driver.name : '—' }} · {{ d.at }}
            </div>
          </div>
          <div class="text-end small text-muted">Job total {{ d.order_total }} · <span class="text-capitalize">{{ d.payment_method }}</span></div>
        </div>

        <p v-if="d.note" class="mt-2 mb-2">“{{ d.note }}”</p>
        <div v-if="d.photos.length" class="d-flex flex-wrap gap-2 mb-2">
          <a v-for="(p, i) in d.photos" :key="i" :href="p" target="_blank" rel="noopener"><img :src="p" alt="Evidence" style="height: 90px; width: 90px; object-fit: cover" class="rounded border" /></a>
        </div>

        <div v-if="d.status === 'open'" class="border-top pt-3 mt-2">
          <div class="row g-2 align-items-end">
            <div class="col-md-3">
              <label class="form-label small mb-1">Refund to wallet (max {{ d.max_refund }})</label>
              <input v-model.number="draft(d).amount" type="number" min="0" step="0.01" :max="d.max_refund" class="form-control" />
            </div>
            <div class="col-md-6">
              <label class="form-label small mb-1">Note to the customer (required to decline)</label>
              <input v-model="draft(d).admin_note" class="form-control" maxlength="500" />
            </div>
            <div class="col-md-3 d-flex gap-2">
              <button class="btn btn-success" :disabled="busy === d.id" @click="send(d, 'approve')">Refund</button>
              <button class="btn btn-outline-danger" :disabled="busy === d.id" @click="send(d, 'reject')">Decline</button>
            </div>
          </div>
          <div v-if="can_charge_driver && d.driver" class="form-check mt-2">
            <input :id="`cd-${d.id}`" v-model="draft(d).charge_driver" type="checkbox" class="form-check-input" />
            <label :for="`cd-${d.id}`" class="form-check-label small">Charge this refund to {{ d.driver.name }}'s wallet (otherwise the platform bears it)</label>
          </div>
        </div>
        <div v-else class="border-top pt-2 mt-2 small">
          <span v-if="d.status === 'approved'" class="text-success fw-semibold">Refunded {{ d.resolution_amount }}</span>
          <span v-else class="text-danger fw-semibold">Declined</span>
          <span v-if="d.driver_charged" class="badge bg-secondary ms-2">charged to driver</span>
          <span class="text-muted"> · {{ d.resolved_at }}</span>
          <div v-if="d.admin_note" class="text-muted">“{{ d.admin_note }}”</div>
        </div>
      </div>
    </div>

    <div v-if="disputes.last_page > 1" class="d-flex gap-2 justify-content-end">
      <button class="btn btn-light btn-sm" :disabled="disputes.current_page <= 1" @click="page(disputes.current_page - 1)">Previous</button>
      <span class="small align-self-center">{{ disputes.current_page }} / {{ disputes.last_page }}</span>
      <button class="btn btn-light btn-sm" :disabled="disputes.current_page >= disputes.last_page" @click="page(disputes.current_page + 1)">Next</button>
    </div>
  </Layout>
</template>
