<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import EcommercePayoutHelp from '../../Components/EcommercePayoutHelp.vue';
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormField.vue';
import SpFormSection from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormSection.vue';
import SpFormActions from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormActions.vue';
import SpButton from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpAlert from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

export default {
  components: {
    EcommerceStorePortalLayout, EcommercePayoutHelp, SpFormPageTemplate, SpFormField, SpFormSection, SpFormActions, SpButton, SpCard, SpAlert,
  },
  props: {
    payout: Object,
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const payoutMethods = ref(props.payout?.methods || []);
    const selectedMethodId = ref(
      props.payout?.food_store_payout_method_id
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

    const formatMethodLabel = (name) =>
      String(name || '').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());

    const handleSubmit = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      if (!selectedMethodId.value) {
        Swal.fire('Error', 'Select a payout method first.', 'error');
        return;
      }

      try {
        const payload = { method_id: selectedMethodId.value, ...payoutFieldValues.value };
        const response = await axios.post('/ecommerce/store/payout', payload);
        payoutMethods.value = response.data.payout?.methods || payoutMethods.value;
        selectedMethodId.value = response.data.payout?.food_store_payout_method_id || selectedMethodId.value;
        syncPayoutFields(selectedMethodId.value);
        Swal.fire('Saved', response.data.successMessage, 'success');
      } catch (error) {
        const message = error.response?.data?.message
          || Object.values(error.response?.data?.errors || {}).flat().join(' ')
          || error.response?.data?.alertMessage
          || 'Unable to save payout details.';
        Swal.fire('Error', message, 'error');
      }
    };

    return {
      payoutMethods, selectedMethodId, payoutFieldValues, selectedMethod, formatMethodLabel, handleSubmit,
    };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Payout" :store-portal="storePortal" :app_for="app_for">
    <SpFormPageTemplate title="Payout details" subtitle="Choose how this branch receives scheduled payouts" @submit="handleSubmit">
      <EcommercePayoutHelp context="storePayout" />

      <SpCard>
        <SpFormSection>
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
            </div>
          </template>
        </SpFormSection>
      </SpCard>

      <SpFormActions v-if="selectedMethod">
        <SpButton type="submit" variant="primary">Save</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>
  </EcommerceStorePortalLayout>
</template>
