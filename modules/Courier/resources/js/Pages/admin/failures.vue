<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import { onMounted, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { formatMoney, errorText } from '../../composables/courierStatus';

const WHY = {
  reason_other: 'The failure reason was "other" (or not one the rules cover)',
  unverified_arrival: 'GPS could not confirm the driver was at the stop',
  daily_cap: "The driver had reached the daily call-out fee limit",
  system_cancel: 'Cancelled by the system, which never pays a fee',
  disabled: 'Call-out fees are switched off',
};
const CHECK = { no_location: 'no location sent', mocked: 'fake location reported', inaccurate: 'GPS signal too weak', too_far: 'too far from the stop' };

export default {
  components: { Layout, PageHeader, Head, Pagination },
  props: { app_for: String },
  setup(props) {
    const review = ref('pending');
    const results = ref([]);
    const paginator = ref({});
    const loadError = ref('');
    const isDemo = props.app_for === 'demo';

    const fetchDatas = async (page = 1) => {
      try {
        const response = await axios.get('/courier/admin/failures/list', { params: { page, review: review.value } });
        results.value = response.data.results;
        paginator.value = response.data.paginator;
        loadError.value = '';
      } catch (e) {
        loadError.value = 'Could not load failed jobs.';
      }
    };

    const post = async (url, body) => {
      if (isDemo) { Swal.fire('Error', 'You are not authorised', 'error'); return; }
      try {
        const res = await axios.post(url, body);
        Swal.fire('Done', res.data.message, 'success');
        fetchDatas(1);
      } catch (e) {
        Swal.fire('Not done', errorText(e), 'error');
      }
    };

    const approve = async (row) => {
      const { value } = await Swal.fire({
        title: `Pay call-out fee for ${row.order_no}`,
        html: `<p class="small text-muted">Up to ${formatMoney(row.driver_amount)} (the driver's normal pay).</p>
          <input id="amt" type="number" step="0.01" min="0.01" max="${row.driver_amount}" class="swal2-input" value="${row.suggested_fee}" placeholder="Amount">
          <input id="note" class="swal2-input" maxlength="255" placeholder="Why (required)">`,
        showCancelButton: true,
        confirmButtonText: 'Pay driver',
        preConfirm: () => {
          const amount = parseFloat(document.getElementById('amt').value);
          const note = document.getElementById('note').value.trim();
          if (!(amount > 0) || !note) { Swal.showValidationMessage('Enter an amount and a reason'); return false; }
          return { amount, note };
        },
      });
      if (value) await post(`/courier/admin/failures/${row.id}/approve`, value);
    };

    const dismiss = async (row) => {
      const { value } = await Swal.fire({
        title: `Dismiss ${row.order_no} with no fee?`,
        input: 'text',
        inputPlaceholder: 'Why (required)',
        showCancelButton: true,
        confirmButtonText: 'Dismiss',
        inputValidator: (v) => (!v || !v.trim() ? 'A reason is required' : null),
      });
      if (value) await post(`/courier/admin/failures/${row.id}/dismiss`, { note: value.trim() });
    };

    const view = (row) => router.get(`/courier/admin/orders/view/${row.id}`);
    const why = (code) => WHY[code] || 'No automatic rule explains this: check the job';
    const arrival = (stop) => (stop ? (stop.arrival_verified ? 'Arrival verified' : `Arrival not verified${stop.arrival_check ? ' · ' + (CHECK[stop.arrival_check] || '') : ''}${stop.arrival_distance_m != null ? ' · ' + stop.arrival_distance_m + ' m' : ''}`) : '');

    onMounted(() => fetchDatas(1));

    return { review, results, paginator, loadError, fetchDatas, handlePageChanged: (p) => fetchDatas(p), approve, dismiss, view, why, arrival, formatMoney };
  },
};
</script>

<template>
  <Layout>
    <Head title="Failed Jobs Review" />
    <PageHeader title="Failed Jobs Review" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div class="alert alert-info small">
      Jobs where the driver turned up but the rules paid no call-out fee. Decide whether the driver should still be paid.
      The customer's refund is not affected by anything here.
    </div>
    <div v-if="loadError" class="alert alert-danger">{{ loadError }}</div>

    <BCard no-body>
      <BCardHeader class="border-0">
        <select v-model="review" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
          <option value="pending">Waiting for a decision</option>
          <option value="reviewed">Already reviewed</option>
        </select>
      </BCardHeader>
      <BCardBody class="border border-dashed border-end-0 border-start-0">
        <div class="table-responsive">
          <table class="table align-middle">
            <thead class="table-active">
              <tr><th>Job</th><th>Driver</th><th>What happened</th><th>Why no fee</th><th class="text-end">Driver's pay</th><th></th></tr>
            </thead>
            <tbody v-if="results.length">
              <tr v-for="row in results" :key="row.id">
                <td>
                  <a href="#" class="fw-semibold" @click.prevent="view(row)">{{ row.order_no }}</a>
                  <span v-if="row.is_return" class="badge bg-info ms-1">Return of {{ row.return_of_no }}</span>
                  <div class="small text-muted text-capitalize">{{ row.status }}<span v-if="row.cancelled_by"> by {{ row.cancelled_by }}</span> · {{ row.ended_at }}</div>
                </td>
                <td><template v-if="row.driver">{{ row.driver.name }}<br /><small class="text-muted">{{ row.driver.mobile }}</small></template></td>
                <td class="small">
                  <div v-if="row.failed_stop"><span class="text-capitalize">{{ row.failed_stop.type }}</span>: {{ row.failed_stop.address }}</div>
                  <div v-if="row.failed_stop && row.failed_stop.reason" class="text-danger">Reason: {{ row.failed_stop.reason.replace(/_/g, ' ') }}</div>
                  <div v-if="row.failed_stop && row.failed_stop.note" class="fst-italic">"{{ row.failed_stop.note }}"</div>
                  <div class="text-muted">{{ arrival(row.failed_stop) }}</div>
                </td>
                <td class="small">{{ why(row.why_no_fee) }}</td>
                <td class="text-end">{{ formatMoney(row.driver_amount) }}</td>
                <td class="text-end text-nowrap">
                  <template v-if="!row.review">
                    <BButton class="btn btn-success btn-sm me-1" @click="approve(row)">Pay fee</BButton>
                    <BButton class="btn btn-outline-secondary btn-sm" @click="dismiss(row)">No fee</BButton>
                  </template>
                  <div v-else class="small">
                    <span class="badge" :class="row.review.status === 'approved' ? 'bg-success' : 'bg-light text-muted border'">{{ row.review.status === 'approved' ? formatMoney(row.callout_fee) + ' paid' : 'No fee' }}</span>
                    <div class="text-muted">{{ row.review.note }}</div>
                  </div>
                </td>
              </tr>
            </tbody>
            <tbody v-else>
              <tr><td colspan="6" class="text-center py-4"><h5 class="text-muted mb-0">Nothing to review</h5></td></tr>
            </tbody>
          </table>
        </div>
      </BCardBody>
    </BCard>
    <Pagination :paginator="paginator" @page-changed="handlePageChanged" />
  </Layout>
</template>
