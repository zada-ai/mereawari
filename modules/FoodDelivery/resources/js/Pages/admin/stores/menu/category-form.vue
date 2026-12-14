<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: {
    store: Object,
    category: { type: Object, default: null },
    app_for: String,
  },
  setup(props) {
    const errors = ref({});
    const basePath = computed(() => `/food-delivery/admin/stores/${props.store.id}/menu`);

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
          ? `${basePath.value}/categories/update/${props.category.id}`
          : `${basePath.value}/categories/store`;

        const response = await axios.post(url, form.value);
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

    return { form, errors, basePath, handleSubmit, router };
  },
};
</script>

<template>
  <Layout>
    <Head :title="category ? 'Edit Category' : 'Add Category'" />
    <PageHeader :title="category ? 'Edit Category' : 'Add Category'" pageTitle="Food Delivery" />

    <BCard>
      <BCardBody>
        <p class="text-muted mb-3">
          Branch: <strong>{{ store.name }}</strong>
        </p>

        <form @submit.prevent="handleSubmit">
          <BRow class="g-3">
            <BCol md="6">
              <label class="form-label">Category name <span class="text-danger">*</span></label>
              <input v-model="form.name" type="text" class="form-control" :class="{ 'is-invalid': errors.name }" />
              <div v-if="errors.name" class="invalid-feedback">{{ errors.name[0] }}</div>
            </BCol>
            <BCol md="3">
              <label class="form-label">Sort order</label>
              <input v-model.number="form.sort_order" type="number" min="0" class="form-control" />
            </BCol>
            <BCol md="3" class="d-flex align-items-end">
              <div class="form-check form-switch">
                <input id="cat-active" v-model="form.active" class="form-check-input" type="checkbox" />
                <label class="form-check-label" for="cat-active">Active</label>
              </div>
            </BCol>
          </BRow>

          <div class="d-flex gap-2 mt-4">
            <BButton type="submit" variant="primary">Save</BButton>
            <BButton type="button" variant="light" @click="router.get(basePath)">Cancel</BButton>
          </div>
        </form>
      </BCardBody>
    </BCard>
  </Layout>
</template>
