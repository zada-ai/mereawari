<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head },
  props: {
    document: { type: Object, default: null },
    basePath: { type: String, required: true },
    title: { type: String, required: true },
  },
  setup(props) {
    const form = ref({
      name: props.document?.name || '',
      has_expiry_date: props.document?.has_expiry_date ? '1' : '0',
      has_identify_number: props.document?.has_identify_number ? '1' : '0',
      identify_number_locale_key: props.document?.identify_number_locale_key || '',
      image_type: props.document?.image_type || '',
      document_name_front: props.document?.document_name_front || '',
      document_name_back: props.document?.document_name_back || '',
      is_editable: props.document?.is_editable !== false,
      is_required: props.document?.is_required !== false,
    });
    const errors = ref({});
    const successMessage = ref('');
    const alertMessage = ref('');

    const handleSubmit = async () => {
      errors.value = {};
      if (!form.value.name || !form.value.image_type) {
        errors.value.name = !form.value.name ? ['Name is required.'] : undefined;
        errors.value.image_type = !form.value.image_type ? ['Image type is required.'] : undefined;
        return;
      }

      try {
        const payload = {
          ...form.value,
          has_expiry_date: form.value.has_expiry_date === '1',
          has_identify_number: form.value.has_identify_number === '1',
        };
        const url = props.document?.id
          ? `${props.basePath}/update/${props.document.id}`
          : `${props.basePath}/store`;
        const response = await axios.post(url, payload);
        if (response.status === 201) {
          successMessage.value = response.data.successMessage;
          setTimeout(() => router.get(props.basePath), 800);
        }
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          alertMessage.value = 'Failed to save document.';
        }
      }
    };

    return { form, errors, successMessage, alertMessage, handleSubmit };
  },
};
</script>

<template>
  <Layout>
    <Head :title="document ? `Edit ${title}` : `Add ${title}`" />
    <PageHeader
      :title="document ? `Edit ${title}` : `Add ${title}`"
      :pageTitle="title"
      :pageLink="basePath"
    />

    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <form @submit.prevent="handleSubmit">
              <div class="row">
                <div class="col-md-6 mb-3">
                  <label class="form-label">Document name <span class="text-danger">*</span></label>
                  <input v-model="form.name" type="text" class="form-control" />
                  <span v-for="(e, i) in errors.name || []" :key="i" class="text-danger">{{ e }}</span>
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">Image type <span class="text-danger">*</span></label>
                  <select v-model="form.image_type" class="form-select">
                    <option disabled value="">Select</option>
                    <option value="front">Front only</option>
                    <option value="front_and_back">Front & back</option>
                  </select>
                </div>
                <div v-if="form.image_type === 'front_and_back'" class="col-md-6 mb-3">
                  <label class="form-label">Front label</label>
                  <input v-model="form.document_name_front" type="text" class="form-control" />
                </div>
                <div v-if="form.image_type === 'front_and_back'" class="col-md-6 mb-3">
                  <label class="form-label">Back label</label>
                  <input v-model="form.document_name_back" type="text" class="form-control" />
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">Has expiry date</label>
                  <select v-model="form.has_expiry_date" class="form-select">
                    <option value="1">Yes</option>
                    <option value="0">No</option>
                  </select>
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">Has ID number</label>
                  <select v-model="form.has_identify_number" class="form-select">
                    <option value="1">Yes</option>
                    <option value="0">No</option>
                  </select>
                </div>
                <div v-if="form.has_identify_number === '1'" class="col-md-6 mb-3">
                  <label class="form-label">ID number label</label>
                  <input v-model="form.identify_number_locale_key" type="text" class="form-control" />
                </div>
                <div class="col-md-3 mb-3">
                  <div class="form-check mt-4">
                    <input id="is_editable" v-model="form.is_editable" class="form-check-input" type="checkbox" />
                    <label class="form-check-label" for="is_editable">Editable after upload</label>
                  </div>
                </div>
                <div class="col-md-3 mb-3">
                  <div class="form-check mt-4">
                    <input id="is_required" v-model="form.is_required" class="form-check-input" type="checkbox" />
                    <label class="form-check-label" for="is_required">Required</label>
                  </div>
                </div>
                <div class="col-12 text-end">
                  <button type="submit" class="btn btn-primary">{{ document ? 'Update' : 'Save' }}</button>
                </div>
              </div>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show">
      <div class="alert-content">{{ successMessage }}</div>
    </div>
    <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show">
      <div class="alert-content">{{ alertMessage }}</div>
    </div>
  </Layout>
</template>

<style scoped>
.custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 20px;
  z-index: 1050;
}
</style>
