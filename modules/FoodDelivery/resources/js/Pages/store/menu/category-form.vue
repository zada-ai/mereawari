<script>
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../../Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../Components/store-ui/SpFormField.vue';
import SpFormSection from '../../../Components/store-ui/SpFormSection.vue';
import SpFormActions from '../../../Components/store-ui/SpFormActions.vue';
import SpButton from '../../../Components/store-ui/SpButton.vue';
import SpSwitch from '../../../Components/store-ui/SpSwitch.vue';
import SpCard from '../../../Components/store-ui/SpCard.vue';

const basePath = '/food-delivery/store/menu';

export default {
  components: {
    StorePortalLayout, SpFormPageTemplate, SpFormField, SpFormSection, SpFormActions, SpButton, SpSwitch, SpCard,
  },
  props: {
    store: Object,
    category: { type: Object, default: null },
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const errors = ref({});
    const form = ref({
      name: props.category?.name ?? '',
      sort_order: props.category?.sort_order ?? 0,
      active: props.category?.active ?? true,
    });

    const handleSubmit = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      errors.value = {};
      try {
        const url = props.category?.id
          ? `${basePath}/categories/update/${props.category.id}`
          : `${basePath}/categories/store`;
        const response = await axios.post(url, form.value);
        Swal.fire('Saved', response.data.successMessage, 'success');
        router.get(basePath);
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Failed to save category', 'error');
      }
    };

    return { form, errors, handleSubmit, router, basePath };
  },
};
</script>

<template>
  <StorePortalLayout :title="category ? 'Edit category' : 'Add category'" :store-portal="storePortal" :app_for="app_for">
    <SpFormPageTemplate :title="category ? 'Edit category' : 'Add category'" @submit="handleSubmit">
      <SpCard>
        <SpFormSection>
          <div class="row g-3">
            <div class="col-md-6">
              <SpFormField label="Category name" required>
                <input v-model="form.name" type="text" class="sp-input" required />
              </SpFormField>
            </div>
            <div class="col-md-3">
              <SpFormField label="Sort order">
                <input v-model.number="form.sort_order" type="number" min="0" class="sp-input" />
              </SpFormField>
            </div>
            <div class="col-md-3 d-flex align-items-end">
              <SpSwitch v-model="form.active" label="Active" />
            </div>
          </div>
        </SpFormSection>
      </SpCard>

      <SpFormActions>
        <SpButton type="submit" variant="primary">Save</SpButton>
        <SpButton type="button" variant="secondary" @click="router.get(basePath)">Cancel</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>
  </StorePortalLayout>
</template>
