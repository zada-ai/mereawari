<template>
  <Layout>
    <Head title="Document Upload" />
    <PageHeader :title="document ? $t('edit') : $t('upload')" :pageTitle="$t('document_upload')" pageLink="/approved-drivers"/>
    <BRow>
      <BCol lg="12">
        <BCard no-body id="tasksList">
          <BCardHeader class="border-0"></BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <form @submit.prevent="handleSubmit" enctype="multipart/form-data">
              <FormValidation :form="form" :rules="validationRules" ref="validationRef">
                <div class="row">
                  <div class="col-6">
                    <div class="mb-3">
                      <label for="name" class="form-label">{{$t("name")}}
                        <span class="text-danger">*</span>
                      </label>
                      <input type="text" class="form-control" :placeholder="$t('enter_name')" id="name" v-model="form.name" readonly />
                      <span v-for="(error, index) in errors.name" :key="index" class="text-danger">{{ error }}</span>
                    </div>
                  </div>

                  <div v-if="document && document.has_identify_number == 1" class="col-6">
                    <div class="mb-3">
                        <label for="identify_number" class="form-label">{{$t("identify_number")}}
                        <span class="text-danger">*</span>
                        <span v-if="isFetchingDetails" class="spinner-border spinner-border-sm ms-2" role="status"></span>
                        </label>
                        <input type="text" class="form-control" :placeholder="$t('enter_identify_number')" id="identify_number" v-model="form.identify_number" :disabled="isFetchingDetails" />
                        <span v-for="(error, index) in errors.identify_number" :key="index" class="text-danger">{{ error }}</span>
                    </div>
                  </div>

                  <div v-if="document && document.has_expiry_date == 1" class="col-6">
                    <div class="mb-3">
                      <label for="expiry_date" class="form-label">{{$t("expiry_date")}}
                        <span class="text-danger">*</span>
                      </label>
                      <flat-pickr :placeholder="$t('select_date')" id="expiry_date" class="form-control flatpickr-input" v-model="form.expiry_date" :config="rangeDateconfig" />
                      <span v-for="(error, index) in errors.expiry_date" :key="index" class="text-danger">{{ error }}</span>
                    </div>
                  </div>
                 <!-- <div v-if="imageSrc">
                  <img :src="imageSrc" alt="driver Document" style="max-width: 100px; max-height: 100px;" />
                </div> -->
                <div class="row">
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="document" class="form-label d-flex" >
                        <template v-if="document && document.image_type === 'front_and_back'">
                          {{ document.document_name_front }}
                          <span>
                            <h5 class="text-muted mt-1 mb-0 fs-13">(512px x 512px)</h5>
                          </span>
                        </template>
                        <template v-else>
                          {{ $t("document") }}
                          <h5 class="text-muted mt-1 mb-0 fs-13">(512px x 512px)</h5>
                        </template>
                      </label>
                      <!-- <image-upload v-model="form.iconFile"></image-upload> -->
                      <ImageUpload  :imageType="'driver-documents'" :initialImageUrl="form.image"   :flexStyle="'0 0 calc(50% - 20px)'" :aspectRatio="'5 / 5'"
                        :acceptedFileTypes="acceptedFileTypes" @image-selected="(file) => handleImageSelected(file, 'image')" @image-removed="() => handleImageRemoved('image')" @invalid-file="() => handleInvalidFile('image')">
                        </ImageUpload>
                      <span v-if="errors.image" class="text-danger">{{ errors.image }}</span>
                    </div>
                  </div>

                  <!-- Back image uploader (conditional based on image_type) -->
                  <div v-if="document && document.image_type === 'front_and_back'" class="col-sm-6">
                  <!-- <div v-if="backImageSrc">
                    <img :src="backImageSrc" alt="Driver Document" style="max-width: 100px; max-height: 100px;" />
                  </div> -->
                    <div class="mb-3">
                      <label for="back_document" class="form-label d-flex">{{ document.document_name_back }}
                        <span><h5 class="text-muted mt-1 mb-0 fs-13">(512px x 512px)</h5></span>
                      </label>
                      <!-- <image-upload v-model="form.backImageFile"></image-upload> -->
                      <ImageUpload  :imageType="'driver-documents'" :initialImageUrl="form.back_image"   :flexStyle="'0 0 calc(50% - 20px)'" :aspectRatio="'5 / 5'"
                        :acceptedFileTypes="acceptedFileTypes" @image-selected="(file) => handleImageSelected(file, 'back_image')" @image-removed="() => handleImageRemoved('back_image')" @invalid-file="() => handleInvalidFile('back_image')" >
                        </ImageUpload>
                      <span v-if="errors.back_image" class="text-danger">{{ errors.back_image }}</span>
                    </div>
                  </div>
                </div>
                  <div class="col-lg-12">
                    <div class="text-end">
                        <button type="submit" class="btn btn-primary" :disabled="isSubmitting || hasImageErrors">
                        <span v-if="isSubmitting" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                        {{ isSubmitting ? $t('loading') : (document ? $t('update') : $t('save')) }}
                        </button>
                    </div>
                    </div>
                </div>
              </FormValidation>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>

