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
    tag: { type: Object, default: null },
    app_for: String,
  },
  setup(props) {
    const errors = ref({});
    const imageFile = ref(null);
    const removeImage = ref(false);
    const basePath = '/pharmacy-delivery/admin/store-tags';

    const form = ref({
      name: props.tag?.name ?? '',
      sort_order: props.tag?.sort_order ?? 0,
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
        if (imageFile.value) formData.append('image', imageFile.value);
        if (removeImage.value) formData.append('remove_image', '1');

        const url = props.tag?.id
          ? `${basePath}/update/${props.tag.id}`
          : `${basePath}/store`;

        const response = await axios.post(url, formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });
        Swal.fire('Saved', response.data.successMessage, 'success');
        router.get(basePath);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          Swal.fire('Error', error.response?.data?.alertMessage || 'Failed to save store tag', 'error');
        }
      }
    };

    return { form, errors, basePath, handleSubmit, handleImageSelected, handleImageRemoved, router };
  },
};
</script>

<template>
  <Layout>
    <Head :title="tag ? 'Edit Store Tag' : 'Add Store Tag'" />
    <PageHeader :title="tag ? 'Edit Store Tag' : 'Add Store Tag'" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/store-tags" />

    <div class="card">
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Name</label>
            <input v-model="form.name" class="form-control" />
            <div class="text-danger small" v-if="errors.name">{{ errors.name[0] }}</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Sort order</label>
            <input v-model="form.sort_order" type="number" class="form-control" />
          </div>

          <div class="col-md-6">
            <label class="form-label">Image</label>
            <ImageUpload
              :initial-image-url="tag?.image_url"
              @image-selected="handleImageSelected"
              @image-removed="handleImageRemoved"
            />
          </div>

          <div class="col-12">
            <button class="btn btn-primary" @click="handleSubmit">Save Store Tag</button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
