<script>
import PharmacyStorePortalLayout from '../../Components/PharmacyStorePortalLayout.vue';
import StoreOpeningHours, { normalizeOpeningHours } from '../../../../../FoodDelivery/resources/js/Components/StoreOpeningHours.vue';
import { ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormField.vue';
import SpFormActions from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormActions.vue';
import SpButton from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpSwitch from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpAlert from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

export default {
  components: {
    PharmacyStorePortalLayout, StoreOpeningHours,
    SpFormPageTemplate, SpFormField, SpFormActions, SpButton, SpSwitch, SpCard, SpAlert,
  },
  props: {
    store: Object,
    openingHours: Array,
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const form = ref({
      name: props.store?.name || '',
      description: props.store?.description || '',
      address: props.store?.address || '',
      city: props.store?.city || '',
      postal_code: props.store?.postal_code || '',
      delivery_radius_km: props.store?.delivery_radius_km ?? 8,
      minimum_order_value: props.store?.minimum_order_value ?? 149,
      delivery_fee_type: props.store?.delivery_fee_type || 'flat',
      delivery_fee_flat: props.store?.delivery_fee_flat ?? 29,
      preparation_time_mins: props.store?.preparation_time_mins ?? 30,
      is_open: props.store?.is_open ?? true,
      auto_accept_orders: props.store?.auto_accept_orders ?? false,
    });
    const hours = ref(normalizeOpeningHours(props.openingHours));

    const submit = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      const payload = { ...form.value, opening_hours: hours.value };
      const response = await axios.post('/pharmacy-delivery/store/profile', payload);
      Swal.fire('Saved', response.data.successMessage, 'success');
    };

    return { form, hours, submit };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Branch profile" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.currentStore" variant="info" title="No branch selected">
      Select a branch first.
    </SpAlert>

    <SpFormPageTemplate v-else title="Branch profile" subtitle="Update your pharmacy branch details" @submit="submit">
      <SpCard>
        <div class="row g-3">
          <div class="col-md-6">
            <SpFormField label="Store name" required>
              <input v-model="form.name" type="text" class="sp-input" required />
            </SpFormField>
          </div>
          <div class="col-md-6">
            <SpFormField label="City">
              <input v-model="form.city" type="text" class="sp-input" />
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
            <SpFormField label="Postal code">
              <input v-model="form.postal_code" type="text" class="sp-input" />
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
          <div class="col-md-6">
            <SpFormField label="Delivery fee (₹)">
              <input v-model.number="form.delivery_fee_flat" type="number" min="0" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-6">
            <SpFormField label="Prep time (mins)">
              <input v-model.number="form.preparation_time_mins" type="number" min="1" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-12">
            <StoreOpeningHours v-model="hours" />
          </div>
          <div class="col-12">
            <SpSwitch v-model="form.is_open" label="Store open for orders" />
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
  </PharmacyStorePortalLayout>
</template>