<script>
import { Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import { ref,computed } from "vue";
import axios from "axios";
import FormValidation from "@/Components/FormValidation.vue";
import flatPickr from "vue-flatpickr-component";
import "flatpickr/dist/flatpickr.css";
import imageUpload from "@/Components/widgets/documentUpload.vue";
import { useI18n } from 'vue-i18n';
import ImageUpload from '@/Components/ImageUpload.vue';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    FormValidation,
    flatPickr,
    imageUpload,
    ImageUpload
  },
  props: {
    successMessage: String,
    alertMessage: String,
    driverId: Object,
    document: Object,
    uploaded: Object,
    validate: Function,
  },


  setup(props) {
    const { t } = useI18n();
    const form = useForm({
        name: props.document ? props.document.name || "" : "",
        identify_number: props.uploaded ? props.uploaded.identify_number || "" : "",
        expiry_date: props.uploaded ? props.uploaded.expiry_date || "" : "",
        image: props.uploaded ? props.uploaded.image || "" : "",
        back_image: props.uploaded ? props.uploaded.back_image || "" : "",
        iconFile: null,
    });


    const validationRules = {
      name: { required: true },
      image: { required: true },
      back_image: props.document && props.document.image_type === 'front_and_back' && (props.document.name || '').trim().toLowerCase() !== 'driving license' ? { required: true } : {},
      identify_number: props.document && props.document.has_identify_number ? { required: true } : {},
      expiry_date: props.document && props.document.has_expiry_date ? { required: true } : {},
    };

    const validationRef = ref(null);
    const errors = ref({});
    const acceptedFileTypes = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'tif', 'tiff', 'pdf'];
    const successMessage = ref(props.successMessage || '');
    const alertMessage = ref(props.alertMessage || '');
    const isFetchingDetails = ref(false); // 👈 new: loading state for OCR call
    const frontIdentifyNumber = ref('');
    const backIdentifyNumber = ref('');
    const frontDocumentVerified = ref(false);
    const backDocumentVerified = ref(false);
    const isPakistanServiceLocation = computed(() => {
      const serviceLocationName = props.driverId
        ? (
            props.driverId.serviceLocation?.name
            ?? props.driverId.service_location?.name
            ?? props.driverId.service_location_name
            ?? props.driverId.serviceLocationName
            ?? ''
          )
        : '';
      return String(serviceLocationName || '').trim().toLowerCase() === 'pakistan';
    });
    const isDriverCnic = computed(() => (form.name || '').trim().toLowerCase() === 'driver cnic');
    const isDrivingLicense = computed(() => (form.name || '').trim().toLowerCase() === 'driving license');
    const isVehicleNumberPlate = computed(() => (form.name || '').trim().toLowerCase() === 'vehicle number plate picture');
    const isVehicleRegistrationBook = computed(() => normalizeValue((form.name || '').trim()) === 'vehicle registration book card');
    const isPoliceClearanceCertificate = computed(() => normalizeValue((form.name || '').trim()) === 'police clearance certificate');
    const isVehicleFitnessCertificate = computed(() => normalizeValue((form.name || '').trim()) === 'vehicle fitness certificate');
    const isAutoPopulateDocument = computed(() => isVehicleRegistrationBook.value || isPoliceClearanceCertificate.value || isVehicleFitnessCertificate.value);
    const requiresDocumentVerification = computed(() => isPakistanServiceLocation.value && (isDriverCnic.value || isDrivingLicense.value || isVehicleNumberPlate.value || isAutoPopulateDocument.value));
    const hasImageErrors = computed(() => Boolean(errors.value.image || errors.value.back_image));

    const dismissMessage = () => {
      successMessage.value = "";
      alertMessage.value = "";
    };

