<script>
import StorePortalLayout from '../../Components/StorePortalLayout.vue';
import StoreOpeningHours, { normalizeOpeningHours } from '../../Components/StoreOpeningHours.vue';
import FoodPayoutHelp from '../../Components/FoodPayoutHelp.vue';
import Multiselect from '@vueform/multiselect';
import '@vueform/multiselect/themes/default.css';
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../Components/store-ui/SpFormField.vue';
import SpFormSection from '../../Components/store-ui/SpFormSection.vue';
import SpFormActions from '../../Components/store-ui/SpFormActions.vue';
import SpButton from '../../Components/store-ui/SpButton.vue';
import SpSwitch from '../../Components/store-ui/SpSwitch.vue';
import SpCard from '../../Components/store-ui/SpCard.vue';
import SpAlert from '../../Components/store-ui/SpAlert.vue';

export default {
  components: {
    StorePortalLayout, StoreOpeningHours, Multiselect, FoodPayoutHelp,
    SpFormPageTemplate, SpFormField, SpFormSection, SpFormActions, SpButton, SpSwitch, SpCard, SpAlert,
  },
  props: {
    store: Object,
    openingHours: Array,
    cuisines: Array,
    storePortal: Object,
    app_for: String,
    payoutInfo: Object,
  },
  setup(props) {
    const cuisineOptions = (props.cuisines || []).map((c) => ({ value: c.id, label: c.name }));
    const form = ref({
      name: props.store?.name || '',
      description: props.store?.description || '',
      phone: props.store?.phone || '',
      email: props.store?.email || '',
      address: props.store?.address || '',
      landmark: props.store?.landmark || '',
      city: props.store?.city || '',
      is_veg_only: props.store?.is_veg_only || false,
      delivery_radius_km: props.store?.delivery_radius_km ?? 8,
      minimum_order_value: props.store?.minimum_order_value ?? 149,
      delivery_fee_type: props.store?.delivery_fee_type || 'flat',
      delivery_fee_flat: props.store?.delivery_fee_flat ?? 29,
      preparation_time_mins: props.store?.preparation_time_mins ?? 30,
      is_open: props.store?.is_open ?? true,
      auto_accept_orders: props.store?.auto_accept_orders ?? false,
      cuisine_ids: (props.store?.cuisines || []).map((c) => c.id),
    });
    const hours = ref(normalizeOpeningHours(props.openingHours));

    const payoutMethods = ref(props.payoutInfo?.methods || []);
    const selectedMethodId = ref(
      props.payoutInfo?.food_store_payout_method_id
        || (payoutMethods.value.length === 1 ? payoutMethods.value[0]?.id : null)
        || null,
    );
    const payoutFieldValues = ref({});

    const syncPayoutFields = (methodId) => {
      const method = payoutMethods.value.find((m) => m.id === methodId);
      const values = {};
      (method?.fields || []).forEach((field) => {
        values[field.input_field_name] = field.value || '';
      });
      payoutFieldValues.value = values;
    };

    watch(
      selectedMethodId,
      (methodId) => {
        if (methodId) syncPayoutFields(methodId);
      },
      { immediate: true },
    );

    const selectedMethod = computed(() =>
      payoutMethods.value.find((m) => m.id === selectedMethodId.value) || null,
    );

    const submit = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      const payload = { ...form.value, opening_hours: hours.value };
      const response = await axios.post('/food-delivery/store/profile', payload);
      Swal.fire('Saved', response.data.successMessage, 'success');
    };

    const savePayoutInfo = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      if (!selectedMethodId.value) {
        Swal.fire('Error', 'Select a payout method first.', 'error');
        return;
      }

      try {
        const payload = {
          method_id: selectedMethodId.value,
          ...payoutFieldValues.value,
        };
        const response = await axios.post('/food-delivery/store/payout-info', payload);
        payoutMethods.value = response.data.payout?.methods || payoutMethods.value;
        selectedMethodId.value = response.data.payout?.food_store_payout_method_id || selectedMethodId.value;
        syncPayoutFields(selectedMethodId.value);
        Swal.fire('Saved', response.data.successMessage, 'success');
      } catch (e) {
        const message = e.response?.data?.message
          || Object.values(e.response?.data?.errors || {}).flat().join(' ')
          || 'Unable to save payout details.';
        Swal.fire('Error', message, 'error');
      }
    };

    const formatMethodLabel = (name) =>
      String(name || '').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

    return {
      form,
      hours,
      cuisineOptions,
      submit,
      payoutMethods,
      selectedMethodId,
      payoutFieldValues,
      selectedMethod,
      savePayoutInfo,
      formatMethodLabel,
    };
  },
};
</script>

