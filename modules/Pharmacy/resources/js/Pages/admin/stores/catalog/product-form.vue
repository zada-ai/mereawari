<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import ImageUpload from '@/Components/ImageUpload.vue';
import { ref, computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, ImageUpload },
  props: {
    store: Object,
    product: { type: Object, default: null },
    categories: Array,
    selectedCategoryId: Number,
    units: Array,
    app_for: String,
  },
  setup(props) {
    const errors = ref({});
    const imageFile = ref(null);
    const removeImage = ref(false);
    const basePath = computed(() => `/pharmacy-delivery/admin/stores/${props.store.id}/catalog`);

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
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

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
  <Layout>
    <Head :title="product ? 'Edit Product' : 'Add Product'" />
    <PageHeader :title="product ? 'Edit Product' : 'Add Product'" pageTitle="Pharmacy" />

    <div class="card">
      <div class="card-body">
        <p class="text-muted mb-3">
          Branch: <strong>{{ store.name }}</strong>
        </p>

        <div v-if="!categories.length" class="alert alert-warning">
          Add a catalog category before creating products.
          <a href="#" class="alert-link" @click.prevent="router.get(`${basePath}/categories/create`)">Create category</a>
        </div>

        <form v-else @submit.prevent="handleSubmit">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Category <span class="text-danger">*</span></label>
              <select
                v-model="form.pharmacy_category_id"
                class="form-select"
                :class="{ 'is-invalid': errors.pharmacy_category_id }"
              >
                <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
              </select>
              <div v-if="errors.pharmacy_category_id" class="invalid-feedback">{{ errors.pharmacy_category_id[0] }}</div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Product name <span class="text-danger">*</span></label>
              <input v-model="form.name" type="text" class="form-control" :class="{ 'is-invalid': errors.name }" />
              <div v-if="errors.name" class="invalid-feedback">{{ errors.name[0] }}</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">SKU <span class="text-danger">*</span></label>
              <input v-model="form.sku" type="text" class="form-control" :class="{ 'is-invalid': errors.sku }" />
              <div v-if="errors.sku" class="invalid-feedback">{{ errors.sku[0] }}</div>
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea v-model="form.description" class="form-control" rows="2"></textarea>
            </div>
            <div class="col-md-3">
              <label class="form-label">Generic name</label>
              <input v-model="form.generic_name" type="text" class="form-control" :class="{ 'is-invalid': errors.generic_name }" />
              <div v-if="errors.generic_name" class="invalid-feedback">{{ errors.generic_name[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Manufacturer</label>
              <input v-model="form.manufacturer" type="text" class="form-control" :class="{ 'is-invalid': errors.manufacturer }" />
              <div v-if="errors.manufacturer" class="invalid-feedback">{{ errors.manufacturer[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Strength</label>
              <input v-model="form.strength" type="text" class="form-control" placeholder="e.g. 500mg" :class="{ 'is-invalid': errors.strength }" />
              <div v-if="errors.strength" class="invalid-feedback">{{ errors.strength[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Dosage form</label>
              <input v-model="form.dosage_form" type="text" class="form-control" placeholder="e.g. Tablet" :class="{ 'is-invalid': errors.dosage_form }" />
              <div v-if="errors.dosage_form" class="invalid-feedback">{{ errors.dosage_form[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Pack size</label>
              <input v-model="form.pack_size" type="text" class="form-control" placeholder="e.g. 10 tablets" :class="{ 'is-invalid': errors.pack_size }" />
              <div v-if="errors.pack_size" class="invalid-feedback">{{ errors.pack_size[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Unit</label>
              <select v-model="form.unit_of_measure" class="form-select">
                <option v-for="unit in units" :key="unit" :value="unit">{{ unit }}</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Unit value <span class="text-danger">*</span></label>
              <input v-model.number="form.unit_value" type="number" min="0.01" step="0.01" class="form-control" :class="{ 'is-invalid': errors.unit_value }" />
              <div v-if="errors.unit_value" class="invalid-feedback">{{ errors.unit_value[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Price (₹) <span class="text-danger">*</span></label>
              <input v-model.number="form.price" type="number" min="0" step="0.01" class="form-control" :class="{ 'is-invalid': errors.price }" />
              <div v-if="errors.price" class="invalid-feedback">{{ errors.price[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Discount price (₹)</label>
              <input v-model.number="form.discount_price" type="number" min="0" step="0.01" class="form-control" :class="{ 'is-invalid': errors.discount_price }" />
              <div v-if="errors.discount_price" class="invalid-feedback">{{ errors.discount_price[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Stock qty <span class="text-danger">*</span></label>
              <input v-model.number="form.stock_qty" type="number" min="0" class="form-control" :class="{ 'is-invalid': errors.stock_qty }" />
              <div v-if="errors.stock_qty" class="invalid-feedback">{{ errors.stock_qty[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Sort order</label>
              <input v-model.number="form.sort_order" type="number" min="0" class="form-control" />
            </div>
            <div class="col-md-3 d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="product-requires-prescription" v-model="form.requires_prescription" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="product-requires-prescription">Requires prescription</label>
              </div>
            </div>
            <div class="col-md-3 d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="product-returnable" v-model="form.is_returnable" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="product-returnable">Returnable</label>
              </div>
            </div>
            <div class="col-md-3 d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="product-available" v-model="form.is_available" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="product-available">Available</label>
              </div>
            </div>
            <div class="col-md-3 d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="product-active" v-model="form.active" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="product-active">Active</label>
              </div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Image</label>
              <ImageUpload
                :initial-image-url="product?.image_url || ''"
                aspect-ratio="1 / 1"
                @image-selected="handleImageSelected"
                @image-removed="handleImageRemoved"
              />
            </div>
          </div>

          <div class="d-flex flex-wrap gap-2 mt-4">
            <button type="submit" class="btn btn-primary">Save</button>
            <button type="button" class="btn btn-light" @click="router.get(basePath)">Cancel</button>
          </div>
        </form>
      </div>
    </div>
  </Layout>
</template>
