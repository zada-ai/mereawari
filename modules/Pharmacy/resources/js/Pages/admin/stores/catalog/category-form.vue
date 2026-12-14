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
    category: { type: Object, default: null },
    app_for: String,
  },
  setup(props) {
    const errors = ref({});
    const imageFile = ref(null);
    const removeImage = ref(false);
    const basePath = computed(() => `/pharmacy-delivery/admin/stores/${props.store.id}/catalog`);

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
          ? `${basePath.value}/categories/update/${props.category.id}`
          : `${basePath.value}/categories/store`;

        const response = await axios.post(url, formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        Swal.fire('Saved', response.data.successMessage, 'success');
        router.get(basePath.value);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          Swal.fire('Error', error.response?.data?.alertMessage || 'Failed to save category', 'error');
        }
      }
    };

    return { form, errors, basePath, handleSubmit, handleImageSelected, handleImageRemoved, router };
  },
};
</script>

<template>
  <Layout>
    <Head :title="category ? 'Edit Category' : 'Add Category'" />
    <PageHeader :title="category ? 'Edit Category' : 'Add Category'" pageTitle="Pharmacy" />

    <div class="card">
      <div class="card-body">
        <p class="text-muted mb-3">
          Branch: <strong>{{ store.name }}</strong>
        </p>

        <form @submit.prevent="handleSubmit">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Category name <span class="text-danger">*</span></label>
              <input v-model="form.name" type="text" class="form-control" :class="{ 'is-invalid': errors.name }" />
              <div v-if="errors.name" class="invalid-feedback">{{ errors.name[0] }}</div>
            </div>
            <div class="col-md-3">
              <label class="form-label">Sort order</label>
              <input v-model.number="form.sort_order" type="number" min="0" class="form-control" />
            </div>
            <div class="col-md-3 d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="cat-active" v-model="form.active" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="cat-active">Active</label>
              </div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label">Image</label>
              <ImageUpload
                :initial-image-url="category?.image_url || ''"
                aspect-ratio="1 / 1"
                @image-selected="handleImageSelected"
                @image-removed="handleImageRemoved"
              />
            </div>
          </div>

          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary">Save</button>
            <button type="button" class="btn btn-light" @click="router.get(basePath)">Cancel</button>
          </div>
        </form>
      </div>
    </div>
  </Layout>
</template>
