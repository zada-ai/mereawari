<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Pagination },
  props: {
    app_for: String,
    can: { type: Object, default: () => ({ support: true, finance: true }) },
    minimum: { type: Number, default: 0 },
    hold_days: { type: Number, default: 3 },
  },
  setup(props) {
    const status = ref('pending');
    const payouts = ref([]);
    const balances = ref([]);
    const paginator = ref({});
    const loading = ref(false);

    const money = (v) => Number(v || 0).toFixed(2);
    const errorMessage = (error, fallback) => error.response?.data?.message
      || error.response?.data?.alertMessage
      || (error.response?.data?.errors ? Object.values(error.response.data.errors).flat().join(' ') : null)
      || fallback;
    const demo = () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return true;
      }
      return false;
    };

    const fetchPayouts = async (page = 1) => {
      loading.value = true;
      try {
        const params = { page };
        if (status.value) params.status = status.value;
        const response = await axios.get('/ecommerce/admin/payouts/list', { params });
        payouts.value = response.data.data || [];
        paginator.value = {
          current_page: response.data.current_page,
          last_page: response.data.last_page,
          per_page: response.data.per_page,
          total: response.data.total,
        };
      } finally {
        loading.value = false;
      }
    };
    const fetchBalances = async () => {
      const response = await axios.get('/ecommerce/admin/payouts/balances');
      balances.value = response.data.data || [];
    };
    const reload = () => Promise.all([fetchPayouts(paginator.value.current_page || 1), fetchBalances()]);

    const run = async (request, success) => {
      try {
        const response = await request();
        Swal.fire('Done', typeof success === 'function' ? success(response.data) : success, 'success');
        reload();
      } catch (error) {
        Swal.fire('Error', errorMessage(error, 'That did not work.'), 'error');
      }
    };

    const build = async () => {
      if (demo()) return;
      await run(() => axios.post('/ecommerce/admin/payouts/build'), (d) => `${d.built} payout batch(es) built.`);
    };

    const markPaid = async (row) => {
      if (demo()) return;
      const result = await Swal.fire({
        title: `Mark ${row.payout_no} paid`,
        html: `<p class="small text-start">Confirm you paid <strong>${money(row.amount)}</strong> to ${row.seller}${row.account ? ' (' + row.account + ')' : ''} outside the system. This only records it.</p>
          <input id="swal-ref" class="swal2-input m-0 w-100" placeholder="Bank / UPI reference" />`,
        showCancelButton: true,
        confirmButtonText: 'Mark paid',
        preConfirm: () => {
          const ref = document.getElementById('swal-ref')?.value?.trim();
          if (!ref) {
            Swal.showValidationMessage('The reference is required');
            return false;
          }
          return ref;
        },
      });
      if (!result.isConfirmed || !result.value) return;
      await run(() => axios.post(`/ecommerce/admin/payouts/${row.id}/paid`, { reference: result.value }), 'Marked as paid.');
    };

    const cancelBatch = async (row) => {
      if (demo()) return;
      const result = await Swal.fire({ title: `Cancel ${row.payout_no}?`, text: 'Its earnings become payable again.', icon: 'warning', input: 'text', inputLabel: 'Reason (optional)', showCancelButton: true, confirmButtonText: 'Cancel batch' });
      if (!result.isConfirmed) return;
      await run(() => axios.post(`/ecommerce/admin/payouts/${row.id}/cancel`, { notes: result.value || null }), 'Batch cancelled.');
    };

    const withhold = async (row) => {
      if (demo()) return;
      const result = await Swal.fire({ title: `Withhold ${row.name}'s payouts`, input: 'text', inputLabel: 'Reason', showCancelButton: true, confirmButtonText: 'Withhold', inputValidator: (v) => (!v || v.trim().length < 3 ? 'A reason is required' : null) });
      if (!result.isConfirmed) return;
      await run(() => axios.post(`/ecommerce/admin/payouts/sellers/${row.id}/withhold`, { reason: result.value }), 'Payouts are withheld.');
    };
    const resume = async (row) => {
      if (demo()) return;
      await run(() => axios.post(`/ecommerce/admin/payouts/sellers/${row.id}/resume`, {}), 'Payouts resumed.');
    };

    const adjust = async (row) => {
      if (demo()) return;
      const result = await Swal.fire({
        title: `Adjust ${row.name}'s balance`,
        html: `<p class="small text-start">Positive adds to what the seller is owed, negative takes away.</p>
          <input id="swal-amt" type="number" step="0.01" class="swal2-input m-0 mb-2 w-100" placeholder="Amount, e.g. -25.00" />
          <input id="swal-note" class="swal2-input m-0 w-100" placeholder="Reason" />`,
        showCancelButton: true,
        confirmButtonText: 'Post adjustment',
        preConfirm: () => {
          const amount = parseFloat(document.getElementById('swal-amt')?.value);
          const note = document.getElementById('swal-note')?.value?.trim();
          if (!amount || !note || note.length < 3) {
            Swal.showValidationMessage('Enter a non-zero amount and a reason');
            return false;
          }
          return { amount, note, key: `${Date.now()}` };
        },
      });
      if (!result.isConfirmed || !result.value) return;
      await run(() => axios.post(`/ecommerce/admin/payouts/sellers/${row.id}/adjust`, result.value), 'Adjustment posted.');
    };

    onMounted(() => { fetchPayouts(); fetchBalances(); });

    return { status, payouts, balances, paginator, loading, money, fetchPayouts, build, markPaid, cancelBatch, withhold, resume, adjust };
  },
};
</script>

