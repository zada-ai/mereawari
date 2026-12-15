<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import StoreLocationPicker from '@/Components/StoreLocationPicker.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

export default {
  components: { Layout, PageHeader, Head, StoreLocationPicker },
  props: {
    owners: { type: Array, default: () => [] },
    serviceLocations: { type: Array, default: () => [] },
    selectedOwnerId: { type: [Number, String], default: null },
    tags: { type: Array, default: () => [] },
    store: { type: Object, default: null },
    googleMapKey: { type: String, default: '' },
  },
  data() {
    const s = this.store;
    return {
      dayNames: DAY_NAMES,
      zones: [],
      saving: false,
      errors: {},
      form: {
        user_id: s?.user_id ?? this.selectedOwnerId ?? '',
        name: s?.name ?? '',
        branch_code: s?.branch_code ?? '',
        service_location_id: s?.service_location_id ?? '',
        zone_id: s?.zone_id ?? '',
        description: s?.description ?? '',
        address: s?.address ?? '',
        latitude: s?.latitude ?? '',
        longitude: s?.longitude ?? '',
        postal_code: s?.postal_code ?? '',
        city: s?.city ?? '',
        delivery_radius_km: s?.delivery_radius_km ?? 10,
        minimum_order_value: s?.minimum_order_value ?? 100,
        delivery_fee_type: s?.delivery_fee_type ?? 'flat',
        delivery_fee_flat: s?.delivery_fee_flat ?? 40,
        preparation_time_mins: s?.preparation_time_mins ?? 20,
        auto_accept_orders: !!s?.auto_accept_orders,
        is_open: s?.is_open ?? true,
        admin_commission: s?.admin_commission ?? '',
        commission_type: s?.commission_type != null && s?.commission_type !== ''
          ? String(s.commission_type)
          : '',
        opening_hours:
          s?.opening_hours ??
          Array.from({ length: 7 }, (_, day_of_week) => ({ day_of_week, opens_at: '09:00', closes_at: '21:00', is_closed: false })),
        tag_ids: s?.tag_ids ?? [],
      },
    };
  },
  mounted() {
    if (this.form.service_location_id) {
      this.loadZones();
    }
  },
  methods: {
    onPlaceSelected(place) {
      if (place.address) this.form.address = place.address;
      if (place.city) this.form.city = place.city;
      if (place.postalCode) this.form.postal_code = place.postalCode;
    },
    loadZones() {
      if (!this.form.service_location_id) return;
      axios
        .get('/pharmacy-delivery/admin/stores/zones', { params: { service_location_id: this.form.service_location_id } })
        .then((res) => {
          this.zones = res.data.zones || [];
        });
    },
    submit() {
      this.saving = true;
      this.errors = {};

      const url = this.store
        ? `/pharmacy-delivery/admin/stores/update/${this.store.id}`
        : '/pharmacy-delivery/admin/stores/store';

      axios
        .post(url, this.form)
        .then(() => {
          Swal.fire('Saved', 'Pharmacy branch saved successfully.', 'success').then(() => {
            router.visit('/pharmacy-delivery/admin/stores');
          });
        })
        .catch((err) => {
          this.errors = err.response?.data?.errors || {};
          Swal.fire('Error', err.response?.data?.message || 'Could not save branch.', 'error');
        })
        .finally(() => {
          this.saving = false;
        });
    },
  },
};
</script>

