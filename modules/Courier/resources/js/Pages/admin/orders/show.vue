<script>
import { Head, router } from '@inertiajs/vue3';
import CourierLayout from '../../../Components/CourierLayout.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { errorText, formatMoney, statusBadge, statusLabel, stopBadge } from '../../../composables/courierStatus';

export default {
  components: { CourierLayout, PageHeader, Head },
  props: { order: { type: Object, required: true }, app_for: String, portal: { type: String, default: 'admin' }, base: { type: String, default: '/courier/admin' } },
  setup(props) {
    const busy = ref(false);
    const drivers = ref([]);
    const driverSearch = ref('');
    const selectedDriver = ref('');
    const showAssign = ref(false);

    const reload = () => router.reload({ only: ['order'] });

    const run = async (request, successFallback) => {
      busy.value = true;
      try {
        const { data } = await request();
        await Swal.fire('Done', data.successMessage || successFallback, 'success');
        reload();
        showAssign.value = false;
      } catch (e) {
        Swal.fire('Error', errorText(e), 'error');
      } finally {
        busy.value = false;
      }
    };

    const confirm = async (title, text, confirmButtonText) => {
      const result = await Swal.fire({ title, text, icon: 'warning', showCancelButton: true, confirmButtonText });
      return result.isConfirmed;
    };

    const loadDrivers = async () => {
      const { data } = await axios.get(`${props.base}/orders/eligible-drivers`, { params: { search: driverSearch.value } });
      drivers.value = data.drivers;
    };

    const openAssign = async () => {
      showAssign.value = true;
      selectedDriver.value = '';
      await loadDrivers();
    };

    const assign = () => run(
      () => axios.post(`${props.base}/orders/${props.order.id}/assign-driver`, { driver_id: selectedDriver.value }),
      'Driver assigned.',
    );

    const unassign = async () => {
      if (!(await confirm('Remove driver?', 'The job goes back to the pool for other drivers to claim.', 'Yes, remove'))) return;
      run(() => axios.post(`${props.base}/orders/${props.order.id}/unassign-driver`), 'Driver removed.');
    };

    const cancel = async () => {
      if (!(await confirm('Cancel this job?', 'Any assigned driver is released and all stops are closed.', 'Yes, cancel job'))) return;
      run(() => axios.post(`${props.base}/orders/${props.order.id}/cancel`, { reason: 'dispatcher_cancelled' }), 'Job cancelled.');
    };

    const payoutLabel = (status) => ({ held: 'Waiting out the hold', paid: 'Paid', manual: 'Needs a manual payout', withheld: 'Withheld' })[status] ?? status;
    const payoutBadge = (status) => ({ held: 'bg-info', paid: 'bg-success', manual: 'bg-warning', withheld: 'bg-danger' })[status] ?? 'bg-secondary';
    const askNote = async (title, placeholder) => {
      const { value, isConfirmed } = await Swal.fire({ title, input: 'text', inputPlaceholder: placeholder, showCancelButton: true, inputValidator: (v) => (v && v.trim() ? null : 'A note is required') });
      return isConfirmed ? value.trim() : null;
    };
    const withholdPayout = async () => {
      const reason = await askNote('Withhold this payout?', 'Why (e.g. dispute raised)');
      if (reason) run(() => axios.post(`${props.base}/orders/${props.order.id}/cod-payout/withhold`, { reason }), 'Payout withheld.');
    };
    const resumePayout = async () => {
      if (!(await confirm('Resume this payout?', 'It becomes due straight away.', 'Yes, resume'))) return;
      run(() => axios.post(`${props.base}/orders/${props.order.id}/cod-payout/resume`), 'Payout resumed.');
    };
    const markRefundPaid = async () => {
      const note = await askNote('Mark as refunded', 'How was it refunded (e.g. bank transfer ref)');
      if (note) run(() => axios.post(`${props.base}/orders/${props.order.id}/partial-refund/mark-paid`, { note }), 'Marked as refunded.');
    };
    const markPayoutPaid = async () => {
      const note = await askNote('Mark as paid out', 'How was it paid (e.g. bank transfer ref)');
      if (note) run(() => axios.post(`${props.base}/orders/${props.order.id}/cod-payout/mark-paid`, { note }), 'Marked as paid out.');
    };

    // Returning undelivered parcels to the sender (admin only: these move money).
    const startReturn = async () => {
      if (await confirm('Start a return?', 'The same driver brings the undelivered parcels back to the sender, who pays the return fee.', 'Start return')) {
        run(() => axios.post(`/courier/admin/orders/${props.order.id}/start-return`), 'Return started.');
      }
    };
    const waiveFee = async () => {
      if (await confirm('Waive the return fee?', 'The sender will not pay for the return (a fee already paid from their wallet is refunded). The driver is still paid.', 'Waive fee')) {
        run(() => axios.post(`/courier/admin/orders/${props.order.id}/return-fee/waive`), 'Return fee waived.');
      }
    };
    const collectFee = () => run(() => axios.post(`/courier/admin/orders/${props.order.id}/return-fee/collect`), 'Return fee collected.');
    const FEE_LABEL = { cash: 'Driver collects in cash', paid: 'Paid from wallet', unpaid: 'Unpaid (wallet could not cover it)', waived: 'Waived' };
    const feeBadge = (s) => ({ paid: 'bg-success', cash: 'bg-info', unpaid: 'bg-danger', waived: 'bg-secondary' }[s] || 'bg-light text-dark');

    const ARRIVAL_WHY = { no_location: 'no location was sent', mocked: 'the phone reported a fake location', inaccurate: 'GPS signal too weak', too_far: 'too far from the stop' };
    const arrivalNote = (stop) => {
      const dist = stop.arrival_distance_m == null ? '' : `${stop.arrival_distance_m} m from the stop`;
      if (stop.arrival_verified) return dist;
      return [ARRIVAL_WHY[stop.arrival_check] || '', dist].filter(Boolean).join(' · ');
    };
    const stopLabel = (stop) => (stop.type === 'pickup' ? 'Pickup' : 'Drop-off');
    const parcelsAt = (stop) => props.order.parcels.filter((p) => (stop.type === 'pickup' ? p.pickup_stop_id : p.dropoff_stop_id) === stop.id);
    const required = (key) => !!props.order.pod_requirements?.[key];

    return {
      busy, drivers, driverSearch, selectedDriver, showAssign,
      loadDrivers, openAssign, assign, unassign, cancel, startReturn, waiveFee, collectFee, FEE_LABEL, feeBadge,
      stopLabel, arrivalNote, parcelsAt, required, payoutLabel, payoutBadge, withholdPayout, resumePayout, markPayoutPaid, markRefundPaid, formatMoney, statusBadge, statusLabel, stopBadge,
    };
  },
};
</script>