<template>
  <Layout>
    <Head title="Seller payouts" />
    <PageHeader title="Seller payouts" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />

    <div class="alert alert-info small mb-3">
      A delivered order is payable {{ hold_days }} day(s) after delivery, unless it has an open return or is withheld. Returns
      refunded later come off the seller's next payout. Batches below {{ money(minimum) }} wait. This page moves no money:
      pay the seller in your bank or UPI, then record it with <strong>Mark paid</strong>.
    </div>

    <div class="card mb-3">
      <div class="card-header d-flex align-items-center justify-content-between">
        <h5 class="mb-0">What sellers are owed</h5>
        <button v-if="can.finance" type="button" class="btn btn-primary btn-sm" @click="build">Build payout batches now</button>
      </div>
      <div class="card-body">
        <div v-if="!balances.length" class="text-muted text-center py-3">No seller earnings yet.</div>
        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle table-sm">
            <thead class="table-light">
              <tr><th>Seller</th><th>Payable now</th><th>In hold</th><th>Held back</th><th>Balance</th><th>Paid out</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <tr v-for="b in balances" :key="b.id">
                <td class="fw-medium">
                  {{ b.name }}
                  <div v-if="b.withheld" class="small text-danger">withheld: {{ b.withheld_reason }}</div>
                </td>
                <td :class="{ 'text-danger': b.available < 0 }"><strong>{{ money(b.available) }}</strong></td>
                <td>{{ money(b.pending) }}</td>
                <td>{{ money(b.held) }}</td>
                <td>{{ money(b.balance) }}</td>
                <td>{{ money(b.paid_out) }}</td>
                <td>
                  <template v-if="can.finance"><button v-if="!b.withheld" type="button" class="btn btn-outline-danger btn-sm me-1" @click="withhold(b)">Withhold</button>
                  <button v-else type="button" class="btn btn-outline-success btn-sm me-1" @click="resume(b)">Resume</button>
                  <button type="button" class="btn btn-outline-secondary btn-sm" @click="adjust(b)">Adjust</button></template>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header d-flex align-items-center justify-content-between">
        <h5 class="mb-0">Payout batches</h5>
        <select v-model="status" class="form-select form-select-sm w-auto" @change="fetchPayouts(1)">
          <option value="pending">Waiting to be paid</option>
          <option value="paid">Paid</option>
          <option value="cancelled">Cancelled</option>
          <option value="">All</option>
        </select>
      </div>
      <div class="card-body">
        <div v-if="loading" class="text-muted py-4 text-center">Loading&hellip;</div>
        <div v-else-if="!payouts.length" class="text-muted py-4 text-center">No payout batches.</div>
        <div v-else class="table-responsive">
          <table class="table table-bordered align-middle table-sm">
            <thead class="table-light">
              <tr><th>Batch</th><th>Seller</th><th>Pay to</th><th>Amount</th><th>Status</th><th>Actions</th></tr>
            </thead>
            <tbody>
              <tr v-for="p in payouts" :key="p.id">
                <td class="fw-medium">{{ p.payout_no }}<div class="small text-muted">{{ p.created_at }} &middot; {{ p.entry_count }} line(s)</div></td>
                <td>{{ p.seller }}</td>
                <td><small>{{ p.account || '—' }}</small></td>
                <td><strong>{{ money(p.amount) }}</strong></td>
                <td>
                  <span class="badge" :class="{ 'bg-warning-subtle text-warning': p.status === 'pending', 'bg-success-subtle text-success': p.status === 'paid', 'bg-secondary-subtle text-secondary': p.status === 'cancelled' }">{{ p.status }}</span>
                  <div v-if="p.reference_no" class="small text-muted">Ref: {{ p.reference_no }}</div>
                </td>
                <td>
                  <template v-if="can.finance && p.status === 'pending'">
                    <button type="button" class="btn btn-success btn-sm me-1" @click="markPaid(p)">Mark paid</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" @click="cancelBatch(p)">Cancel</button>
                  </template>
                  <span v-else class="text-muted">—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <Pagination v-if="paginator.last_page > 1" :paginator="paginator" @page-changed="fetchPayouts" />
      </div>
    </div>
  </Layout>
</template>
