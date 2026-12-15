<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { errorText } from '../../composables/courierStatus';

const FLAGS = ['courier_callout_fee_enabled', 'courier_cancel_fee_enabled', 'courier_push_enabled', 'courier_use_routing_api', 'courier_require_service_zone', 'courier-delivery-addon', 'courier_show_on_driver_app', 'courier_show_on_user_app', 'courier_default_pod_photo', 'courier_default_pod_otp', 'courier_default_pod_signature', 'courier_tips_enabled', 'courier_public_tracking_enabled', 'courier_return_enabled', 'courier_customer_notifications_enabled', 'courier_cancel_reason_required', 'courier_online_payment_enabled', 'courier_dispute_enabled', 'courier_dispute_charge_driver'];
const NUMBERS = [
  'courier_cod_payout_hold_hours', 'courier_callout_fee_percent', 'courier_push_max_drivers', 'courier_push_cooldown_minutes', 'courier_pool_radius_km', 'courier_pool_max_radius_km', 'courier_pool_expiry_minutes', 'courier_pool_radius_step_km', 'courier_pool_widen_after_minutes', 'courier_max_active_jobs_per_driver',
  'courier_release_free_window_minutes', 'courier_release_penalty_amount', 'courier_max_stops_per_job', 'courier_max_parcels_per_job',
  'courier_distance_factor', 'courier_service_tax_percent', 'courier_arrival_radius_m', 'courier_arrival_max_accuracy_m', 'courier_callout_max_per_day', 'courier_cancel_fee_percent', 'courier_cancel_fee_min', 'courier_cancel_fee_max', 'courier_cancel_free_minutes', 'courier_tip_max_amount', 'courier_tracking_expiry_days', 'courier_return_fee_percent', 'courier_return_fee_min', 'courier_unpaid_cancel_minutes', 'courier_dispute_window_days',
];

export default {
  components: { Layout, PageHeader, Head },
  props: {
    settings: { type: Object, required: true },
    vehicle_types: { type: Array, default: () => [] },
    eligible_vehicle_type_ids: { type: Array, default: () => [] },
    app_for: String,
  },
  setup(props) {
    const on = (key) => props.settings[key] === '1' || props.settings[key] === 1;
    const form = ref({
      ...Object.fromEntries(FLAGS.map((k) => [k, on(k)])),
      ...Object.fromEntries(NUMBERS.map((k) => [k, props.settings[k] ?? ''])),
      courier_arrival_enforcement: props.settings.courier_arrival_enforcement || 'soft',
      courier_tip_presets: props.settings.courier_tip_presets ?? '10,20,50',
    });
    const vehicleIds = ref([...props.eligible_vehicle_type_ids]);
    const saving = ref(false);
    const error = ref('');
    const isDemo = computed(() => props.app_for === 'demo');
    const moduleEnabled = computed(() => form.value['courier-delivery-addon']);

    const save = async () => {
      if (isDemo.value) { Swal.fire('Error', 'You are not authorised', 'error'); return; }
      saving.value = true;
      error.value = '';
      try {
        const settings = {};
        FLAGS.forEach((k) => { settings[k] = form.value[k] ? '1' : '0'; });
        NUMBERS.forEach((k) => { if (form.value[k] !== '' && form.value[k] !== null) settings[k] = form.value[k]; });
        if (form.value.courier_tip_presets !== '') settings.courier_tip_presets = form.value.courier_tip_presets;
        const { data } = await axios.post('/courier/admin/settings', { settings, vehicle_type_ids: vehicleIds.value });
        await Swal.fire('Saved', data.successMessage, 'success');
        window.location.reload(); // refresh shared props (sidebar visibility follows the module switch)
      } catch (e) {
        error.value = errorText(e, 'Could not save settings.');
      } finally {
        saving.value = false;
      }
    };

    return { form, vehicleIds, saving, error, isDemo, moduleEnabled, save };
  },
};
</script>