<template>
  <CourierLayout :portal="portal">
    <Head :title="`Courier ${order.order_no}`" />
    <PageHeader :title="order.order_no" pageTitle="Courier Jobs" :pageLink="`${base}/orders`" />

    <div v-if="app_for === 'demo'" class="alert alert-warning border-0">Actions are restricted in demo mode.</div>

    <div v-if="order.cancellation" class="alert alert-secondary border-0">
      <strong>Cancelled</strong> by <span class="text-capitalize">{{ order.cancellation.by || 'unknown' }}</span>
      <span v-if="order.cancellation.reason_label || order.cancellation.reason_code"> · {{ order.cancellation.reason_label || order.cancellation.reason_code }}</span>
      <span v-if="order.cancellation.fee > 0"> · cancellation fee kept {{ formatMoney(order.cancellation.fee) }}</span>
      <div v-if="order.cancellation.note" class="small mt-1">“{{ order.cancellation.note }}”</div>
    </div>

    <!-- This is a return job: parcels coming back to the sender after a failed delivery -->
    <div v-if="order.return_of" class="alert alert-info border-0 d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div>
        <strong>Return job</strong> for
        <a :href="`${base}/orders/view/${order.return_of.id}`">{{ order.return_of.order_no }}</a>:
        the driver is bringing the undelivered parcels back to the sender.
        <div class="small mt-1">
          Return fee {{ formatMoney(order.return_of.fee) }}
          <span class="badge ms-1" :class="feeBadge(order.return_of.fee_status)">{{ FEE_LABEL[order.return_of.fee_status] || order.return_of.fee_status }}</span>
          <span v-if="order.return_of.fee_status === 'unpaid'"> · owed {{ formatMoney(order.return_of.fee_due) }}</span>
        </div>
      </div>
      <div v-if="portal === 'admin'" class="d-flex gap-2">
        <button v-if="order.return_of.can_collect" class="btn btn-sm btn-primary" :disabled="busy" @click="collectFee">Collect from wallet</button>
        <button v-if="order.return_of.can_waive" class="btn btn-sm btn-outline-secondary" :disabled="busy" @click="waiveFee">Waive fee</button>
      </div>
    </div>

    <!-- The job whose parcels were (or can be) sent back -->
    <div v-if="order.return_jobs && order.return_jobs.length || order.can_start_return" class="card border-0 shadow-sm mb-3">
      <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0">Returning undelivered parcels</h6>
        <button v-if="portal === 'admin' && order.can_start_return" class="btn btn-sm btn-primary" :disabled="busy" @click="startReturn">Start a return</button>
      </div>
      <div class="card-body">
        <table v-if="order.return_jobs.length" class="table table-sm mb-0">
          <tbody>
            <tr v-for="j in order.return_jobs" :key="j.id">
              <td><a :href="`${base}/orders/view/${j.id}`">{{ j.order_no }}</a></td>
              <td><span class="badge" :class="statusBadge(j.status)">{{ statusLabel(j.status) }}</span></td>
              <td>Fee {{ formatMoney(j.fee) }} <span class="badge ms-1" :class="feeBadge(j.fee_status)">{{ FEE_LABEL[j.fee_status] || j.fee_status }}</span></td>
            </tr>
          </tbody>
        </table>
        <div v-else class="text-muted small">Some parcels were refused at the door and are still with the driver. Start a return to bring them back to the sender.</div>
      </div>
    </div>

    <div class="row g-3">
      <div class="col-lg-8">
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header d-flex align-items-center justify-content-between">
            <div>
              <span :class="statusBadge(order.status)" class="me-2">{{ statusLabel(order.status) }}</span>
              <span class="text-muted small text-capitalize">{{ order.channel }} · {{ order.service_level }} · {{ order.dispatch_mode }}</span>
            </div>
            <div class="d-flex gap-2">
              <button v-if="order.can_assign" class="btn btn-sm btn-primary" :disabled="busy" @click="openAssign">Assign driver</button>
              <button v-if="order.can_unassign" class="btn btn-sm btn-outline-warning" :disabled="busy" @click="unassign">Remove driver</button>
              <a v-if="portal === 'admin' && order.invoice && order.invoice.customer_url" :href="order.invoice.customer_url" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success">Invoice</a>
              <a v-if="portal === 'admin' && order.invoice && order.invoice.driver_url" :href="order.invoice.driver_url" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success">Driver statement</a>
              <button v-if="order.can_cancel" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="cancel">Cancel job</button>
            </div>
          </div>

          <div v-if="showAssign" class="card-body border-bottom bg-light">
            <div class="row g-2 align-items-end">
              <div class="col-md-4">
                <label class="form-label small">Search drivers</label>
                <input v-model="driverSearch" class="form-control form-control-sm" placeholder="Name or mobile" @input="loadDrivers" />
              </div>
              <div class="col-md-5">
                <label class="form-label small">Driver</label>
                <select v-model="selectedDriver" class="form-select form-select-sm">
                  <option value="">Select a driver…</option>
                  <option v-for="d in drivers" :key="d.id" :value="d.id" :disabled="!d.has_capacity">
                    {{ d.name }} ({{ d.mobile }}) · {{ d.active_jobs }} active{{ d.has_capacity ? '' : ' · at limit' }}
                  </option>
                </select>
              </div>
              <div class="col-md-3 d-flex gap-2">
                <button class="btn btn-sm btn-primary" :disabled="!selectedDriver || busy" @click="assign">Assign</button>
                <button class="btn btn-sm btn-light" @click="showAssign = false">Close</button>
              </div>
            </div>
            <div v-if="!drivers.length" class="small text-muted mt-2">No eligible drivers found.</div>
          </div>

          <div class="card-body">
            <h6 class="mb-3">Route</h6>
            <div v-for="stop in order.stops" :key="stop.id" class="border rounded p-3 mb-2">
              <div class="d-flex align-items-center justify-content-between">
                <div class="fw-semibold">
                  {{ stop.sequence }}. {{ stopLabel(stop) }}
                  <span :class="stopBadge(stop.status)" class="ms-2 text-capitalize">{{ stop.status }}</span>
                </div>
                <div v-if="stop.type === 'dropoff' && stop.otp" class="small">
                  Delivery code: <code class="fw-bold">{{ stop.otp }}</code>
                </div>
              </div>
              <div class="mt-1">{{ stop.address }}</div>
              <div class="small text-muted">
                {{ stop.contact_name }} <span v-if="stop.contact_mobile">· {{ stop.contact_mobile }}</span>
                <span v-if="stop.cod_amount > 0" class="ms-2 badge bg-warning">COD {{ formatMoney(stop.cod_amount) }}</span>
              </div>
              <div v-if="stop.instructions" class="small fst-italic mt-1">{{ stop.instructions }}</div>
              <div v-if="parcelsAt(stop).length" class="mt-2 d-flex flex-wrap gap-1">
                <span v-for="p in parcelsAt(stop)" :key="p.id" class="badge bg-light text-dark border">
                  {{ p.description || 'Parcel' }}<template v-if="p.weight_kg"> · {{ p.weight_kg }} kg</template><template v-if="p.category"> · {{ p.category }}</template><template v-if="p.size_tier"> · {{ p.size_tier }}</template><template v-if="p.is_fragile"> · fragile</template>
                </span>
              </div>
              <div v-if="stop.arrived_at" class="small mt-1">
                <span class="badge" :class="stop.arrival_verified ? 'bg-success' : 'bg-warning text-dark'">{{ stop.arrival_verified ? 'Arrival verified' : 'Arrival not verified' }}</span>
                <span class="text-muted ms-1">{{ arrivalNote(stop) }}</span>
              </div>
              <div v-if="stop.failure_reason_code" class="small text-danger mt-1">Failed: {{ stop.failure_reason_code.replace(/_/g, ' ') }}</div>
              <div v-if="stop.proofs.length" class="mt-2 d-flex flex-wrap gap-2 align-items-center">
                <template v-for="(proof, i) in stop.proofs" :key="i">
                  <a v-if="proof.file_url" :href="proof.file_url" target="_blank" rel="noopener" class="badge bg-info text-capitalize">{{ proof.type }} ↗</a>
                  <span v-else class="badge bg-info text-capitalize">{{ proof.type }}{{ proof.verified ? ' ✓' : '' }}</span>
                </template>
              </div>
            </div>
          </div>
        </div>

        <div class="card border-0 shadow-sm">
          <div class="card-header"><h6 class="mb-0">Claim history</h6></div>
          <div class="card-body">
            <p v-if="!order.history.length" class="text-muted mb-0">No driver activity yet.</p>
            <ul v-else class="list-unstyled mb-0">
              <li v-for="(h, i) in order.history" :key="i" class="py-1 border-bottom small">
                <span class="text-capitalize fw-semibold">{{ h.action }}</span>
                <span v-if="h.driver_id"> · driver #{{ h.driver_id }}</span>
                <span v-if="h.reason"> · {{ h.reason.replace(/_/g, ' ') }}</span>
                <span v-if="h.penalty_amount > 0" class="text-danger"> · penalty {{ formatMoney(h.penalty_amount) }}</span>
                <span class="text-muted float-end">{{ h.created_at }}</span>
              </li>
            </ul>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">People</h6></div>
          <div class="card-body small">
            <div class="mb-2"><span class="text-muted">Customer</span><br />
              <template v-if="order.customer">{{ order.customer.name }} · {{ order.customer.mobile }}</template>
              <template v-else>Walk-in (booked by dispatcher)</template>
            </div>
            <div><span class="text-muted">Driver</span><br />
              <template v-if="order.driver">{{ order.driver.name }} · {{ order.driver.mobile }}</template>
              <template v-else>Not assigned</template>
            </div>
          </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Pricing · {{ order.distance_km }} km</h6></div>
          <div class="card-body">
            <table class="table table-sm mb-0">
              <tbody>
                <tr><td>Base fare</td><td class="text-end">{{ formatMoney(order.pricing.base_fare) }}</td></tr>
                <tr><td>Distance</td><td class="text-end">{{ formatMoney(order.pricing.distance_fare) }}</td></tr>
                <tr><td>Extra stops</td><td class="text-end">{{ formatMoney(order.pricing.extra_stop_fare) }}</td></tr>
                <tr><td>Parcel size &amp; category</td><td class="text-end">{{ formatMoney(order.pricing.size_fare) }}</td></tr>
                <tr v-if="order.pricing.discount > 0"><td>Promo <span class="badge bg-light text-dark">{{ order.pricing.promo_code }}</span> <small class="text-muted">(platform-funded)</small></td><td class="text-end">−{{ formatMoney(order.pricing.discount) }}</td></tr>
                <tr><td>Surcharge</td><td class="text-end">{{ formatMoney(order.pricing.surcharge) }}</td></tr>
                <tr><td>Tax</td><td class="text-end">{{ formatMoney(order.pricing.service_tax) }}</td></tr>
                <tr class="fw-bold"><td>Total</td><td class="text-end">{{ formatMoney(order.pricing.total_price) }}</td></tr>
                <tr class="text-muted"><td>Driver earns</td><td class="text-end">{{ formatMoney(order.pricing.driver_amount) }}</td></tr>
                <tr class="text-muted"><td>Platform</td><td class="text-end">{{ formatMoney(order.pricing.platform_amount) }}</td></tr>
                <tr v-if="order.tip && order.tip.amount > 0" class="text-muted"><td>Tip <span class="badge bg-light text-dark text-capitalize">{{ order.tip.status }}</span> <small>(all to the driver)</small></td><td class="text-end">{{ formatMoney(order.tip.amount) }}</td></tr>
              </tbody>
            </table>
            <div v-if="order.rating && !order.rating.skipped" class="small mt-2">
              <span class="text-warning">{{ '★'.repeat(order.rating.stars) }}<span class="text-muted">{{ '★'.repeat(5 - order.rating.stars) }}</span></span>
              <span v-if="order.rating.comment"> · “{{ order.rating.comment }}”</span>
              <span v-if="order.rating.tags.length" class="text-muted"> · {{ order.rating.tags.join(', ') }}</span>
            </div>
            <div v-else-if="order.rating" class="small text-muted mt-2">Customer skipped rating.</div>
            <div class="small text-muted mt-2 text-capitalize">
              {{ order.payment_method }} · paid by {{ order.payer }}
              <span v-if="order.status === 'pending_payment'" class="badge bg-warning text-dark text-normal">awaiting online payment</span>
              <template v-if="order.cod_amount > 0"> · COD {{ formatMoney(order.cod_amount) }} {{ order.cod_collected ? '(collected)' : '(pending)' }}</template>
            </div>
            <div v-if="order.status === 'cancelled' && order.cancelled_by" class="small mt-2 text-muted text-capitalize">Cancelled by {{ order.cancelled_by }}</div>
            <div v-if="order.status === 'failed' || (order.status === 'cancelled' && ['dispatcher', 'customer'].includes(order.cancelled_by) && order.driver)" class="small mt-2">
              <span class="text-muted">Driver call-out fee:</span>
              <span v-if="order.cancellation_fee > 0" class="badge bg-info text-dark ms-1">Customer charged {{ formatMoney(order.cancellation_fee) }} for cancelling</span>
              <span v-if="order.settled_at" class="badge ms-1" :class="order.callout_fee > 0 ? 'bg-success' : 'bg-light text-muted border'">{{ order.callout_fee > 0 ? formatMoney(order.callout_fee) + ' paid' : 'none due' }}</span>
              <span v-else class="badge bg-warning ms-1">Pending</span>
            </div>
            <div v-if="order.refunded" class="small mt-2"><span class="badge bg-info">Refunded to the customer's wallet</span></div>
            <div v-if="order.status === 'completed'" class="small mt-2">
              <span class="text-muted">Driver payout / cash owed:</span>
              <span v-if="order.settled_at" class="badge bg-success ms-1">Posted {{ order.settled_at }}</span>
              <span v-else class="badge bg-warning ms-1" title="Posted automatically within a few minutes; retried if it fails.">Pending</span>
            </div>
          </div>
        </div>

        <div v-if="order.partial_refund" class="card border-0 shadow-sm mb-3">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h6 class="mb-0">Refund for undelivered parcels</h6>
            <span class="badge" :class="order.partial_refund.status === 'paid' ? 'bg-success' : 'bg-warning'">{{ order.partial_refund.status === 'paid' ? 'Paid' : 'Needs a manual refund' }}</span>
          </div>
          <div class="card-body small">
            <div class="fs-5 fw-semibold mb-1">{{ formatMoney(order.partial_refund.amount) }}</div>
            <div class="text-muted">For {{ order.partial_refund.parcels }} parcel(s) that did not arrive: their size add-on and extra-stop fee, plus tax. The driver was still paid in full.</div>
            <div v-if="order.partial_refund.status === 'paid'" class="mt-2">Refunded {{ order.partial_refund.refunded_at }}<template v-if="order.partial_refund.note"> · {{ order.partial_refund.note }}</template>.</div>
            <div v-else class="mt-2 text-warning">This was a walk-in booking, so there is no wallet to credit. Refund the customer yourself, then mark it done.</div>
            <button v-if="order.partial_refund.status === 'manual' && portal === 'admin' && app_for !== 'demo'" class="btn btn-sm btn-primary mt-3" :disabled="busy" @click="markRefundPaid">Mark as refunded</button>
          </div>
        </div>

        <div v-if="order.cod_payout" class="card border-0 shadow-sm mb-3">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h6 class="mb-0">Goods cash to sender</h6>
            <span class="badge" :class="payoutBadge(order.cod_payout.status)">{{ payoutLabel(order.cod_payout.status) }}</span>
          </div>
          <div class="card-body small">
            <div class="fs-5 fw-semibold mb-1">{{ formatMoney(order.cod_payout.amount) }}</div>
            <div class="text-muted">Collected from recipients on the sender's behalf.</div>
            <div v-if="order.cod_payout.status === 'held' && order.cod_payout.due_at" class="mt-2">Credited to the sender's wallet on {{ order.cod_payout.due_at }}.</div>
            <div v-if="order.cod_payout.status === 'paid' && order.cod_payout.paid_out_at" class="mt-2">Paid {{ order.cod_payout.paid_out_at }}<template v-if="order.cod_payout.note"> · {{ order.cod_payout.note }}</template>.</div>
            <div v-if="order.cod_payout.status === 'manual'" class="mt-2 text-warning">This was a walk-in booking, so there is no wallet to credit. Pay the sender yourself, then mark it paid.</div>
            <div v-if="order.cod_payout.status === 'withheld'" class="mt-2 text-danger">Withheld: {{ order.cod_payout.note }}</div>
            <div v-if="portal === 'admin' && app_for !== 'demo'" class="d-flex gap-2 mt-3">
              <button v-if="['held', 'manual'].includes(order.cod_payout.status)" class="btn btn-sm btn-outline-danger" :disabled="busy" @click="withholdPayout">Withhold</button>
              <button v-if="order.cod_payout.status === 'withheld'" class="btn btn-sm btn-outline-primary" :disabled="busy" @click="resumePayout">Resume</button>
              <button v-if="order.cod_payout.status === 'manual'" class="btn btn-sm btn-primary" :disabled="busy" @click="markPayoutPaid">Mark as paid</button>
            </div>
          </div>
        </div>

        <div class="card border-0 shadow-sm">
          <div class="card-header"><h6 class="mb-0">Proof of delivery</h6></div>
          <div class="card-body small">
            <span class="badge me-1" :class="required('photo') ? 'bg-success' : 'bg-light text-muted border'">Photo</span>
            <span class="badge me-1" :class="required('otp') ? 'bg-success' : 'bg-light text-muted border'">Delivery code</span>
            <span class="badge" :class="required('signature') ? 'bg-success' : 'bg-light text-muted border'">Signature</span>
            <div v-if="order.notes" class="mt-3"><span class="text-muted">Notes</span><br />{{ order.notes }}</div>
          </div>
        </div>
      </div>
    </div>
  </CourierLayout>
</template>
