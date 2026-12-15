<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    app_for: String,
    sub_order_id: Number,
    can: { type: Object, default: () => ({ support: true, finance: true }) },
  },
  setup(props) {
    const d = ref(null);
    const loading = ref(true);

    const load = async () => {
      loading.value = true;
      try {
        d.value = (await axios.get(`/ecommerce/admin/orders/${props.sub_order_id}/detail`)).data.data;
      } finally {
        loading.value = false;
      }
    };
    const money = (v) => Number(v || 0).toFixed(2);
    const label = (v) => (v || '').replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase());
    const errorMessage = (error, fallback) => error.response?.data?.message
      || error.response?.data?.alertMessage
      || (error.response?.data?.errors ? Object.values(error.response.data.errors).flat().join(' ') : null)
      || fallback;

    const act = async (title, text, url, extra = {}) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const result = await Swal.fire({
        title, text, icon: 'warning', showCancelButton: true, confirmButtonText: title,
        ...(extra.askReason ? {
          input: 'text',
          inputLabel: 'Reason (kept in the history)',
          preConfirm: (v) => {
            if (!v || v.trim().length < 3) {
              Swal.showValidationMessage('A reason is required');
              return false;
            }
            return v.trim();
          },
        } : {}),
      });
      if (!result.isConfirmed) return;
      try {
        await axios.post(url, extra.askReason ? { reason: result.value } : {});
        Swal.fire('Done', 'Saved.', 'success');
        load();
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'That did not work.'), 'error');
      }
    };

    const base = `/ecommerce/admin/orders/${props.sub_order_id}`;
    const cancel = () => act('Cancel order', 'The courier job is withdrawn, stock goes back and the customer is refunded in full.', `${base}/cancel`, { askReason: true });
    const retry = () => act('Offer to couriers again', 'A new job is created at the same delivery price.', `${base}/retry-courier`);
    const markLost = () => act('Mark parcel lost', 'The customer is refunded in full, nothing is sent back and the seller is not credited. Use Seller payouts > Adjust if the seller should be compensated.', `${base}/mark-lost`, { askReason: true });

    onMounted(load);

    return { d, loading, money, label, cancel, retry, markLost };
  },
};
</script>