<template>
  <StorePortalLayout title="Branch profile" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.currentStore" variant="info" title="No branch selected">
      Select a branch first.
    </SpAlert>

    <SpFormPageTemplate v-else title="Branch profile" subtitle="Update your restaurant branch details" @submit="submit">
      <SpCard>
        <div class="row g-3">
          <div class="col-md-6">
            <SpFormField label="Restaurant name" required>
              <input v-model="form.name" type="text" class="sp-input" required />
            </SpFormField>
          </div>
          <div class="col-md-6">
            <SpFormField label="Phone">
              <input v-model="form.phone" type="text" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-12">
            <SpFormField label="Description">
              <textarea v-model="form.description" class="sp-input" rows="2" />
            </SpFormField>
          </div>
          <div class="col-12">
            <SpFormField label="Address" required>
              <input v-model="form.address" type="text" class="sp-input" required />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Delivery radius (km)">
              <input v-model.number="form.delivery_radius_km" type="number" min="0" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Minimum order (₹)">
              <input v-model.number="form.minimum_order_value" type="number" min="0" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Prep time (mins)">
              <input v-model.number="form.preparation_time_mins" type="number" min="1" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-12">
            <SpFormField label="Cuisines">
              <Multiselect v-model="form.cuisine_ids" mode="tags" :options="cuisineOptions" :searchable="true" />
            </SpFormField>
          </div>
          <div class="col-12">
            <StoreOpeningHours v-model="hours" />
          </div>
          <div class="col-12">
            <SpSwitch v-model="form.is_open" label="Restaurant open for orders" />
          </div>
          <div class="col-12">
            <SpSwitch v-model="form.auto_accept_orders" label="Auto-accept new orders" />
            <p class="sp-caption mt-1 mb-0">When on, COD and wallet orders are accepted automatically (also after online payment settles).</p>
          </div>
        </div>
      </SpCard>

      <SpFormActions>
        <SpButton type="submit" variant="primary">Save profile</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>

    <SpCard v-if="storePortal.canEditPayout && payoutInfo && storePortal.currentStore" class="mt-3">
      <div class="sp-section-title mb-2">Payout details</div>
      <FoodPayoutHelp context="storeProfile" />
      <p class="sp-caption mb-3">Choose how this branch receives scheduled payouts.</p>

      <SpAlert v-if="!payoutMethods.length" variant="info" title="No payout methods">
        Admin has not configured any payout methods yet.
      </SpAlert>

      <template v-else>
        <div v-if="payoutMethods.length > 1" class="mb-3">
          <SpFormField label="Preferred payout method">
            <div class="d-flex flex-wrap gap-2">
              <label
                v-for="method in payoutMethods"
                :key="method.id"
                class="sp-btn sp-btn--sm"
                :class="selectedMethodId === method.id ? 'sp-btn--primary' : 'sp-btn--secondary'"
              >
                <input v-model="selectedMethodId" class="d-none" type="radio" :value="method.id" />
                {{ formatMethodLabel(method.method_name) }}
              </label>
            </div>
          </SpFormField>
        </div>

        <div v-if="selectedMethod" class="row g-3">
          <div v-for="field in selectedMethod.fields" :key="field.id" class="col-md-6">
            <SpFormField :label="formatMethodLabel(field.input_field_name)" :required="field.is_required">
              <input
                v-model="payoutFieldValues[field.input_field_name]"
                :type="field.input_field_type === 'number' ? 'number' : field.input_field_type === 'email' ? 'email' : 'text'"
                class="sp-input"
                :placeholder="field.placeholder || ''"
              />
            </SpFormField>
          </div>
          <div class="col-12">
            <SpButton type="button" variant="primary" @click="savePayoutInfo">Save payout details</SpButton>
          </div>
        </div>
      </template>
    </SpCard>
  </StorePortalLayout>
</template>