<template>
  <Layout>
    <Head title="Courier Settings" />
    <PageHeader title="Courier Settings" pageTitle="Settings" />

    <div v-if="isDemo" class="alert alert-warning border-0">Settings cannot be changed in demo mode.</div>
    <div v-if="error" class="alert alert-danger">{{ error }}</div>

    <div class="row g-3">
      <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Module</h6></div>
          <div class="card-body">
            <div class="form-check form-switch mb-2"><input id="s-addon" v-model="form['courier-delivery-addon']" type="checkbox" class="form-check-input" /><label for="s-addon" class="form-check-label">Courier enabled</label></div>
            <div class="form-check form-switch mb-2"><input id="s-driver" v-model="form.courier_show_on_driver_app" type="checkbox" class="form-check-input" :disabled="!moduleEnabled" /><label for="s-driver" class="form-check-label">Show jobs in the driver app</label></div>
            <div class="form-check form-switch mb-2"><input id="s-user" v-model="form.courier_show_on_user_app" type="checkbox" class="form-check-input" :disabled="!moduleEnabled" /><label for="s-user" class="form-check-label">Show in the customer app</label></div>
            <div class="form-check form-switch"><input id="s-zone" v-model="form.courier_require_service_zone" type="checkbox" class="form-check-input" /><label for="s-zone" class="form-check-label">Customers must book from inside a service zone</label></div>
          </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Pool &amp; drivers</h6></div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label">Pool radius (km)</label><input v-model="form.courier_pool_radius_km" type="number" min="0.5" step="0.5" class="form-control" /><small class="text-muted">How far from pickup a driver can see a job.</small></div>
              <div class="col-md-6"><label class="form-label">Maximum radius (km)</label><input v-model="form.courier_pool_max_radius_km" type="number" min="0.5" step="0.5" class="form-control" /></div>
              <div class="col-md-6"><label class="form-label">Unclaimed job expires after (min)</label><input v-model="form.courier_pool_expiry_minutes" type="number" min="1" class="form-control" /></div>
              <div class="col-md-6"><label class="form-label">Widen the search by (km)</label><input v-model="form.courier_pool_radius_step_km" type="number" min="0" max="50" step="0.5" class="form-control" /><small class="text-muted">Added to the radius each time a job goes unclaimed, up to the maximum. 0 turns widening off.</small></div>
              <div class="col-md-6"><label class="form-label">Widen every (min)</label><input v-model="form.courier_pool_widen_after_minutes" type="number" min="1" class="form-control" /></div>
              <div class="col-12"><div class="form-check form-switch"><input id="s-push" v-model="form.courier_push_enabled" type="checkbox" class="form-check-input" /><label for="s-push" class="form-check-label">Notify drivers when a new job appears</label></div><small class="text-muted">Sent to eligible, online drivers in the job's service location; the app only shows jobs actually in range.</small></div>
              <div class="col-md-6"><label class="form-label">Notify at most (drivers per job)</label><input v-model="form.courier_push_max_drivers" type="number" min="0" max="500" class="form-control" /></div>
              <div class="col-md-6"><label class="form-label">Quiet time per driver (min)</label><input v-model="form.courier_push_cooldown_minutes" type="number" min="0" max="120" class="form-control" /><small class="text-muted">A driver is pinged at most once in this window.</small></div>
              <div class="col-md-6"><label class="form-label">Active jobs per driver</label><input v-model="form.courier_max_active_jobs_per_driver" type="number" min="1" max="50" class="form-control" /></div>
              <div class="col-md-6"><label class="form-label">Pay senders their goods cash after (hours)</label><input v-model="form.courier_cod_payout_hold_hours" type="number" min="0" max="720" class="form-control" /><small class="text-muted">Cash drivers collect from recipients goes to the sender's wallet after this hold, so a dispute can be raised first. 0 = straight away.</small></div>
              <div class="col-12"><div class="form-check form-switch"><input id="s-callout" v-model="form.courier_callout_fee_enabled" type="checkbox" class="form-check-input" /><label for="s-callout" class="form-check-label">Pay a call-out fee when a job fails</label></div><small class="text-muted">Only if the driver arrived at the stop that failed, and the reason was the sender or recipient (unavailable, wrong address, refused). The customer is refunded in full, so the platform bears this.</small></div>
              <div class="col-md-6"><label class="form-label">Call-out fee (% of the driver's normal pay)</label><input v-model="form.courier_callout_fee_percent" type="number" min="0" max="100" step="5" class="form-control" /></div>
              <div class="col-md-6"><label class="form-label">Check the driver is at the stop when they tap "Arrived"</label><select v-model="form.courier_arrival_enforcement" class="form-select"><option value="soft">Record only (never blocks)</option><option value="strict">Refuse if not at the stop</option></select><small class="text-muted">Either way, call-out fees are only paid for arrivals that were verified by GPS. "Refuse" can stop a real driver with a bad signal, so start with "Record only".</small></div>
              <div class="col-md-3"><label class="form-label">Arrival radius (m)</label><input v-model="form.courier_arrival_radius_m" type="number" min="10" max="2000" class="form-control" /></div>
              <div class="col-md-3"><label class="form-label">Ignore weaker GPS than (m)</label><input v-model="form.courier_arrival_max_accuracy_m" type="number" min="20" max="2000" class="form-control" /></div>
              <div class="col-12"><div class="form-check form-switch"><input id="s-cancelfee" v-model="form.courier_cancel_fee_enabled" type="checkbox" class="form-check-input" /><label for="s-cancelfee" class="form-check-label">Charge customers who cancel after a driver has taken the job</label></div><small class="text-muted">Kept out of the wallet refund, so it applies to wallet-paid jobs only (cash jobs have no money to keep it from). Dispatcher cancellations are never charged.</small></div>
              <div class="col-md-3"><label class="form-label">Fee (% of fare)</label><input v-model="form.courier_cancel_fee_percent" type="number" min="0" max="100" class="form-control" /></div>
              <div class="col-md-3"><label class="form-label">Minimum fee</label><input v-model="form.courier_cancel_fee_min" type="number" min="0" step="0.01" class="form-control" /></div>
              <div class="col-md-3"><label class="form-label">Maximum fee (0 = none)</label><input v-model="form.courier_cancel_fee_max" type="number" min="0" step="0.01" class="form-control" /></div>
              <div class="col-md-3"><label class="form-label">Free for (min after claim)</label><input v-model="form.courier_cancel_free_minutes" type="number" min="0" max="120" class="form-control" /></div>
              <div class="col-md-6"><label class="form-label">Max call-out fees per driver per 24 h (0 = no limit)</label><input v-model="form.courier_callout_max_per_day" type="number" min="0" max="100" class="form-control" /><small class="text-muted">Failed jobs and compensated cancellations count together. Past the limit the job still ends the same way; only the driver's fee is withheld.</small></div>
              <div class="col-md-6"><label class="form-label">Free release window (min)</label><input v-model="form.courier_release_free_window_minutes" type="number" min="0" class="form-control" /><small class="text-muted">Releasing later than this records the penalty.</small></div>
              <div class="col-md-6"><label class="form-label">Release penalty</label><input v-model="form.courier_release_penalty_amount" type="number" min="0" step="0.01" class="form-control" /></div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Jobs &amp; pricing</h6></div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label">Max stops per job</label><input v-model="form.courier_max_stops_per_job" type="number" min="2" max="50" class="form-control" /></div>
              <div class="col-md-6"><label class="form-label">Max parcels per job</label><input v-model="form.courier_max_parcels_per_job" type="number" min="1" max="200" class="form-control" /></div>
              <div class="col-12"><div class="form-check form-switch"><input id="s-route" v-model="form.courier_use_routing_api" type="checkbox" class="form-check-input" /><label for="s-route" class="form-check-label">Price by real road distance (map provider)</label></div><small class="text-muted">If the map provider is unavailable, the estimate below is used instead — quotes never fail.</small></div>
              <div class="col-md-6"><label class="form-label">Road distance factor</label><input v-model="form.courier_distance_factor" type="number" min="1" max="3" step="0.05" class="form-control" /><small class="text-muted">Straight-line km × this ≈ road km.</small></div>
              <div class="col-md-6"><label class="form-label">Service tax (%)</label><input v-model="form.courier_service_tax_percent" type="number" min="0" max="100" step="0.1" class="form-control" /></div>
            </div>
            <hr />
            <div class="fw-semibold mb-2">Cancelling</div>
            <div class="form-check form-switch mb-2"><input id="s-cancel-reason" v-model="form.courier_cancel_reason_required" type="checkbox" class="form-check-input" /><label for="s-cancel-reason" class="form-check-label">Customers must pick a reason when they cancel</label></div>
            <small class="text-muted d-block">Leave this off until your customers have updated the app: older versions cannot send a reason. Manage the list on the Cancellation Reasons page.</small>
            <hr />
            <div class="fw-semibold mb-2">Customer notifications</div>
            <div class="form-check form-switch mb-2"><input id="s-notify" v-model="form.courier_customer_notifications_enabled" type="checkbox" class="form-check-input" /><label for="s-notify" class="form-check-label">Send customers push notifications as their parcel moves</label></div>
            <small class="text-muted d-block">Booked, driver assigned, picked up, delivered, failed, cancelled, no driver found, the return trip, and thanks for a rating or tip. Edit the wording or switch one off on the Notification Channels page (topics starting "Courier Customer").</small>
            <hr />
            <div class="fw-semibold mb-2">Returning undelivered parcels</div>
            <div class="form-check form-switch mb-2"><input id="s-return" v-model="form.courier_return_enabled" type="checkbox" class="form-check-input" /><label for="s-return" class="form-check-label">Bring parcels back to the sender when delivery fails for a customer-side reason</label></div>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label">Return fee (% of the delivery fare)</label><input v-model="form.courier_return_fee_percent" type="number" min="0" max="1000" step="1" class="form-control" /><small class="text-muted">Scaled by the share of the job's parcels that come back. The driver gets the fee minus the usual platform commission.</small></div>
              <div class="col-md-6"><label class="form-label">Minimum return fee</label><input v-model="form.courier_return_fee_min" type="number" min="0" class="form-control" /></div>
            </div>
            <small class="text-muted d-block mt-2">Applies when the recipient was unavailable, refused, or the address was wrong. A "return" is a separate job for the same driver; the sender confirms receipt with a code.</small>
            <hr />
            <div class="fw-semibold mb-2">Parcel tracking link</div>
            <div class="form-check form-switch mb-2"><input id="s-track" v-model="form.courier_public_tracking_enabled" type="checkbox" class="form-check-input" /><label for="s-track" class="form-check-label">Let customers share a no-login tracking link (and look parcels up at /track)</label></div>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label">Keep a finished parcel's link working for (days)</label><input v-model="form.courier_tracking_expiry_days" type="number" min="0" max="365" class="form-control" /><small class="text-muted">0 = never expires. Open parcels always work.</small></div>
            </div>
            <small class="text-muted d-block mt-2">The link shows the status timeline only: no addresses, phone numbers, codes or prices.</small>
            <hr />
            <div class="fw-semibold mb-2">Online payment</div>
            <div class="form-check form-switch mb-2"><input id="s-online" v-model="form.courier_online_payment_enabled" type="checkbox" class="form-check-input" /><label for="s-online" class="form-check-label">Let customers pay for a job online (uses the payment gateways you have switched on)</label></div>
            <div class="row g-3">
              <div class="col-md-4"><label class="form-label">Cancel if unpaid after (min)</label><input v-model="form.courier_unpaid_cancel_minutes" type="number" min="1" max="1440" class="form-control" /><small class="text-muted">A job is only offered to drivers once it is paid.</small></div>
            </div>
            <hr />
            <div class="fw-semibold mb-2">Problem reports</div>
            <div class="form-check form-switch mb-2"><input id="s-disp" v-model="form.courier_dispute_enabled" type="checkbox" class="form-check-input" /><label for="s-disp" class="form-check-label">Let customers report a problem with a delivered parcel</label></div>
            <div class="form-check form-switch mb-2"><input id="s-dispdrv" v-model="form.courier_dispute_charge_driver" type="checkbox" class="form-check-input" /><label for="s-dispdrv" class="form-check-label">Allow charging an approved refund to the driver (otherwise the platform always bears it)</label></div>
            <div class="row g-3">
              <div class="col-md-4"><label class="form-label">Report within (days of delivery)</label><input v-model="form.courier_dispute_window_days" type="number" min="1" max="90" class="form-control" /></div>
            </div>
            <hr />
            <div class="fw-semibold mb-2">Driver tips</div>
            <div class="form-check form-switch mb-2"><input id="s-tips" v-model="form.courier_tips_enabled" type="checkbox" class="form-check-input" /><label for="s-tips" class="form-check-label">Let customers tip the driver</label></div>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label">Quick-pick amounts</label><input v-model="form.courier_tip_presets" class="form-control" placeholder="10,20,50" /><small class="text-muted">Comma separated.</small></div>
              <div class="col-md-6"><label class="form-label">Largest tip</label><input v-model="form.courier_tip_max_amount" type="number" min="0" class="form-control" /><small class="text-muted">0 = no limit.</small></div>
            </div>
            <small class="text-muted d-block mt-2">Tips come from the customer's wallet and go 100% to the driver. A tip chosen at checkout is refunded with the fare if the job fails or is cancelled.</small>
            <hr />
            <div class="fw-semibold mb-2">Proof of delivery defaults</div>
            <div class="form-check form-switch"><input id="s-photo" v-model="form.courier_default_pod_photo" type="checkbox" class="form-check-input" /><label for="s-photo" class="form-check-label">Photo</label></div>
            <div class="form-check form-switch"><input id="s-otp" v-model="form.courier_default_pod_otp" type="checkbox" class="form-check-input" /><label for="s-otp" class="form-check-label">Delivery code</label></div>
            <div class="form-check form-switch"><input id="s-sig" v-model="form.courier_default_pod_signature" type="checkbox" class="form-check-input" /><label for="s-sig" class="form-check-label">Signature</label></div>
            <small class="text-muted d-block mt-2">Each job can override these when it is created.</small>
          </div>
        </div>

        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Eligible vehicle types</h6></div>
          <div class="card-body">
            <p class="small text-muted">Only these vehicle types can take courier jobs. Leave all unticked to allow every type.</p>
            <div class="row">
              <div v-for="v in vehicle_types" :key="v.id" class="col-md-6">
                <div class="form-check"><input :id="`vt-${v.id}`" v-model="vehicleIds" type="checkbox" class="form-check-input" :value="v.id" /><label :for="`vt-${v.id}`" class="form-check-label">{{ v.name }}</label></div>
              </div>
            </div>
          </div>
        </div>

        <button class="btn btn-primary" :disabled="saving" @click="save">{{ saving ? 'Saving…' : 'Save settings' }}</button>
      </div>
    </div>
  </Layout>
</template>
