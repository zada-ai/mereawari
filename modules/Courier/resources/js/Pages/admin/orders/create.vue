<script>
import { Head, router } from '@inertiajs/vue3';
import CourierLayout from '../../../Components/CourierLayout.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { errorText, formatMoney } from '../../../composables/courierStatus';

let uidCounter = 0;
const nextUid = () => `u${++uidCounter}`;

const newStop = (type) => ({
  uid: nextUid(), type, address: '', latitude: '', longitude: '',
  contact_name: '', contact_mobile: '', instructions: '', cod_amount: '', finding: false,
});
const newParcel = (pickup_uid, dropoff_uid) => ({
  uid: nextUid(), pickup_uid, dropoff_uid, description: '', weight_kg: '', declared_value: '', is_fragile: false,
});

export default {
  components: { CourierLayout, PageHeader, Head },
  props: {
    zones: { type: Array, default: () => [] },
    vehicle_types: { type: Array, default: () => [] },
    pod_defaults: { type: Object, default: () => ({ photo: true, otp: false, signature: false }) },
    app_for: String,
    portal: { type: String, default: 'admin' },
    base: { type: String, default: '/courier/admin' },
  },
  setup(props) {
    const pickup = newStop('pickup');
    const dropoff = newStop('dropoff');

    const form = ref({
      service_level: 'standard', scheduled_at: '', zone_id: '', vehicle_type_id: '',
      payment_method: 'cash', payer: 'sender', notes: '',
      pod_requirements: { ...props.pod_defaults },
      dispatch: 'pool', driver_id: '',
    });
    const stops = ref([pickup, dropoff]);
    const parcels = ref([newParcel(pickup.uid, dropoff.uid)]);

    const customer = ref(null);
    const customerSearch = ref('');
    const customerResults = ref([]);
    const drivers = ref([]);
    const driverSearch = ref('');

    const quote = ref(null);
    const quoting = ref(false);
    const saving = ref(false);
    const formError = ref('');

    const pickups = computed(() => stops.value.filter((s) => s.type === 'pickup'));
    const dropoffs = computed(() => stops.value.filter((s) => s.type === 'dropoff'));
    const stopLabel = (s) => `#${stops.value.indexOf(s) + 1} ${s.address ? s.address.slice(0, 40) : '(no address yet)'}`;

    // Any edit invalidates a shown quote: the price must match what will be saved.
    watch([form, stops, parcels], () => { quote.value = null; formError.value = ''; }, { deep: true });

    const addStop = (type) => { stops.value.push(newStop(type)); };
    const removeStop = (stop) => {
      if (stops.value.length <= 2) return;
      stops.value = stops.value.filter((s) => s.uid !== stop.uid);
      // Re-point (or drop) parcels that referenced the removed stop.
      const fallbackPickup = pickups.value[0]?.uid;
      const fallbackDropoff = dropoffs.value[0]?.uid;
      parcels.value = parcels.value
        .map((p) => ({
          ...p,
          pickup_uid: stops.value.some((s) => s.uid === p.pickup_uid) ? p.pickup_uid : fallbackPickup,
          dropoff_uid: stops.value.some((s) => s.uid === p.dropoff_uid) ? p.dropoff_uid : fallbackDropoff,
        }))
        .filter((p) => p.pickup_uid && p.dropoff_uid);
    };
    const moveStop = (index, delta) => {
      const target = index + delta;
      if (target < 0 || target >= stops.value.length) return;
      const copy = [...stops.value];
      [copy[index], copy[target]] = [copy[target], copy[index]];
      stops.value = copy;
    };

    const addParcel = () => {
      parcels.value.push(newParcel(pickups.value[0]?.uid, dropoffs.value[0]?.uid));
    };
    const removeParcel = (parcel) => {
      if (parcels.value.length > 1) parcels.value = parcels.value.filter((p) => p.uid !== parcel.uid);
    };

    const findAddress = async (stop) => {
      if (!stop.address || stop.address.trim().length < 3) return;
      stop.finding = true;
      try {
        const { data } = await axios.get(`${props.base}/orders/geocode`, { params: { address: stop.address } });
        stop.latitude = data.lat;
        stop.longitude = data.lng;
        if (data.address) stop.address = data.address;
      } catch (e) {
        Swal.fire('Address not found', errorText(e), 'info');
      } finally {
        stop.finding = false;
      }
    };

    let customerTimer = null;
    const searchCustomers = () => {
      clearTimeout(customerTimer);
      customerTimer = setTimeout(async () => {
        if (customerSearch.value.trim().length < 2) { customerResults.value = []; return; }
        const { data } = await axios.get(`${props.base}/orders/customers`, { params: { search: customerSearch.value } });
        customerResults.value = data.customers;
      }, 250);
    };
    const pickCustomer = (c) => { customer.value = c; customerResults.value = []; customerSearch.value = ''; };

    const loadDrivers = async () => {
      const { data } = await axios.get(`${props.base}/orders/eligible-drivers`, { params: { search: driverSearch.value } });
      drivers.value = data.drivers;
    };
    watch(() => form.value.dispatch, (mode) => { if (mode === 'assign') loadDrivers(); });

    const payload = () => {
      const indexOf = (uid) => stops.value.findIndex((s) => s.uid === uid);
      return {
        user_id: customer.value?.id ?? null,
        zone_id: form.value.zone_id || null,
        vehicle_type_id: form.value.vehicle_type_id || null,
        service_level: form.value.service_level,
        scheduled_at: form.value.service_level === 'scheduled' ? form.value.scheduled_at : null,
        payment_method: form.value.payment_method,
        payer: form.value.payer,
        notes: form.value.notes || null,
        pod_requirements: form.value.pod_requirements,
        dispatch: form.value.dispatch,
        driver_id: form.value.dispatch === 'assign' ? form.value.driver_id : undefined,
        stops: stops.value.map((s) => ({
          type: s.type, address: s.address, latitude: s.latitude, longitude: s.longitude,
          contact_name: s.contact_name || null, contact_mobile: s.contact_mobile || null,
          instructions: s.instructions || null, cod_amount: s.cod_amount === '' ? 0 : s.cod_amount,
        })),
        parcels: parcels.value.map((p) => ({
          pickup_index: indexOf(p.pickup_uid), dropoff_index: indexOf(p.dropoff_uid),
          description: p.description || null, weight_kg: p.weight_kg === '' ? null : p.weight_kg,
          declared_value: p.declared_value === '' ? 0 : p.declared_value, is_fragile: !!p.is_fragile,
        })),
      };
    };

    // Catch the problems we can see locally so the dispatcher gets a clear message first.
    const localProblem = ({ forQuote = false } = {}) => {
      for (const [i, s] of stops.value.entries()) {
        if (!s.address.trim()) return `Stop #${i + 1}: enter an address.`;
        if (s.latitude === '' || s.longitude === '') return `Stop #${i + 1}: find the address or enter its coordinates.`;
      }
      for (const [i, p] of parcels.value.entries()) {
        const a = stops.value.findIndex((s) => s.uid === p.pickup_uid);
        const b = stops.value.findIndex((s) => s.uid === p.dropoff_uid);
        if (a < 0 || b < 0) return `Parcel ${i + 1}: choose a pickup and a drop-off.`;
        if (a >= b) return `Parcel ${i + 1}: its pickup must come before its drop-off in the route order.`;
      }
      if (form.value.payment_method === 'wallet') {
        if (!customer.value) return 'Wallet payment needs a customer. Pick one above, or choose cash.';
        if (form.value.payer !== 'sender') return 'Only the sender can pay from a wallet.';
      }
      if (form.value.service_level === 'scheduled' && !form.value.scheduled_at) return 'Choose the pickup time for a scheduled job.';
      if (!forQuote && form.value.dispatch === 'assign' && !form.value.driver_id) return 'Choose a driver, or switch to "Publish to pool".';
      return '';
    };

    const getQuote = async () => {
      const problem = localProblem({ forQuote: true });
      if (problem) { formError.value = problem; return; }
      quoting.value = true;
      try {
        const { data } = await axios.post(`${props.base}/orders/quote`, payload());
        quote.value = data.quote;
        formError.value = '';
      } catch (e) {
        formError.value = errorText(e, 'Could not price this job.');
      } finally {
        quoting.value = false;
      }
    };

    const submit = async () => {
      const problem = localProblem();
      if (problem) { formError.value = problem; return; }
      if (props.app_for === 'demo') { Swal.fire('Error', 'You are not authorised', 'error'); return; }
      saving.value = true;
      try {
        const { data } = await axios.post(`${props.base}/orders`, payload());
        await Swal.fire('Created', data.successMessage, 'success');
        router.visit(`${props.base}/orders/view/${data.order_id}`);
      } catch (e) {
        formError.value = errorText(e, 'Could not create the job.');
      } finally {
        saving.value = false;
      }
    };

    return {
      form, stops, parcels, customer, customerSearch, customerResults, drivers, driverSearch,
      quote, quoting, saving, formError, pickups, dropoffs,
      stopLabel, addStop, removeStop, moveStop, addParcel, removeParcel, findAddress,
      searchCustomers, pickCustomer, loadDrivers, getQuote, submit, formatMoney,
    };
  },
};
</script>