<template>
  <Layout>
    <Head :title="store ? 'Edit Branch' : 'New Branch'" />
    <PageHeader :title="store ? 'Edit Branch' : 'New Branch'" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/stores" />

    <div class="card">
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">Owner</label>
            <select v-model="form.user_id" class="form-select">
              <option value="">Select owner</option>
              <option v-for="owner in owners" :key="owner.id" :value="owner.id">{{ owner.label }}</option>
            </select>
            <div class="text-danger small" v-if="errors.user_id">{{ errors.user_id[0] }}</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Branch name</label>
            <input v-model="form.name" class="form-control" />
            <div class="text-danger small" v-if="errors.name">{{ errors.name[0] }}</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Branch code</label>
            <input v-model="form.branch_code" class="form-control" />
          </div>

          <div class="col-md-4">
            <label class="form-label">Service location</label>
            <select v-model="form.service_location_id" class="form-select" @change="loadZones">
              <option value="">Select location</option>
              <option v-for="loc in serviceLocations" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
            </select>
            <div class="text-danger small" v-if="errors.service_location_id">{{ errors.service_location_id[0] }}</div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Zone</label>
            <select v-model="form.zone_id" class="form-select">
              <option value="">Select zone</option>
              <option v-for="zone in zones" :key="zone.id" :value="zone.id">{{ zone.name }}</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">City</label>
            <input v-model="form.city" class="form-control" />
          </div>

          <div class="col-12">
            <label class="form-label">Address</label>
            <textarea v-model="form.address" class="form-control" rows="2"></textarea>
            <div class="text-danger small" v-if="errors.address">{{ errors.address[0] }}</div>
          </div>

          <div class="col-12">
            <label class="form-label">Location</label>
            <StoreLocationPicker
              :google-map-key="googleMapKey"
              v-model:latitude="form.latitude"
              v-model:longitude="form.longitude"
              @place-selected="onPlaceSelected"
            />
            <small class="text-muted d-block mt-1" v-if="form.latitude && form.longitude">
              {{ form.latitude }}, {{ form.longitude }}
            </small>
          </div>

          <div class="col-md-3">
            <label class="form-label">Postal code</label>
            <input v-model="form.postal_code" class="form-control" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Delivery radius (km)</label>
            <input v-model="form.delivery_radius_km" type="number" class="form-control" />
          </div>

          <div class="col-md-3">
            <label class="form-label">Min order value</label>
            <input v-model="form.minimum_order_value" type="number" class="form-control" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Delivery fee (flat)</label>
            <input v-model="form.delivery_fee_flat" type="number" class="form-control" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Prep time (mins)</label>
            <input v-model="form.preparation_time_mins" type="number" class="form-control" />
          </div>
          <div class="col-md-3 d-flex align-items-end gap-3">
            <div class="form-check">
              <input v-model="form.auto_accept_orders" type="checkbox" class="form-check-input" id="autoAccept" />
              <label class="form-check-label" for="autoAccept">Auto-accept</label>
            </div>
            <div class="form-check">
              <input v-model="form.is_open" type="checkbox" class="form-check-input" id="isOpen" />
              <label class="form-check-label" for="isOpen">Open</label>
            </div>
          </div>

          <div class="col-md-4">
            <label class="form-label">Commission type</label>
            <select v-model="form.commission_type" class="form-select">
              <option value="">Use global default</option>
              <option value="1">Percentage</option>
              <option value="0">Fixed amount</option>
            </select>
            <small class="text-muted">Leave as-is to use Pharmacy settings.</small>
          </div>
          <div class="col-md-4">
            <label class="form-label">Admin commission</label>
            <input v-model="form.admin_commission" type="number" min="0" step="any" class="form-control" placeholder="Default from settings" />
            <div class="text-danger small" v-if="errors.admin_commission">{{ errors.admin_commission[0] }}</div>
          </div>

          <div class="col-12">
            <label class="form-label">Store tags</label>
            <div class="d-flex flex-wrap gap-3">
              <div v-for="tag in tags" :key="tag.id" class="form-check">
                <input
                  :id="`tag-${tag.id}`"
                  type="checkbox"
                  class="form-check-input"
                  :value="tag.id"
                  v-model="form.tag_ids"
                />
                <label class="form-check-label" :for="`tag-${tag.id}`">{{ tag.name }}</label>
              </div>
              <span v-if="!tags.length" class="text-muted small">No store tags yet — add some under Pharmacy &gt; Store Tags.</span>
            </div>
          </div>

          <div class="col-12">
            <label class="form-label">Opening hours</label>
            <table class="table table-sm">
              <thead>
                <tr><th>Day</th><th>Closed</th><th>Opens</th><th>Closes</th></tr>
              </thead>
              <tbody>
                <tr v-for="(day, idx) in form.opening_hours" :key="idx">
                  <td>{{ dayNames[day.day_of_week] }}</td>
                  <td><input type="checkbox" v-model="day.is_closed" /></td>
                  <td><input type="time" v-model="day.opens_at" class="form-control form-control-sm" :disabled="day.is_closed" /></td>
                  <td><input type="time" v-model="day.closes_at" class="form-control form-control-sm" :disabled="day.is_closed" /></td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="col-12">
            <button class="btn btn-primary" :disabled="saving" @click="submit">Save Branch</button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
