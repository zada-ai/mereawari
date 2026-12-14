<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { router } from '@inertiajs/vue3';
import ImageUpload from '@/Components/ImageUpload.vue';
import { ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormField.vue';
import SpFormSection from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormSection.vue';
import SpFormActions from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormActions.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpSwitch from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

const basePath = '/pharmacy-delivery/store/catalog';

export default {
  components: {
    PharmacyStorePortalLayout, ImageUpload, SpFormPageTemplate, SpFormField, SpFormSection, SpFormActions, SpButton, SpSwitch, SpCard,
  },
  props: {
    store: Object,
    category: { type: Object, default: null },
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const errors = ref({});
    const imageFile = ref(null);
    const removeImage = ref(false);
    const form = ref({
      name: props.category?.name ?? '',
      sort_order: props.category?.sort_order ?? 0,
      active: props.category?.active ?? true,
    });

    const handleImageSelected = (file) => {
      imageFile.value = file;
      removeImage.value = false;
    };

    const handleImageRemoved = () => {
      imageFile.value = null;
      removeImage.value = true;
    };

    const handleSubmit = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      errors.value = {};
      try {
        const formData = new FormData();
        formData.append('name', form.value.name);
        formData.append('sort_order', form.value.sort_order ?? 0);
        formData.append('active', form.value.active ? '1' : '0');
        if (imageFile.value) formData.append('image', imageFile.value);
        if (removeImage.value) formData.append('remove_image', '1');

        const url = props.category?.id
          ? `${basePath}/categories/update/${props.category.id}`
          : `${basePath}/categories/store`;

        const response = await axios.post(url, formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        Swal.fire('Saved', response.data.successMessage, 'success');
        router.get(basePath);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          Swal.fire('Error', error.response?.data?.alertMessage || 'Failed to save category', 'error');
        }
      }
    };

    return { form, errors, handleSubmit, handleImageSelected, handleImageRemoved, router, basePath };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout :title="category ? 'Edit category' : 'Add category'" :store-portal="storePortal" :app_for="app_for">
    <SpFormPageTemplate :title="category ? 'Edit category' : 'Add category'" :subtitle="`Branch: ${store.name}`" @submit="handleSubmit">
      <SpCard>
        <SpFormSection>
          <div class="row g-3">
            <div class="col-md-6">
              <SpFormField label="Category name" required :error="errors.name?.[0]">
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
            <div class="col-12 col-md-6">
              <SpFormField label="Image">
                <ImageUpload
                  :initial-image-url="category?.image_url || ''"
                  aspect-ratio="1 / 1"
                  @image-selected="handleImageSelected"
                  @image-removed="handleImageRemoved"
                />
              </SpFormField>
            </div>
          </div>
        </SpFormSection>
      </SpCard>

      <SpFormActions>
        <SpButton type="submit" variant="primary">Save</SpButton>
        <SpButton type="button" variant="secondary" @click="router.get(basePath)">Cancel</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>
  </PharmacyStorePortalLayout>
</template>
