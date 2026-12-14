<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import ImageUpload from '@/Components/ImageUpload.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { useSharedState } from '@/composables/useSharedState';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    ImageUpload,
  },
  props: {
    cuisine: {
      type: Object,
      default: null,
    },
  },
  setup(props) {
    const { languages, fetchData } = useSharedState();
    const activeTab = ref('English');
    const errors = ref({});
    const successMessage = ref('');
    const alertMessage = ref('');
    const imageFile = ref(null);
    const removeImage = ref(false);

    const form = ref({
      languageFields: props.cuisine?.languageFields ? { ...props.cuisine.languageFields } : {},
      sort_order: props.cuisine?.sort_order ?? 0,
    });

    const dismissMessage = () => {
      successMessage.value = '';
      alertMessage.value = '';
    };

    const setActiveTab = (tab) => {
      activeTab.value = tab;
    };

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
      Object.entries(form.value.languageFields).forEach(([locale, name]) => {
        formData.append(`languageFields[${locale}]`, name ?? '');
      });
      formData.append('sort_order', form.value.sort_order ?? 0);

      if (imageFile.value) {
        formData.append('image', imageFile.value);
      }

      if (removeImage.value) {
        formData.append('remove_image', '1');
      }

      return formData;
    };

    const handleSubmit = async () => {
      errors.value = {};

      if (!form.value.languageFields?.en?.trim()) {
        errors.value['languageFields.en'] = ['English name is required.'];
        return;
      }

      try {
        const formData = buildFormData();
        const url = props.cuisine?.id
          ? `/food-delivery/admin/cuisines/update/${props.cuisine.id}`
          : '/food-delivery/admin/cuisines/store';

        const response = await axios.post(url, formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
        });

        if (response.status === 201) {
          successMessage.value = response.data.successMessage;
          setTimeout(() => {
            router.get('/food-delivery/admin/cuisines');
          }, 800);
        }
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          alertMessage.value = 'Failed to save cuisine.';
        }
      }
    };

    onMounted(async () => {
      if (!languages.value || Object.keys(languages.value).length === 0) {
        await fetchData();
      }

      if (languages.value?.length) {
        activeTab.value = languages.value[0].label;
      }
    });

    return {
      languages,
      activeTab,
      form,
      errors,
      successMessage,
      alertMessage,
      dismissMessage,
      setActiveTab,
      handleSubmit,
      handleImageSelected,
      handleImageRemoved,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="cuisine ? 'Edit Cuisine' : 'Add Cuisine'" />
    <PageHeader
      :title="cuisine ? 'Edit Cuisine' : 'Add Cuisine'"
      pageTitle="Cuisines"
      pageLink="/food-delivery/admin/cuisines"
    />

    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <form @submit.prevent="handleSubmit">
                <div class="row">
                  <div class="col-12 mb-3">
                    <label class="form-label">Icon / image</label>
                    <ImageUpload
                      :initial-image-url="cuisine?.image_url || ''"
                      aspect-ratio="1 / 1"
                      @image-selected="handleImageSelected"
                      @image-removed="handleImageRemoved"
                    />
                  </div>

                  <div class="col-12 mb-3">
                    <ul class="nav nav-tabs nav-tabs-custom nav-success">
                      <li v-for="language in languages" :key="language.code" class="nav-item">
                        <a
                          href="#"
                          class="nav-link"
                          :class="{ active: activeTab === language.label }"
                          @click.prevent="setActiveTab(language.label)"
                        >
                          {{ language.label }}
                        </a>
                      </li>
                    </ul>
                  </div>

                  <div
                    v-for="language in languages"
                    :key="`field-${language.code}`"
                    v-show="activeTab === language.label"
                    class="col-md-6 mb-3"
                  >
                    <label class="form-label">
                      Name
                      <span v-if="language.code === 'en'" class="text-danger">*</span>
                    </label>
                    <input
                      v-model="form.languageFields[language.code]"
                      type="text"
                      class="form-control"
                      :placeholder="`Name in ${language.label}`"
                    />
                    <span
                      v-for="(error, index) in errors[`languageFields.${language.code}`] || errors['languageFields.en']"
                      :key="index"
                      class="text-danger d-block"
                    >
                      {{ error }}
                    </span>
                  </div>

                  <div class="col-md-6 mb-3">
                    <label class="form-label" for="sort_order">Sort order</label>
                    <input
                      id="sort_order"
                      v-model.number="form.sort_order"
                      type="number"
                      min="0"
                      class="form-control"
                    />
                  </div>

                  <div class="col-12 text-end">
                    <button type="submit" class="btn btn-primary">
                      {{ cuisine ? 'Update' : 'Save' }}
                    </button>
                  </div>
                </div>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <div>
      <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show" role="alert">
        <div class="alert-content">
          <strong>Success</strong> - {{ successMessage }}
          <button type="button" class="btn-close btn-close-success" @click="dismissMessage"></button>
        </div>
      </div>
      <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show" role="alert">
        <div class="alert-content">
          <strong>Alert</strong> - {{ alertMessage }}
          <button type="button" class="btn-close btn-close-danger" @click="dismissMessage"></button>
        </div>
      </div>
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
