<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import ImageUpload from '@/Components/ImageUpload.vue';
import flatPickr from 'vue-flatpickr-component';
import 'flatpickr/dist/flatpickr.css';
import { ref } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head, ImageUpload, flatPickr },
  props: {
    entityId: { type: Number, required: true },
    entity: { type: Object, required: true },
    document: { type: Object, required: true },
    uploaded: { type: Object, default: null },
    basePath: { type: String, required: true },
    backLink: { type: String, required: true },
    pageTitle: { type: String, required: true },
    entityLabel: { type: String, required: true },
    app_for: String,
    embedded: {
      type: Boolean,
      default: false,
    },
  },
  setup(props) {
    const form = ref({
      identify_number: props.uploaded?.identify_number || '',
      expiry_date: props.uploaded?.expiry_date || '',
    });
    const imageFile = ref(null);
    const backImageFile = ref(null);
    const errors = ref({});
    const alertMessage = ref('');

    const rangeDateconfig = { dateFormat: 'Y-m-d', minDate: 'today' };

    const handleSubmit = async () => {
      if (props.app_for === 'demo') {
        alertMessage.value = 'Not authorised in demo mode.';
        return;
      }

      errors.value = {};
      if (!imageFile.value) {
        errors.value.image = ['Front image is required.'];
      }
      if (props.document.image_type === 'front_and_back' && !backImageFile.value && !props.uploaded?.back_image) {
        errors.value.back_image = ['Back image is required.'];
      }
      if (props.document.has_identify_number && !form.value.identify_number) {
        errors.value.identify_number = ['ID number is required.'];
      }
      if (props.document.has_expiry_date && !form.value.expiry_date) {
        errors.value.expiry_date = ['Expiry date is required.'];
      }
      if (Object.keys(errors.value).length) return;

      const formData = new FormData();
      formData.append('identify_number', form.value.identify_number || '');
      formData.append('expiry_date', form.value.expiry_date || '');
      formData.append('image', imageFile.value);
      if (backImageFile.value) {
        formData.append('back_image', backImageFile.value);
      }

      try {
        const uploadUrl = props.basePath.includes('/food-delivery/store/documents/')
          ? `${props.basePath}/upload/${props.document.id}`
          : `${props.basePath}/${props.entityId}/documents/upload/${props.document.id}`;
        const listUrl = props.basePath.includes('/food-delivery/store/documents/')
          ? props.basePath
          : `${props.basePath}/${props.entityId}/documents`;

        await axios.post(
          uploadUrl,
          formData,
          { headers: { 'Content-Type': 'multipart/form-data' } }
        );
        router.get(listUrl);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else {
          alertMessage.value = 'Failed to upload document.';
        }
      }
    };

    return {
      form, imageFile, backImageFile, errors, alertMessage, rangeDateconfig, handleSubmit, router,
      onImageSelected: (f) => { imageFile.value = f; },
      onBackImageSelected: (f) => { backImageFile.value = f; },
      listPath: props.basePath.includes('/food-delivery/store/documents/')
        ? props.basePath
        : `${props.basePath}/${props.entityId}/documents`,
    };
  },
};
</script>

<template>
  <Layout v-if="!embedded">
    <Head :title="`Upload — ${document.name}`" />
    <PageHeader
      :title="`Upload: ${document.name}`"
      :pageTitle="`${entityLabel} — Documents`"
      :pageLink="`${basePath}/${entityId}/documents`"
    />

    <BCard>
      <BCardBody>
        <form @submit.prevent="handleSubmit">
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Document</label>
              <input type="text" class="form-control" :value="document.name" readonly />
            </div>
            <div v-if="document.has_identify_number" class="col-md-6 mb-3">
              <label class="form-label">ID number <span class="text-danger">*</span></label>
              <input v-model="form.identify_number" type="text" class="form-control" />
              <span v-for="(e, i) in errors.identify_number || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div v-if="document.has_expiry_date" class="col-md-6 mb-3">
              <label class="form-label">Expiry date <span class="text-danger">*</span></label>
              <flat-pickr v-model="form.expiry_date" class="form-control" :config="rangeDateconfig" placeholder="Select date" />
              <span v-for="(e, i) in errors.expiry_date || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">
                {{ document.image_type === 'front_and_back' ? (document.document_name_front || 'Front') : 'Document image' }}
                <span class="text-danger">*</span>
              </label>
              <ImageUpload
                :initial-image-url="uploaded?.image || ''"
                aspect-ratio="1 / 1"
                @image-selected="onImageSelected"
              />
              <span v-for="(e, i) in errors.image || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div v-if="document.image_type === 'front_and_back'" class="col-md-6 mb-3">
              <label class="form-label">
                {{ document.document_name_back || 'Back' }}
                <span class="text-danger">*</span>
              </label>
              <ImageUpload
                :initial-image-url="uploaded?.back_image || ''"
                aspect-ratio="1 / 1"
                @image-selected="onBackImageSelected"
              />
              <span v-for="(e, i) in errors.back_image || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div class="col-12 text-end">
              <button type="button" class="btn btn-light me-2" @click="router.get(listPath)">Cancel</button>
              <button type="submit" class="btn btn-primary">Save</button>
            </div>
          </div>
        </form>
      </BCardBody>
    </BCard>

    <div v-if="alertMessage" class="custom-alert alert alert-danger">{{ alertMessage }}</div>
  </Layout>

  <div v-else>
    <BCard>
      <BCardBody>
        <form @submit.prevent="handleSubmit">
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Document</label>
              <input type="text" class="form-control" :value="document.name" readonly />
            </div>
            <div v-if="document.has_identify_number" class="col-md-6 mb-3">
              <label class="form-label">ID number <span class="text-danger">*</span></label>
              <input v-model="form.identify_number" type="text" class="form-control" />
            </div>
            <div v-if="document.has_expiry_date" class="col-md-6 mb-3">
              <label class="form-label">Expiry date <span class="text-danger">*</span></label>
              <flat-pickr v-model="form.expiry_date" class="form-control" :config="rangeDateconfig" placeholder="Select date" />
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Document image <span class="text-danger">*</span></label>
              <ImageUpload :initial-image-url="uploaded?.image || ''" aspect-ratio="1 / 1" @image-selected="onImageSelected" />
            </div>
            <div v-if="document.image_type === 'front_and_back'" class="col-md-6 mb-3">
              <label class="form-label">Back image <span class="text-danger">*</span></label>
              <ImageUpload :initial-image-url="uploaded?.back_image || ''" aspect-ratio="1 / 1" @image-selected="onBackImageSelected" />
            </div>
            <div class="col-12 text-end">
              <button type="button" class="btn btn-light me-2" @click="router.get(listPath)">Cancel</button>
              <button type="submit" class="btn btn-primary">Save</button>
            </div>
          </div>
        </form>
      </BCardBody>
    </BCard>
    <div v-if="alertMessage" class="custom-alert alert alert-danger">{{ alertMessage }}</div>
  </div>
</template>

<style scoped>
.custom-alert { position: fixed; top: 90px; right: 20px; z-index: 1050; }
</style>
