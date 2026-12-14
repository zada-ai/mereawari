<script>
import { Head, router } from '@inertiajs/vue3';
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import ImageUpload from '@/Components/ImageUpload.vue';
import { ref, computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormField.vue';
import SpFormSection from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormSection.vue';
import SpFormActions from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormActions.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpSwitch from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

export default {
  components: {
    PharmacyStorePortalLayout, Head, ImageUpload,
    SpFormPageTemplate, SpFormField, SpFormSection, SpFormActions, SpButton, SpSwitch, SpCard, SpAlert,
  },
  props: {
    store: Object,
    product: { type: Object, default: null },
    categories: Array,
    selectedCategoryId: Number,
    units: Array,
    app_for: String,
    storePortal: Object,
  },
  setup(props) {
    const errors = ref({});
    const imageFile = ref(null);
    const removeImage = ref(false);
    const basePath = computed(() => '/pharmacy-delivery/store/catalog');

    const form = ref({
      pharmacy_category_id: props.selectedCategoryId || props.categories[0]?.id || '',
      sku: props.product?.sku ?? '',
      name: props.product?.name ?? '',
      description: props.product?.description ?? '',
      unit_of_measure: props.product?.unit_of_measure ?? props.units[0],
      unit_value: props.product?.unit_value ?? 1,
      price: props.product?.price ?? 0,
      discount_price: props.product?.discount_price ?? '',
      stock_qty: props.product?.stock_qty ?? 0,
      generic_name: props.product?.generic_name ?? '',
      manufacturer: props.product?.manufacturer ?? '',
      strength: props.product?.strength ?? '',
      dosage_form: props.product?.dosage_form ?? '',
      pack_size: props.product?.pack_size ?? '',
      requires_prescription: props.product?.requires_prescription ?? false,
      is_returnable: props.product?.is_returnable ?? false,
      is_available: props.product?.is_available ?? true,
      sort_order: props.product?.sort_order ?? 0,
      active: props.product?.active ?? true,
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
      formData.append('pharmacy_category_id', form.value.pharmacy_category_id);
      formData.append('sku', form.value.sku);
      formData.append('name', form.value.name);
      formData.append('description', form.value.description ?? '');
      formData.append('unit_of_measure', form.value.unit_of_measure);
      formData.append('unit_value', form.value.unit_value);
      formData.append('price', form.value.price);
      if (form.value.discount_price !== '' && form.value.discount_price !== null) {
        formData.append('discount_price', form.value.discount_price);
      }
      formData.append('stock_qty', form.value.stock_qty);
      formData.append('generic_name', form.value.generic_name ?? '');
      formData.append('manufacturer', form.value.manufacturer ?? '');
      formData.append('strength', form.value.strength ?? '');
      formData.append('dosage_form', form.value.dosage_form ?? '');
      formData.append('pack_size', form.value.pack_size ?? '');
      formData.append('requires_prescription', form.value.requires_prescription ? '1' : '0');
      formData.append('sort_order', form.value.sort_order ?? 0);
      formData.append('is_returnable', form.value.is_returnable ? '1' : '0');
      formData.append('is_available', form.value.is_available ? '1' : '0');
      formData.append('active', form.value.active ? '1' : '0');
      if (imageFile.value) formData.append('image', imageFile.value);
      if (removeImage.value) formData.append('remove_image', '1');
      return formData;
    };

    const handleSubmit = async () => {

      errors.value = {};
      try {
        const url = props.product?.id
          ? `${basePath.value}/products/update/${props.product.id}`
          : `${basePath.value}/products/store`;

        const response = await axios.post(url, buildFormData(), {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        Swal.fire('Saved', response.data.successMessage, 'success');
        router.get(basePath.value);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          Swal.fire('Error', error.response?.data?.alertMessage || 'Failed to save product', 'error');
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
  <PharmacyStorePortalLayout :title="product ? 'Edit product' : 'Add product'" :store-portal="storePortal" :app_for="app_for">
    <Head :title="product ? 'Edit Product' : 'Add Product'" />
    <SpFormPageTemplate :title="product ? 'Edit product' : 'Add product'" :subtitle="`Branch: ${store.name}`" @submit="handleSubmit">
      <SpAlert v-if="!categories.length" variant="warning" title="No categories">
        Add a catalog category before creating products.
        <template #actions>
          <SpButton variant="primary" size="sm" @click="router.get(`${basePath}/categories/create`)">Create category</SpButton>
        </template>
      </SpAlert>

      <SpCard v-else>
        <div class="row g-3">
          <div class="col-md-6">
            <SpFormField label="Category" required :error="errors.pharmacy_category_id?.[0]">
              <select v-model="form.pharmacy_category_id" class="sp-select">
                <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
              </select>
            </SpFormField>
          </div>
          <div class="col-md-6">
            <SpFormField label="Product name" required :error="errors.name?.[0]">
              <input v-model="form.name" type="text" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="SKU" required :error="errors.sku?.[0]">
              <input v-model="form.sku" type="text" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-12">
            <SpFormField label="Description">
              <textarea v-model="form.description" class="sp-input" rows="2" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Generic name" :error="errors.generic_name?.[0]">
              <input v-model="form.generic_name" type="text" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Manufacturer" :error="errors.manufacturer?.[0]">
              <input v-model="form.manufacturer" type="text" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Strength" :error="errors.strength?.[0]">
              <input v-model="form.strength" type="text" class="sp-input" placeholder="e.g. 500mg" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Dosage form" :error="errors.dosage_form?.[0]">
              <input v-model="form.dosage_form" type="text" class="sp-input" placeholder="e.g. Tablet" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Pack size" :error="errors.pack_size?.[0]">
              <input v-model="form.pack_size" type="text" class="sp-input" placeholder="e.g. 10 tablets" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Unit">
              <select v-model="form.unit_of_measure" class="sp-select">
                <option v-for="unit in units" :key="unit" :value="unit">{{ unit }}</option>
              </select>
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Unit value" required :error="errors.unit_value?.[0]">
              <input v-model.number="form.unit_value" type="number" min="0.01" step="0.01" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Price (₹)" required :error="errors.price?.[0]">
              <input v-model.number="form.price" type="number" min="0" step="0.01" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Discount price (₹)" :error="errors.discount_price?.[0]">
              <input v-model.number="form.discount_price" type="number" min="0" step="0.01" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Stock qty" required :error="errors.stock_qty?.[0]">
              <input v-model.number="form.stock_qty" type="number" min="0" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3">
            <SpFormField label="Sort order">
              <input v-model.number="form.sort_order" type="number" min="0" class="sp-input" />
            </SpFormField>
          </div>
          <div class="col-md-3 d-flex align-items-end">
            <SpSwitch v-model="form.requires_prescription" label="Requires prescription" />
          </div>
          <div class="col-md-3 d-flex align-items-end">
            <SpSwitch v-model="form.is_returnable" label="Returnable" />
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
                :initial-image-url="product?.image_url || ''"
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
        <SpButton type="button" variant="secondary" @click="router.get(basePath)">Cancel</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>
  </PharmacyStorePortalLayout>
</template>
