<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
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
    EcommerceStorePortalLayout, StoreOpeningHours,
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
      handling_fee: props.store?.handling_fee ?? 0,
      free_shipping_threshold: props.store?.free_shipping_threshold ?? '',
      preparation_time_mins: props.store?.preparation_time_mins ?? 240,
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
      const response = await axios.post('/ecommerce/store/profile', payload);
      Swal.fire('Saved', response.data.successMessage, 'success');
    };

    return { form, hours, submit };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Branch profile" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.currentStore" variant="info" title="No branch selected">
      Select a branch first.
    </SpAlert>

    <SpFormPageTemplate v-else title="Branch profile" subtitle="Update your ecommerce branch details" @submit="submit">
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
            <SpFormField label="Handling fee (₹)">
              <input v-model.number="form.handling_fee" type="number" min="0" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Free shipping above (₹)">
              <input v-model="form.free_shipping_threshold" type="number" min="0" class="sp-input" placeholder="Never" />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Packing time (mins)">
              <input v-model.number="form.preparation_time_mins" type="number" min="1" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-12">
            <StoreOpeningHours v-model="hours" />
          </div>
          <div class="col-12">
            <SpSwitch v-model="form.is_open" label="Accepting orders" />
          </div>
          <div class="col-12">
            <SpSwitch v-model="form.auto_accept_orders" label="Confirm new orders automatically" />
            <p class="sp-caption mt-1 mb-0">When on, new orders are confirmed for you as soon as payment is settled.</p>
          </div>
        </div>
      </SpCard>

      <SpFormActions>
        <SpButton type="submit" variant="primary">Save profile</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>
  </EcommerceStorePortalLayout>
</template>
