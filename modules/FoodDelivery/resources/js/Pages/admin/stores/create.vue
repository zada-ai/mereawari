<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import ImageUpload from '@/Components/ImageUpload.vue';
import StoreLocationPicker from '@/Components/StoreLocationPicker.vue';
import Multiselect from '@vueform/multiselect';
import '@vueform/multiselect/themes/default.css';
import { ref, watch } from 'vue';
import axios from 'axios';
import StoreOpeningHours, { defaultOpeningHours, normalizeOpeningHours } from '../../../Components/StoreOpeningHours.vue';

export default {
  components: { Layout, PageHeader, Head, ImageUpload, Multiselect, StoreOpeningHours, StoreLocationPicker },
  props: {
    store: Object,
    owners: Array,
    serviceLocations: [Array, Object],
    cuisines: Array,
    selectedOwnerId: Number,
    app_for: String,
    googleMapKey: String,
  },
  setup(props) {
    const zones = ref([]);
    const logoFile = ref(null);
    const bannerFile = ref(null);
    const removeLogo = ref(false);
    const removeBanner = ref(false);
    const errors = ref({});
    const successMessage = ref('');
    const alertMessage = ref('');

    const locations = Array.isArray(props.serviceLocations)
      ? props.serviceLocations
      : Object.values(props.serviceLocations || {});

    const cuisineOptions = (props.cuisines || []).map((c) => ({ value: c.id, label: c.name }));
    const ownerOptions = (props.owners || []).map((o) => ({ value: o.id, label: o.label }));

    const form = ref({
      user_id: props.store?.user_id || props.selectedOwnerId || null,
      name: props.store?.name || '',
      branch_code: props.store?.branch_code || '',
      service_location_id: props.store?.service_location_id || null,
      zone_id: props.store?.zone_id || null,
      description: props.store?.description || '',
      phone: props.store?.phone || '',
      email: props.store?.email || '',
      address: props.store?.address || '',
      landmark: props.store?.landmark || '',
      latitude: props.store?.latitude || '',
      longitude: props.store?.longitude || '',
      postal_code: props.store?.postal_code || '',
      city: props.store?.city || '',
      is_veg_only: props.store?.is_veg_only || false,
      delivery_fee_type: props.store?.delivery_fee_type || 'flat',
      delivery_fee_flat: props.store?.delivery_fee_flat ?? '',
      delivery_fee_per_km: props.store?.delivery_fee_per_km ?? '',
      delivery_fee_base_distance: props.store?.delivery_fee_base_distance ?? 0,
      delivery_radius_km: props.store?.delivery_radius_km ?? '',
      minimum_order_value: props.store?.minimum_order_value ?? '',
      preparation_time_mins: props.store?.preparation_time_mins ?? 30,
      auto_accept_orders: props.store?.auto_accept_orders || false,
      accepts_scheduled_orders: props.store?.accepts_scheduled_orders || false,
      is_open: props.store?.is_open ?? true,
      admin_commission: props.store?.admin_commission ?? '',
      commission_type: props.store?.commission_type != null && props.store?.commission_type !== ''
        ? String(props.store.commission_type)
        : '',
      cuisine_ids: props.store?.cuisine_ids || [],
    });

    const openingHours = ref(
      props.store?.opening_hours
        ? normalizeOpeningHours(props.store.opening_hours)
        : defaultOpeningHours()
    );

    const loadZones = async (serviceLocationId) => {
      if (!serviceLocationId) {
        zones.value = [];
        return;
      }
      const response = await axios.get('/food-delivery/admin/stores/zones', {
        params: { service_location_id: serviceLocationId },
      });
      zones.value = response.data.zones || [];
    };

    watch(
      () => form.value.service_location_id,
      (id) => {
        loadZones(id);
        if (!props.store) form.value.zone_id = null;
      },
      { immediate: true }
    );

    const buildFormData = () => {
      const formData = new FormData();
      Object.entries(form.value).forEach(([key, value]) => {
        if (key === 'cuisine_ids') {
          value.forEach((id) => formData.append('cuisine_ids[]', id));
        } else if (typeof value === 'boolean') {
          formData.append(key, value ? '1' : '0');
        } else if (value !== null && value !== '') {
          formData.append(key, value);
        }
      });
      if (logoFile.value) formData.append('logo', logoFile.value);
      if (bannerFile.value) formData.append('banner', bannerFile.value);
      if (removeLogo.value) formData.append('remove_logo', '1');
      if (removeBanner.value) formData.append('remove_banner', '1');
      openingHours.value.forEach((day, index) => {
        formData.append(`opening_hours[${index}][day_of_week]`, day.day_of_week);
        formData.append(`opening_hours[${index}][open_time]`, day.is_closed ? '' : day.open_time);
        formData.append(`opening_hours[${index}][close_time]`, day.is_closed ? '' : day.close_time);
        formData.append(`opening_hours[${index}][is_closed]`, day.is_closed ? '1' : '0');
      });
      return formData;
    };

    const onPlaceSelected = (place) => {
      if (place.address) form.value.address = place.address;
      if (place.city) form.value.city = place.city;
      if (place.postalCode) form.value.postal_code = place.postalCode;
    };

    const handleSubmit = async () => {
      errors.value = {};
      if (!form.value.cuisine_ids?.length) {
        errors.value.cuisine_ids = ['Select at least one cuisine.'];
        return;
      }
      try {
        const url = props.store?.id
          ? `/food-delivery/admin/stores/update/${props.store.id}`
          : '/food-delivery/admin/stores/store';
        const response = await axios.post(url, buildFormData(), {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        if (response.status === 201) {
          successMessage.value = response.data.successMessage;
          setTimeout(() => router.get('/food-delivery/admin/stores'), 800);
        }
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          alertMessage.value = 'Failed to save branch.';
        }
      }
    };

    return {
      form, openingHours, zones, locations, cuisineOptions, ownerOptions, errors, successMessage, alertMessage, handleSubmit,
      onPlaceSelected,
      logoFile, bannerFile, removeLogo, removeBanner,
      onLogoSelected: (f) => { logoFile.value = f; removeLogo.value = false; },
      onLogoRemoved: () => { logoFile.value = null; removeLogo.value = true; },
      onBannerSelected: (f) => { bannerFile.value = f; removeBanner.value = false; },
      onBannerRemoved: () => { bannerFile.value = null; removeBanner.value = true; },
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="store ? 'Edit Branch' : 'Add Branch'" />
    <PageHeader
      :title="store ? 'Edit Restaurant Branch' : 'Add Restaurant Branch'"
      pageTitle="Restaurants"
      pageLink="/food-delivery/admin/stores"
    />

    <BCard>
      <BCardBody>
        <form @submit.prevent="handleSubmit">
          <h6 class="text-muted mb-3">Owner & identity</h6>
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Store owner <span class="text-danger">*</span></label>
              <Multiselect v-model="form.user_id" :options="ownerOptions" :searchable="true" placeholder="Select owner" />
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Branch name <span class="text-danger">*</span></label>
              <input v-model="form.name" type="text" class="form-control" />
              <span v-for="(e, i) in errors.name || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Branch code</label>
              <input v-model="form.branch_code" type="text" class="form-control" />
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Cuisines <span class="text-danger">*</span></label>
              <Multiselect v-model="form.cuisine_ids" mode="multiple" :options="cuisineOptions" :searchable="true" />
              <span v-for="(e, i) in errors.cuisine_ids || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
          </div>

          <h6 class="text-muted mb-3 mt-2">Location</h6>
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Service location <span class="text-danger">*</span></label>
              <select v-model="form.service_location_id" class="form-select">
                <option :value="null" disabled>Select location</option>
                <option v-for="loc in locations" :key="loc.id" :value="loc.id">{{ loc.name }}</option>
              </select>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Zone</label>
              <select v-model="form.zone_id" class="form-select">
                <option :value="null">None</option>
                <option v-for="zone in zones" :key="zone.id" :value="zone.id">{{ zone.name }}</option>
              </select>
            </div>
            <div class="col-12 mb-3">
              <label class="form-label">Address <span class="text-danger">*</span></label>
              <textarea v-model="form.address" class="form-control" rows="2"></textarea>
            </div>
            <div class="col-12 mb-3">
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
            <div class="col-md-4 mb-3">
              <label class="form-label">City</label>
              <input v-model="form.city" type="text" class="form-control" />
            </div>
          </div>

          <h6 class="text-muted mb-3 mt-2">Opening hours &amp; operations</h6>
          <div class="row mb-3">
            <div class="col-12 mb-3">
              <StoreOpeningHours v-model="openingHours" />
              <span v-for="(e, i) in errors['opening_hours.0.open_time'] || []" :key="i" class="text-danger d-block">{{ e }}</span>
            </div>
            <div class="col-md-4 mb-3 d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="is_open" v-model="form.is_open" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="is_open">
                  Open for orders now
                  <small class="text-muted d-block">Manual override — turn off to close temporarily</small>
                </label>
              </div>
            </div>
          </div>
          <div class="row">
            <div class="col-md-4 mb-3">
              <label class="form-label">Delivery fee type</label>
              <select v-model="form.delivery_fee_type" class="form-select">
                <option value="flat">Flat</option>
                <option value="distance">Distance</option>
                <option value="both">Both</option>
              </select>
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label">Flat fee</label>
              <input v-model="form.delivery_fee_flat" type="number" min="0" step="0.01" class="form-control" />
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label">Per km fee</label>
              <input v-model="form.delivery_fee_per_km" type="number" min="0" step="0.01" class="form-control" />
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label">Delivery radius (km)</label>
              <input v-model="form.delivery_radius_km" type="number" min="0" step="0.1" class="form-control" />
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label">Min. order value</label>
              <input v-model="form.minimum_order_value" type="number" min="0" step="0.01" class="form-control" />
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label">Prep time (mins)</label>
              <input v-model.number="form.preparation_time_mins" type="number" min="1" class="form-control" />
            </div>
            <div class="col-md-4 mb-3 d-flex align-items-end gap-3">
              <div class="form-check">
                <input id="is_veg_only" v-model="form.is_veg_only" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="is_veg_only">Veg only</label>
              </div>
              <div class="form-check">
                <input id="auto_accept" v-model="form.auto_accept_orders" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="auto_accept">Auto-accept orders</label>
              </div>
              <div class="form-check">
                <input id="scheduled" v-model="form.accepts_scheduled_orders" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="scheduled">Accepts scheduled orders</label>
              </div>
            </div>
          </div>

          <h6 class="text-muted mb-3 mt-2">Commission</h6>
          <div class="row">
            <div class="col-md-4 mb-3">
              <label class="form-label" for="commission_type">Commission type</label>
              <select id="commission_type" v-model="form.commission_type" class="form-select">
                <option value="">Use global default</option>
                <option value="1">Percentage</option>
                <option value="0">Fixed amount</option>
              </select>
              <small class="text-muted">Leave blank to use Food Delivery settings.</small>
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label" for="admin_commission">Admin commission</label>
              <input
                id="admin_commission"
                v-model="form.admin_commission"
                type="number"
                min="0"
                step="any"
                class="form-control"
                placeholder="Default from settings"
              />
              <span v-for="(e, i) in errors.admin_commission || []" :key="i" class="text-danger d-block">{{ e }}</span>
            </div>
          </div>

          <h6 class="text-muted mb-3 mt-2">Images</h6>
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Logo</label>
              <ImageUpload :initial-image-url="store?.logo_url || ''" aspect-ratio="1 / 1" @image-selected="onLogoSelected" @image-removed="onLogoRemoved" />
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Banner</label>
              <ImageUpload :initial-image-url="store?.banner_url || ''" aspect-ratio="16 / 9" @image-selected="onBannerSelected" @image-removed="onBannerRemoved" />
            </div>
          </div>

          <div class="text-end">
            <button type="submit" class="btn btn-primary">{{ store ? 'Update' : 'Save' }}</button>
          </div>
        </form>
      </BCardBody>
    </BCard>

    <div v-if="successMessage" class="custom-alert alert alert-success">{{ successMessage }}</div>
    <div v-if="alertMessage" class="custom-alert alert alert-danger">{{ alertMessage }}</div>
  </Layout>
</template>

<style scoped>
.custom-alert { position: fixed; top: 90px; right: 20px; z-index: 1050; max-width: 500px; }
</style>