// console.log(props.uploaded);

    // in setup()
    const isSubmitting = ref(false);

    const handleSubmit = async () => {
    errors.value = validationRef.value.validate();
    if (requiresDocumentVerification.value && isFetchingDetails.value) {
      errors.value.image = ['Please wait while the document is being verified.'];
    }
    if (isPakistanServiceLocation.value && requiresDocumentVerification.value && form.image instanceof File && !frontDocumentVerified.value) {
      errors.value.image = errors.value.image || [
        isVehicleNumberPlate.value ? 'number plate is invalid' : `${form.name} is invalid.`
      ];
    }
    if (isPakistanServiceLocation.value && (isDriverCnic.value || isVehicleNumberPlate.value) && props.document && props.document.image_type === 'front_and_back' && form.back_image instanceof File && !backDocumentVerified.value) {
      errors.value.back_image = errors.value.back_image || [
        isVehicleNumberPlate.value ? 'number plate is invalid' : 'Back Image is Invalid'
      ];
    }
    if (Object.keys(errors.value).length > 0) {
        return;
    }

    const formData = new FormData();
    Object.keys(form.data()).forEach(key => {
        formData.append(key, form[key]);
    });

    if (form.image) {
        formData.append('image', form.image);
    }
    if (form.back_image) {
        formData.append('backImageFile', form.back_image);
    }

    isSubmitting.value = true; // 👈 start loader

    try {
        let response;
        if (props.document && props.document.id) {
        response = await axios.post(`/approved-drivers/document-upload/${props.document.id}/${props.driverId.id}`, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        } else {
        response = await axios.post(`/approved-drivers/document-upload/${props.driverId.id}`, formData, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        }

        if (response.status === 201) {
        successMessage.value = t('document_successfully_uploaded');
        form.reset();
        router.get(`/approved-drivers/document/${props.driverId.id}`);
        } else {
        alertMessage.value = t('failed_to_upload_document');
        }
    } catch (error) {
        if (error.response && error.response.status === 422) {
        errors.value = error.response.data.errors;
        } else {
        console.error(t('error_uploading_document'), error);
        alertMessage.value = t('failed_to_upload_document');
        }
    } finally {
        isSubmitting.value = false; // 👈 stop loader, success or fail
    }
    };


    const iconFile = ref('');
        const imageSrc = computed(() => {
            return form.iconFile ? iconFile.value : (props.uploaded && props.uploaded.image ? props.uploaded.image : '/default-profile.jpeg');
        });

        const clearVerificationError = (fieldName) => {
          if (errors.value[fieldName] && errors.value[fieldName][0] !== 'required') {
            delete errors.value[fieldName];
          }
        };

        const normalizeValue = (value) => String(value || '')
          .toLowerCase()
          .replace(/[^a-z0-9]+/g, ' ')
          .trim()
          .replace(/\s+/g, ' ');

        // Fetch OCR details and validate the selected Driver CNIC image.
        const fetchDocumentDetails = async (file, fieldName) => {
        if (!isPakistanServiceLocation.value) {
          return;
        }
        isFetchingDetails.value = true;
        try {
            const detailFormData = new FormData();
            detailFormData.append('document', file);
            detailFormData.append('document_type', form.name);

            const response = await axios.post('/api/v1/fetch-document-detail', detailFormData, {
            headers: { 'Content-Type': 'multipart/form-data' },
            });

            const data = response.data && response.data.success ? response.data.data || {} : {};

            if (fieldName === 'image') {
              frontIdentifyNumber.value = data.identify_number || '';
              form.identify_number = data.identify_number || '';
              form.expiry_date = data.expiry_date || '';

              if (isVehicleNumberPlate.value) {
                if (!frontIdentifyNumber.value) {
                  errors.value.image = ['number plate is invalid'];
                } else {
                  frontDocumentVerified.value = true;
                  clearVerificationError('image');
                }
                return;
              }

              if (isAutoPopulateDocument.value) {
                if (frontIdentifyNumber.value || form.expiry_date) {
                  frontDocumentVerified.value = true;
                  clearVerificationError('image');
                } else {
                  errors.value.image = ['Document details could not be fetched.'];
                }
                return;
              }

              const expectedName = normalizeValue(props.driverId && props.driverId.name);
              const actualName = normalizeValue(data.name);
              const ocrText = normalizeValue(data.orc_text || data.ocr_text);
              const nameMatches = actualName === expectedName || ocrText.includes(expectedName);
              if (data.document_type === 'invalid' || !nameMatches) {
                errors.value.image = [`${form.name} is invalid.`];
              } else if (data.expiry_date && new Date(data.expiry_date) < new Date()) {
                errors.value.image = [`${form.name} is expired.`];
              } else if (nameMatches) {
                frontDocumentVerified.value = true;
                clearVerificationError('image');
              }
            } else {
              backIdentifyNumber.value = data.identify_number || '';
              if (isVehicleNumberPlate.value) {
                if (normalizeValue(frontIdentifyNumber.value) !== normalizeValue(backIdentifyNumber.value)) {
                  errors.value.back_image = ['number plate is invalid'];
                } else if (backIdentifyNumber.value) {
                  backDocumentVerified.value = true;
                  clearVerificationError('back_image');
                }
                return;
              }

              if (isAutoPopulateDocument.value) {
                if (backIdentifyNumber.value || data.expiry_date) {
                  backDocumentVerified.value = true;
                  clearVerificationError('back_image');
                } else {
                  errors.value.back_image = ['Document details could not be fetched.'];
                }
                return;
              }

              if (normalizeValue(frontIdentifyNumber.value) !== normalizeValue(backIdentifyNumber.value)) {
                errors.value.back_image = ['Back Image is Invalid'];
              } else if (backIdentifyNumber.value) {
                backDocumentVerified.value = true;
                clearVerificationError('back_image');
              }
            }
        } catch (error) {
            console.error('Error fetching document details', error);
            errors.value[fieldName] = [fieldName === 'back_image' ? 'Back Image is Invalid' : `${form.name} is invalid.`];
        } finally {
            isFetchingDetails.value = false;
        }
        };

        const handleImageSelected = (file, fieldName) => {
          form[fieldName] = file;
          delete errors.value[fieldName];

          if (fieldName === 'image') {
            frontIdentifyNumber.value = '';
            frontDocumentVerified.value = false;
          } else {
            backIdentifyNumber.value = '';
            backDocumentVerified.value = false;
          }

        if (isPakistanServiceLocation.value && requiresDocumentVerification.value && file && (fieldName === 'image' || isDriverCnic.value || isVehicleNumberPlate.value || isAutoPopulateDocument.value)) {
            fetchDocumentDetails(file, fieldName);
        }
        };

        const handleImageRemoved = (fieldName) => {
          form[fieldName] = null;
          if (fieldName === 'image') {
            frontIdentifyNumber.value = '';
            frontDocumentVerified.value = false;
          } else {
            backIdentifyNumber.value = '';
            backDocumentVerified.value = false;
          }
        };

            const handleInvalidFile = (fieldName) => {
              errors.value[fieldName] = ['Only jpg, jpeg, png, gif, bmp, tif, tiff, pdf are accepted.'];
            };
    return {
      form,
      successMessage,
      alertMessage,
      handleSubmit,
      dismissMessage,
      validationRules,
      validationRef,
      errors,
      imageSrc,
      handleImageSelected,
      handleImageRemoved,
      handleInvalidFile,
      acceptedFileTypes,
      isSubmitting, // 👈 expose it
      isFetchingDetails, // 👈 expose it
      isPakistanServiceLocation,
      isDriverCnic,
      isDrivingLicense,
      isVehicleNumberPlate,
      isVehicleRegistrationBook,
      isPoliceClearanceCertificate,
      isVehicleFitnessCertificate,
      isAutoPopulateDocument,
      hasImageErrors,
    };
  },
};
</script>

<style>
.custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 10px;
}
.rtl .custom-alert {
  max-width: 600px;
  float: left;
  top: -300px;
  right: 10px;
}
@media only screen and (max-width: 1024px) {
  .custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 20px;
}
.rtl .custom-alert {
  max-width: 600px;
  float: left;
  top: -230px;
  right: 10px;
}
}
</style>