<template>
  <CourierLayout :portal="portal">
    <Head title="New Courier Job" />
    <PageHeader title="New Courier Job" pageTitle="Courier" :pageLink="portal === 'admin' ? '/courier/admin/dashboard' : `${base}/orders`" />

    <div class="row g-3">
      <div class="col-xl-8">
        <!-- Customer + service -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Customer &amp; service</h6></div>
          <div class="card-body">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Customer <span class="text-muted small">(optional — leave empty for a walk-in)</span></label>
                <div v-if="customer" class="d-flex align-items-center justify-content-between border rounded px-3 py-2">
                  <span>{{ customer.name }} · {{ customer.mobile }}</span>
                  <button class="btn btn-sm btn-link text-danger p-0" @click="customer = null">Remove</button>
                </div>
                <div v-else class="position-relative">
                  <input v-model="customerSearch" class="form-control" placeholder="Search name or mobile" @input="searchCustomers" />
                  <ul v-if="customerResults.length" class="list-group position-absolute w-100 shadow" style="z-index: 20">
                    <li v-for="c in customerResults" :key="c.id" class="list-group-item list-group-item-action" role="button" @click="pickCustomer(c)">
                      {{ c.name }} · {{ c.mobile }}
                    </li>
                  </ul>
                </div>
              </div>
              <div class="col-md-3">
                <label class="form-label">Service level</label>
                <select v-model="form.service_level" class="form-select">
                  <option value="standard">Standard</option>
                  <option value="express">Express</option>
                  <option value="scheduled">Scheduled</option>
                </select>
              </div>
              <div v-if="form.service_level === 'scheduled'" class="col-md-3">
                <label class="form-label">Pickup time</label>
                <input v-model="form.scheduled_at" type="datetime-local" class="form-control" />
              </div>
              <div class="col-md-3">
                <label class="form-label">Zone <span class="text-muted small">(pricing)</span></label>
                <select v-model="form.zone_id" class="form-select">
                  <option value="">Any / default</option>
                  <option v-for="z in zones" :key="z.id" :value="z.id">{{ z.name }}</option>
                </select>
              </div>
              <div class="col-md-3">
                <label class="form-label">Vehicle type</label>
                <select v-model="form.vehicle_type_id" class="form-select">
                  <option value="">Any vehicle</option>
                  <option v-for="v in vehicle_types" :key="v.id" :value="v.id">{{ v.name }}</option>
                </select>
              </div>
            </div>
          </div>
        </div>

        <!-- Stops -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h6 class="mb-0">Route <span class="text-muted small">— stops are visited in this order</span></h6>
            <div class="d-flex gap-2">
              <button class="btn btn-sm btn-outline-primary" @click="addStop('pickup')">+ Pickup</button>
              <button class="btn btn-sm btn-outline-primary" @click="addStop('dropoff')">+ Drop-off</button>
            </div>
          </div>
          <div class="card-body">
            <div v-for="(stop, i) in stops" :key="stop.uid" class="border rounded p-3 mb-3">
              <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="fw-semibold">
                  {{ i + 1 }}. <span :class="stop.type === 'pickup' ? 'text-success' : 'text-primary'">{{ stop.type === 'pickup' ? 'Pickup' : 'Drop-off' }}</span>
                </span>
                <span class="d-flex gap-1">
                  <button class="btn btn-sm btn-light" :disabled="i === 0" title="Move up" @click="moveStop(i, -1)">↑</button>
                  <button class="btn btn-sm btn-light" :disabled="i === stops.length - 1" title="Move down" @click="moveStop(i, 1)">↓</button>
                  <button class="btn btn-sm btn-light text-danger" :disabled="stops.length <= 2" title="Remove stop" @click="removeStop(stop)">✕</button>
                </span>
              </div>
              <div class="row g-2">
                <div class="col-md-8">
                  <div class="input-group">
                    <input v-model="stop.address" class="form-control" placeholder="Address" @keyup.enter="findAddress(stop)" />
                    <button class="btn btn-outline-secondary" :disabled="stop.finding" @click="findAddress(stop)">{{ stop.finding ? 'Finding…' : 'Find' }}</button>
                  </div>
                </div>
                <div class="col-md-2"><input v-model="stop.latitude" class="form-control" placeholder="Latitude" /></div>
                <div class="col-md-2"><input v-model="stop.longitude" class="form-control" placeholder="Longitude" /></div>
                <div class="col-md-4"><input v-model="stop.contact_name" class="form-control" :placeholder="stop.type === 'pickup' ? 'Sender name' : 'Recipient name'" /></div>
                <div class="col-md-4"><input v-model="stop.contact_mobile" class="form-control" placeholder="Mobile" /></div>
                <div v-if="stop.type === 'dropoff'" class="col-md-4">
                  <input v-model="stop.cod_amount" type="number" min="0" step="0.01" class="form-control" placeholder="Cash to collect (COD)" />
                </div>
                <div class="col-12"><input v-model="stop.instructions" class="form-control" placeholder="Instructions for the driver (gate code, landmark…)" /></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Parcels -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h6 class="mb-0">Parcels</h6>
            <button class="btn btn-sm btn-outline-primary" @click="addParcel">+ Parcel</button>
          </div>
          <div class="card-body">
            <div v-for="(parcel, i) in parcels" :key="parcel.uid" class="border rounded p-3 mb-3">
              <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="fw-semibold">Parcel {{ i + 1 }}</span>
                <button class="btn btn-sm btn-light text-danger" :disabled="parcels.length <= 1" @click="removeParcel(parcel)">✕</button>
              </div>
              <div class="row g-2">
                <div class="col-md-6">
                  <label class="form-label small mb-1">Picked up at</label>
                  <select v-model="parcel.pickup_uid" class="form-select">
                    <option v-for="s in pickups" :key="s.uid" :value="s.uid">{{ stopLabel(s) }}</option>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label small mb-1">Delivered to</label>
                  <select v-model="parcel.dropoff_uid" class="form-select">
                    <option v-for="s in dropoffs" :key="s.uid" :value="s.uid">{{ stopLabel(s) }}</option>
                  </select>
                </div>
                <div class="col-md-5"><input v-model="parcel.description" class="form-control" placeholder="What is it? (e.g. documents, vase)" /></div>
                <div class="col-md-2"><input v-model="parcel.weight_kg" type="number" min="0" step="0.1" class="form-control" placeholder="Weight kg" /></div>
                <div class="col-md-3"><input v-model="parcel.declared_value" type="number" min="0" step="0.01" class="form-control" placeholder="Declared value" /></div>
                <div class="col-md-2 d-flex align-items-center">
                  <div class="form-check"><input :id="`fr-${parcel.uid}`" v-model="parcel.is_fragile" type="checkbox" class="form-check-input" /><label :for="`fr-${parcel.uid}`" class="form-check-label">Fragile</label></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="col-xl-4">
        <!-- Dispatch -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Dispatch</h6></div>
          <div class="card-body">
            <div class="form-check mb-2">
              <input id="d-pool" v-model="form.dispatch" type="radio" value="pool" class="form-check-input" />
              <label for="d-pool" class="form-check-label">Publish to pool <span class="text-muted small d-block">Nearby drivers can claim it.</span></label>
            </div>
            <div class="form-check mb-2">
              <input id="d-assign" v-model="form.dispatch" type="radio" value="assign" class="form-check-input" />
              <label for="d-assign" class="form-check-label">Assign to a driver now</label>
            </div>
            <div v-if="form.dispatch === 'assign'" class="mt-2">
              <input v-model="driverSearch" class="form-control form-control-sm mb-2" placeholder="Search drivers" @input="loadDrivers" />
              <select v-model="form.driver_id" class="form-select form-select-sm">
                <option value="">Select a driver…</option>
                <option v-for="d in drivers" :key="d.id" :value="d.id" :disabled="!d.has_capacity">
                  {{ d.name }} ({{ d.mobile }}) · {{ d.active_jobs }} active{{ d.has_capacity ? '' : ' · at limit' }}
                </option>
              </select>
              <div v-if="!drivers.length" class="small text-muted mt-1">No eligible drivers found.</div>
            </div>
          </div>
        </div>

        <!-- Payment & proof -->
        <div class="card border-0 shadow-sm mb-3">
          <div class="card-header"><h6 class="mb-0">Payment &amp; proof of delivery</h6></div>
          <div class="card-body">
            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label small mb-1">Pays</label>
                <select v-model="form.payer" class="form-select form-select-sm">
                  <option value="sender">Sender</option><option value="recipient">Recipient</option>
                </select>
              </div>
              <div class="col-6">
                <label class="form-label small mb-1">Method</label>
                <select v-model="form.payment_method" class="form-select form-select-sm">
                  <option value="cash">Cash</option><option value="wallet">Customer wallet</option>
                </select>
              </div>
            </div>
            <div class="form-check form-switch"><input id="pod-photo" v-model="form.pod_requirements.photo" type="checkbox" class="form-check-input" /><label for="pod-photo" class="form-check-label">Photo at drop-off</label></div>
            <div class="form-check form-switch"><input id="pod-otp" v-model="form.pod_requirements.otp" type="checkbox" class="form-check-input" /><label for="pod-otp" class="form-check-label">Delivery code from recipient</label></div>
            <div class="form-check form-switch"><input id="pod-sig" v-model="form.pod_requirements.signature" type="checkbox" class="form-check-input" /><label for="pod-sig" class="form-check-label">Recipient signature</label></div>
            <textarea v-model="form.notes" class="form-control mt-3" rows="2" placeholder="Notes for the driver / dispatcher"></textarea>
          </div>
        </div>

        <!-- Quote + submit -->
        <div class="card border-0 shadow-sm">
          <div class="card-body">
            <div v-if="formError" class="alert alert-danger py-2 small">{{ formError }}</div>

            <table v-if="quote" class="table table-sm mb-3">
              <tbody>
                <tr><td>Distance</td><td class="text-end">{{ quote.distance_km }} km</td></tr>
                <tr><td>Base fare</td><td class="text-end">{{ formatMoney(quote.base_fare) }}</td></tr>
                <tr><td>Distance</td><td class="text-end">{{ formatMoney(quote.distance_fare) }}</td></tr>
                <tr><td>Extra stops</td><td class="text-end">{{ formatMoney(quote.extra_stop_fare) }}</td></tr>
                <tr><td>Parcel size &amp; category</td><td class="text-end">{{ formatMoney(quote.size_fare) }}</td></tr>
                <tr v-if="quote.surcharge > 0"><td>Surcharge</td><td class="text-end">{{ formatMoney(quote.surcharge) }}</td></tr>
                <tr v-if="quote.service_tax > 0"><td>Tax</td><td class="text-end">{{ formatMoney(quote.service_tax) }}</td></tr>
                <tr class="fw-bold"><td>Total</td><td class="text-end">{{ formatMoney(quote.total_price) }}</td></tr>
                <tr class="text-muted"><td>Driver earns</td><td class="text-end">{{ formatMoney(quote.driver_amount) }}</td></tr>
              </tbody>
            </table>

            <div class="d-grid gap-2">
              <button class="btn btn-outline-primary" :disabled="quoting || saving" @click="getQuote">{{ quoting ? 'Pricing…' : 'Get price' }}</button>
              <button class="btn btn-primary" :disabled="saving || quoting" @click="submit">
                {{ saving ? 'Creating…' : form.dispatch === 'assign' ? 'Create & assign' : 'Create & publish' }}
              </button>
            </div>
            <div class="small text-muted mt-2">The price is calculated again on save, using the same rules.</div>
          </div>
        </div>
      </div>
    </div>
  </CourierLayout>
</template>