<template>
  <Layout>
    <Head title="Marketplace order" />
    <PageHeader :title="d ? d.sub_order_no : 'Order'" pageTitle="Marketplace orders" pageLink="/ecommerce/admin/orders" />

    <div v-if="loading && !d" class="text-muted py-4 text-center">Loading&hellip;</div>
    <template v-else-if="d">
      <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="badge bg-primary-subtle text-primary fs-6">{{ d.status_label }}</span>
        <span class="text-muted">Order {{ d.order_no }} &middot; placed {{ d.placed_at }}</span>
        <div class="ms-auto d-flex gap-2">
          <template v-if="d.status === 'delivered'">
            <a :href="`/ecommerce/admin/orders/${sub_order_id}/invoice`" target="_blank" class="btn btn-outline-primary btn-sm">Customer invoice</a>
            <a :href="`/ecommerce/admin/orders/${sub_order_id}/invoice?type=seller`" target="_blank" class="btn btn-outline-secondary btn-sm">Seller copy</a>
          </template>
        </div>
        <div class="d-flex gap-2" v-if="can.support">
          <button v-if="d.can_retry" class="btn btn-warning btn-sm" @click="retry">Offer again</button>
          <button v-if="d.can_mark_lost" class="btn btn-outline-danger btn-sm" @click="markLost">Mark lost</button>
          <button v-if="d.can_cancel" class="btn btn-outline-danger btn-sm" @click="cancel">Cancel order</button>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-lg-6">
          <div class="card h-100"><div class="card-header"><h6 class="mb-0">People</h6></div><div class="card-body small">
            <div><strong>Seller</strong> {{ d.seller.name }}</div>
            <div class="mt-2"><strong>Customer</strong> {{ d.customer.name }} <span class="text-muted">({{ d.customer.account }})</span></div>
            <div>{{ d.customer.mobile }}</div>
            <div class="text-muted">{{ d.customer.address }}</div>
            <div class="mt-2"><strong>Payment</strong> {{ label(d.payment.method) }} &middot; {{ d.payment.is_paid ? 'paid' : 'not paid' }}</div>
          </div></div>
        </div>
        <div class="col-lg-6">
          <div class="card h-100"><div class="card-header"><h6 class="mb-0">Money</h6></div><div class="card-body small">
            <table class="table table-sm mb-0"><tbody>
              <tr><td>Items</td><td class="text-end">{{ money(d.money.items) }}</td></tr>
              <tr><td>Delivery</td><td class="text-end">{{ money(d.money.shipping) }}</td></tr>
              <tr><td>Handling</td><td class="text-end">{{ money(d.money.handling) }}</td></tr>
              <tr v-if="d.money.discount > 0"><td>Promo discount <span class="text-muted">({{ d.money.promo_code }})</span></td><td class="text-end">&minus;{{ money(d.money.discount) }}</td></tr>
              <tr v-if="d.money.platform_fee > 0"><td>Convenience fee</td><td class="text-end">{{ money(d.money.platform_fee) }}</td></tr>
              <tr><td>Tax</td><td class="text-end">{{ money(d.money.tax) }}</td></tr>
              <tr class="fw-bold"><td>Total</td><td class="text-end">{{ money(d.money.total) }}</td></tr>
              <tr><td>Commission</td><td class="text-end">{{ money(d.money.commission) }}</td></tr>
              <tr><td>Seller earns</td><td class="text-end">{{ money(d.money.seller_net) }}</td></tr>
              <tr v-if="d.money.cancellation_fee > 0"><td>Cancellation fee kept</td><td class="text-end">{{ money(d.money.cancellation_fee) }}</td></tr>
              <tr><td>Refunded to customer</td><td class="text-end">{{ money(d.money.refunded) }}</td></tr>
              <tr class="text-muted"><td>Courier price / driver pay</td><td class="text-end">{{ money(d.money.courier_price) }} / {{ money(d.money.driver_amount) }}</td></tr>
            </tbody></table>
          </div></div>
        </div>
        <div class="col-lg-6">
          <div class="card h-100"><div class="card-header"><h6 class="mb-0">Items</h6></div><div class="card-body small">
            <div v-for="(i, k) in d.items" :key="k" class="d-flex justify-content-between py-1">
              <span>{{ i.quantity }} &times; {{ i.name }}<span v-if="i.label" class="text-muted"> ({{ i.label }})</span></span><span>{{ money(i.line_total) }}</span>
            </div>
          </div></div>
        </div>
        <div class="col-lg-6">
          <div class="card h-100"><div class="card-header"><h6 class="mb-0">Courier</h6></div><div class="card-body small">
            <div v-if="d.courier.job">Job <strong>{{ d.courier.job.order_no }}</strong> &middot; {{ label(d.courier.job.status) }}</div>
            <div v-else class="text-muted">No courier job yet.</div>
            <div>Driver: {{ d.courier.driver_name || '—' }}</div>
            <div>Pickup code {{ d.courier.pickup_code || '—' }} &middot; Delivery code {{ d.courier.delivery_code || '—' }}</div>
            <div class="text-muted">Handed over {{ d.courier.handed_off_at || '—' }} &middot; picked up {{ d.courier.picked_up_at || '—' }} &middot; delivered {{ d.courier.delivered_at || '—' }}</div>
            <div v-if="d.courier.failure_code" class="text-danger">Failed: {{ label(d.courier.failure_code) }} ({{ d.courier.fault }} fault)</div>
          </div></div>
        </div>
        <div v-if="d.returns.length || d.refund_requests.length" class="col-12">
          <div class="card"><div class="card-header"><h6 class="mb-0">Returns and refunds</h6></div><div class="card-body small">
            <div v-for="r in d.returns" :key="r.id" class="py-1"><strong>{{ r.return_no }}</strong> &middot; {{ r.status }} &middot; {{ label(r.reason) }} &middot; refund {{ money(r.refund) }} <span class="text-muted">({{ r.items.join(', ') }})</span></div>
            <div v-for="(r, k) in d.refund_requests" :key="'f' + k" class="py-1">Card refund {{ money(r.amount) }} &middot; {{ r.status }}<span v-if="r.reference"> &middot; {{ r.reference }}</span></div>
          </div></div>
        </div>
        <div class="col-lg-6">
          <div class="card h-100"><div class="card-header"><h6 class="mb-0">Seller ledger</h6></div><div class="card-body small">
            <div v-if="!d.ledger.length" class="text-muted">Nothing posted yet.</div>
            <div v-for="(e, k) in d.ledger" :key="k" class="d-flex justify-content-between py-1">
              <span>{{ label(e.type) }} <span class="text-muted">{{ e.note }}</span> <span v-if="e.paid" class="badge bg-success-subtle text-success">paid out</span></span>
              <span :class="e.amount < 0 ? 'text-danger' : ''">{{ money(e.amount) }}</span>
            </div>
          </div></div>
        </div>
        <div class="col-lg-6">
          <div class="card h-100"><div class="card-header"><h6 class="mb-0">What admins did</h6></div><div class="card-body small">
            <div v-if="!d.admin_actions.length" class="text-muted">No admin actions.</div>
            <div v-for="a in d.admin_actions" :key="a.id" class="py-1"><strong>{{ label(a.action) }}</strong> by admin #{{ a.admin_id }} <span class="text-muted">{{ a.at }}</span><div v-if="a.note">{{ a.note }}</div></div>
          </div></div>
        </div>
        <div class="col-12">
          <div class="card"><div class="card-header"><h6 class="mb-0">History</h6></div><div class="card-body small">
            <div v-for="(e, k) in d.timeline" :key="k" class="py-1"><span class="text-muted">{{ e.at }}</span> &middot; <strong>{{ label(e.type) }}</strong> <span class="text-muted">by {{ e.actor }}</span><span v-if="e.note"> &middot; {{ e.note }}</span></div>
          </div></div>
        </div>
      </div>
    </template>
  </Layout>
</template>
