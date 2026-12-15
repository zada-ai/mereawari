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
    item: { type: Object, default: null },
    categories: Array,
    selectedCategoryId: Number,
    app_for: String,
  },
  setup(props) {
    const errors = ref({});
    const imageFile = ref(null);
    const removeImage = ref(false);
    const basePath = computed(() => `/food-delivery/admin/stores/${props.store.id}/menu`);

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
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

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
  <Layout>
    <Head :title="item ? 'Edit Menu Item' : 'Add Menu Item'" />
    <PageHeader :title="item ? 'Edit Menu Item' : 'Add Menu Item'" pageTitle="Food Delivery" />

    <BCard>
      <BCardBody>
        <p class="text-muted mb-3">
          Branch: <strong>{{ store.name }}</strong>
        </p>

        <div v-if="!categories.length" class="alert alert-warning">
          Add a menu category before creating items.
          <a href="#" class="alert-link" @click.prevent="router.get(`${basePath}/categories/create`)">Create category</a>
        </div>

        <form v-else @submit.prevent="handleSubmit">
          <BRow class="g-3">
            <BCol md="6">
              <label class="form-label">Category <span class="text-danger">*</span></label>
              <select
                v-model="form.food_menu_category_id"
                class="form-select"
                :class="{ 'is-invalid': errors.food_menu_category_id }"
              >
                <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
              </select>
              <div v-if="errors.food_menu_category_id" class="invalid-feedback">{{ errors.food_menu_category_id[0] }}</div>
            </BCol>
            <BCol md="6">
              <label class="form-label">Item name <span class="text-danger">*</span></label>
              <input v-model="form.name" type="text" class="form-control" :class="{ 'is-invalid': errors.name }" />
              <div v-if="errors.name" class="invalid-feedback">{{ errors.name[0] }}</div>
            </BCol>
            <BCol cols="12">
              <label class="form-label">Description</label>
              <textarea v-model="form.description" class="form-control" rows="2"></textarea>
            </BCol>
            <BCol md="4">
              <label class="form-label">Base price (₹) <span class="text-danger">*</span></label>
              <input
                v-model.number="form.base_price"
                type="number"
                min="0"
                step="0.01"
                class="form-control"
                :class="{ 'is-invalid': errors.base_price }"
              />
              <div v-if="errors.base_price" class="invalid-feedback">{{ errors.base_price[0] }}</div>
            </BCol>
            <BCol md="4">
              <label class="form-label">Food type</label>
              <select v-model="form.food_type" class="form-select">
                <option value="veg">Veg</option>
                <option value="non_veg">Non-veg</option>
                <option value="egg">Egg</option>
              </select>
            </BCol>
            <BCol md="4">
              <label class="form-label">Prep time (mins)</label>
              <input v-model.number="form.preparation_time_mins" type="number" min="1" class="form-control" />
            </BCol>
            <BCol md="3">
              <label class="form-label">Sort order</label>
              <input v-model.number="form.sort_order" type="number" min="0" class="form-control" />
            </BCol>
            <BCol md="3" class="d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="item-available" v-model="form.is_available" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="item-available">Available</label>
              </div>
            </BCol>
            <BCol md="3" class="d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="item-active" v-model="form.active" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="item-active">Active</label>
              </div>
            </BCol>
            <BCol cols="12" md="6">
              <label class="form-label">Image</label>
              <ImageUpload
                :initial-image-url="item?.image_url || ''"
                aspect-ratio="1 / 1"
                @image-selected="handleImageSelected"
                @image-removed="handleImageRemoved"
              />
            </BCol>
          </BRow>

          <div class="d-flex flex-wrap gap-2 mt-4">
            <BButton type="submit" variant="primary">Save</BButton>
            <BButton
              v-if="item?.id"
              type="button"
              variant="soft-info"
              @click="router.get(`${basePath}/items/${item.id}/customize`)"
            >
              Variants &amp; add-ons
            </BButton>
            <BButton type="button" variant="light" @click="router.get(basePath)">Cancel</BButton>
          </div>
        </form>
      </BCardBody>
    </BCard>
  </Layout>
</template>
