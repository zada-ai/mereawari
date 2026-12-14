<script>
import { Head, router } from '@inertiajs/vue3';
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import ImageUpload from '@/Components/ImageUpload.vue';
import { ref, computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../../Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../Components/store-ui/SpFormField.vue';
import SpFormSection from '../../../Components/store-ui/SpFormSection.vue';
import SpFormActions from '../../../Components/store-ui/SpFormActions.vue';
import SpButton from '../../../Components/store-ui/SpButton.vue';
import SpSwitch from '../../../Components/store-ui/SpSwitch.vue';
import SpCard from '../../../Components/store-ui/SpCard.vue';
import SpAlert from '../../../Components/store-ui/SpAlert.vue';

export default {
  components: {
    StorePortalLayout, Head, ImageUpload,
    SpFormPageTemplate, SpFormField, SpFormSection, SpFormActions, SpButton, SpSwitch, SpCard, SpAlert,
  },
  props: {
    store: Object,
    item: { type: Object, default: null },
    categories: Array,
    selectedCategoryId: Number,
    app_for: String,
    storePortal: Object,
  },
  setup(props) {
    const errors = ref({});
    const imageFile = ref(null);
    const removeImage = ref(false);
    const basePath = computed(() => '/food-delivery/store/menu');

    const form = ref({
      food_menu_category_id: props.selectedCategoryId || props.categories[0]?.id || '',
      name: props.item?.name ?? '',
      description: props.item?.description ?? '',
      base_price: props.item?.base_price ?? 0,
      food_type: props.item?.food_type ?? 'veg',
      is_available: props.item?.is_available ?? true,
      preparation_time_mins: props.item?.preparation_time_mins ?? '',
      sort_order: props.item?.sort_order ?? 0,
      active: props.item?.active ?? true,
    });

    const handleImageSelected = (file) => {
      imageFile.value = file;
      removeImage.value = false;
    };

    const handleImageRemoved = () => {
      imageFile.value = null;
      removeImage.value = true;
    };

    const buildFormData = () => {
      const formData = new FormData();
      formData.append('food_menu_category_id', form.value.food_menu_category_id);
      formData.append('name', form.value.name);
      formData.append('description', form.value.description ?? '');
      formData.append('base_price', form.value.base_price);
      formData.append('food_type', form.value.food_type);
      formData.append('sort_order', form.value.sort_order ?? 0);
      formData.append('is_available', form.value.is_available ? '1' : '0');
      formData.append('active', form.value.active ? '1' : '0');
      if (form.value.preparation_time_mins) {
        formData.append('preparation_time_mins', form.value.preparation_time_mins);
      }
      if (imageFile.value) formData.append('image', imageFile.value);
      if (removeImage.value) formData.append('remove_image', '1');
      return formData;
    };

    const handleSubmit = async () => {

      errors.value = {};
      try {
        const url = props.item?.id
          ? `${basePath.value}/items/update/${props.item.id}`
          : `${basePath.value}/items/store`;

        const response = await axios.post(url, buildFormData(), {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        if (!props.item?.id && response.data.customizeUrl) {
          const result = await Swal.fire({
            title: 'Item created',
            text: 'Add size variants or toppings now?',
            icon: 'success',
            showCancelButton: true,
            confirmButtonText: 'Customize',
            cancelButtonText: 'Back to menu',
          });
          router.get(result.isConfirmed ? response.data.customizeUrl : basePath.value);
          return;
        }
        Swal.fire('Saved', response.data.successMessage, 'success');
        router.get(basePath.value);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          Swal.fire('Error', error.response?.data?.alertMessage || 'Failed to save item', 'error');
        }
      }
    };

    return {
      form,
      errors,
      basePath,
      handleSubmit,
      handleImageSelected,
      handleImageRemoved,
      router,
    };
  },
};
</script>

<template>
  <StorePortalLayout :title="item ? 'Edit menu item' : 'Add menu item'" :store-portal="storePortal" :app_for="app_for">
    <Head :title="item ? 'Edit Menu Item' : 'Add Menu Item'" />
    <SpFormPageTemplate :title="item ? 'Edit menu item' : 'Add menu item'" :subtitle="`Branch: ${store.name}`" @submit="handleSubmit">
      <SpAlert v-if="!categories.length" variant="warning" title="No categories">
        Add a menu category before creating items.
        <template #actions>
          <SpButton variant="primary" size="sm" @click="router.get(`${basePath}/categories/create`)">Create category</SpButton>
        </template>
      </SpAlert>

      <SpCard v-else>
        <div class="row g-3">
          <div class="col-md-6">
            <SpFormField label="Category" required :error="errors.food_menu_category_id?.[0]">
              <select v-model="form.food_menu_category_id" class="sp-select">
                <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
              </select>
            </SpFormField>
          </div>
          <div class="col-md-6">
            <SpFormField label="Item name" required :error="errors.name?.[0]">
              <input v-model="form.name" type="text" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-12">
            <SpFormField label="Description">
              <textarea v-model="form.description" class="sp-input" rows="2" />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Base price (₹)" required :error="errors.base_price?.[0]">
              <input v-model.number="form.base_price" type="number" min="0" step="0.01" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Food type">
              <select v-model="form.food_type" class="sp-select">
                <option value="veg">Veg</option>
                <option value="non_veg">Non-veg</option>
                <option value="egg">Egg</option>
              </select>
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Prep time (mins)">
              <input v-model.number="form.preparation_time_mins" type="number" min="1" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Sort order">
              <input v-model.number="form.sort_order" type="number" min="0" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3 d-flex align-items-end">
            <SpSwitch v-model="form.is_available" label="Available" />
          </div>
          <div class="col-md-3 d-flex align-items-end">
            <SpSwitch v-model="form.active" label="Active" />
          </div>
          <div class="col-12 col-md-6">
            <SpFormField label="Image">
              <ImageUpload
                :initial-image-url="item?.image_url || ''"
                aspect-ratio="1 / 1"
                @image-selected="handleImageSelected"
                @image-removed="handleImageRemoved"
              />
            </SpFormField>
          </div>
        </div>
      </SpCard>

      <SpFormActions v-if="categories.length">
        <SpButton type="submit" variant="primary">Save</SpButton>
        <SpButton
          v-if="item?.id"
          type="button"
          variant="secondary"
          @click="router.get(`${basePath}/items/${item.id}/customize`)"
        >
          Variants &amp; add-ons
        </SpButton>
        <SpButton type="button" variant="secondary" @click="router.get(basePath)">Cancel</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>
  </StorePortalLayout>
</template>
