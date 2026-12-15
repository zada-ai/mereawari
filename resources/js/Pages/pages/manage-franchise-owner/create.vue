<script>
import { Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Pagination from "@/Components/Pagination.vue";
import { ref, computed } from "vue";
import axios from "axios";
import imageUpload from "@/Components/widgets/imageUpload.vue";
import Multiselect from "@vueform/multiselect";
import FormValidation from "@/Components/FormValidation.vue";
import { useI18n } from 'vue-i18n';
import ImageUpload from '@/Components/ImageUpload.vue';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Pagination,
    Multiselect,
    FormValidation,
    imageUpload,
    ImageUpload
  },
  props: {
    successMessage: String,
    alertMessage: String,
    app_for: String,
    countries: Array,
    franchise: Object,
    zone: Array,
    validate: Function,
  },
  setup(props) {
    const { t } = useI18n();
   
    

    const form = useForm({
      zone_id: props.franchise ? props.franchise.zone_id || "" : "",
      mobile: props.franchise ? props.franchise.mobile || "" : "",
      name: props.franchise ? props.franchise.name || "" : "",
      email: props.franchise ? props.franchise.email || "" : "",
      city: props.franchise ? props.franchise.city || "" : "",
      password: props.franchise ? props.franchise.password || "" : "",
      confirm_password: props.franchise ? props.franchise.password || "" : "",
      profile_picture: props.franchise ? props.franchise.user.profile_picture || "" : "",
      country: props.franchise ? props.franchise.user.country: '',
      
    });

    const validationRules = {
      name: { required: true },
      email: { required: true },
      city: { required: true },
      country: { required: true },
      zone_id: { required: true },
      confirm_password: { required: !props.franchise, sameAs: "password" },    
    };

    const validationRef = ref(null);
    const errors = ref({});
    const successMessage = ref(props.successMessage || '');
    const alertMessage = ref(props.alertMessage || '');

    const dismissMessage = () => {
      successMessage.value = "";
      alertMessage.value = "";
    };

    const handleSubmit = async () => {
      errors.value = validationRef.value.validate();
      if (Object.keys(errors.value).length > 0) {
        return;
      }

      const formData = new FormData();
            for (const key in form) {
                if (key === 'iconFile' && form[key]) {
                    formData.append('profile_picture', form[key]);
                } else {
                    formData.append(key, form[key]);
                }
            }

      try {
        let response;
       
        if (props.franchise && props.franchise.id) {
          response = await axios.post(`/manage-franchise-owner/update/${props.franchise.id}`, formData);
        } else {
          response = await axios.post('/manage-franchise-owner/store', formData);
          console.log("response",response);
        }
        if (response.status === 201) {
          successMessage.value = t('franchise_created_successfully');
          form.reset();
          router.visit('/manage-franchise-owner');
        } else {
          alertMessage.value = t('failed_to_create_franchise');
        }
      } catch (error) {
        if (error.response && error.response.status === 422) {
          errors.value = error.response.data.errors;
        } else {
          console.error(t('error_creating_franchise'), error);
          alertMessage.value = t('failed_to_create_franchise');
        }
      }
    };

    const onFileChange = (event) => {
      const file = event.target.files[0];
      form.profilePictureFile = file;
      if (file) {
        const reader = new FileReader();
        reader.onload = (e) => {
          profilePictureUrl.value = e.target.result;
        };
        reader.readAsDataURL(file);
      }
    };

    const profilePictureUrl = ref('');

    const imageSrc = computed(() => {
      return form.profilePictureFile ? profilePictureUrl.value : (props.franchise?.profile_picture ? props.franchise.profile_picture : '/default-profile.jpeg');
    });

    const handleImageSelected = (file, fieldName) => {
          form[fieldName] = file;
        };

        const handleImageRemoved = (fieldName) => {
          form[fieldName] = null;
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
      onFileChange,
      imageSrc,
      profilePictureUrl,
      handleImageSelected,
      handleImageRemoved ,
    };
  },
  methods: {
    validateEmail() {
      if (!this.form.email) {
        this.errors.email = "Email is required";
      } else if (!this.isValidEmail(this.form.email)) {
        this.errors.email = "Enter a valid email address";
      } else {
        this.errors.email = "";
      }
    },
    isValidEmail(email) {
      const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
      return emailRegex.test(email);
    },
  },
};
</script>


<template>
  <Layout>

    <Head title="Franchise" />
    <PageHeader :title="franchise? $t('edit') : $t('create')" :pageTitle="$t('franchise')" pageLink="/manage-franchise-owner"/>
    <BRow>
      <BCol lg="12">
        <BCard no-body id="tasksList">
          <BCardHeader class="border-0"></BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">

            <form @submit.prevent="handleSubmit">
              <FormValidation :form="form" :rules="validationRules" ref="validationRef">
                <div class="row">
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="zone_id" class="form-label">{{$t("select_area")}}
                        <span class="text-danger">*</span>
                      </label>
                      <select id="zone_id" class="form-select" v-model="form.zone_id">
                        <option disabled value="">{{$t("select")}}</option>
                        <option v-for="location in zone" :key="location.id" :value="location.id">
                          {{ location.name }}
                        </option>
                      </select>
                      <span v-if="errors.zone_id" class="text-danger">{{ errors.zone_id }}</span>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="name" class="form-label">{{$t("name")}}
                        <span class="text-danger">*</span>
                      </label>
                      <input type="text" class="form-control" name="name" :placeholder="$t('enter_name')" id="name"  v-model="form.name"
                      />
                      <span v-if="errors.name" class="text-danger">{{ errors.name }}</span>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="mobile" class="form-label">{{$t("mobile_number")}}
                        <span class="text-danger">*</span>
                      </label>
                      <input type="text" name="mobile" class="form-control" :placeholder="$t('enter_mobile_number')" id="mobile"  v-model="form.mobile"
                      />
                      <span v-if="errors.mobile" class="text-danger">{{ errors.mobile }}</span>
                    </div>
                  </div> 
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="email" class="form-label">{{$t("email")}}
                        <span class="text-danger">*</span>  
                      </label>
                      <input type="email" name="email" class="form-control" :placeholder="$t('enter_email')" id="email"  v-model="form.email" @blur="validateEmail"
                      />
                      <span v-if="errors.email" class="text-danger">{{ errors.email }}</span>
                    </div>
                  </div>
                  <div v-if="!franchise" class="col-sm-6">
                    <div class="mb-3">
                      <label for="password" class="form-label">{{$t("password")}}
                        <span class="text-danger">*</span>
                      </label>
                      <input type="password"  name="password" class="form-control" :placeholder="$t('enter_password')" id="password"  v-model="form.password"
                      />
                      <span v-if="errors.password" class="text-danger">{{ errors.password }}</span>
                    </div>
                  </div> 
                  <div v-if="!franchise" class="col-sm-6">
                    <div class="mb-3">
                      <label for="confirm_password" class="form-label">{{$t("confirm_password")}}
                        <span class="text-danger">*</span>
                      </label>
                      <input type="password"  name="confirm_password" class="form-control" :placeholder="$t('confirm_password')" id="confirm_password"  v-model="form.confirm_password" 
                      />
                      <span v-if="errors.confirm_password" class="text-danger">{{ errors.confirm_password }}</span>
                    </div>
                  </div>
            
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="city" class="form-label">{{$t("city")}}
                        <span class="text-danger">*</span>
                      </label>
                      <input type="text" name="city" class="form-control" :placeholder="$t('enter_city')" id="city"  v-model="form.city"
                      />
                      <span v-if="errors.city" class="text-danger">{{ errors.city }}</span>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="mb-3">
                      <label for="country" class="form-label">{{$t("select_country")}}
                        <span class="text-danger">*</span>
                      </label>
                      <select id="country"  name="country" class="form-select" v-model="form.country">
                        <option disabled value="">{{$t("select")}}</option>
                        <option v-for="country in countries" :key="country.id" :value="country.id">
                          {{ country.name }}
                        </option>
                      </select>
                      <span v-if="errors.country" class="text-danger">{{ errors.country }}</span>
                    </div>
                  </div>
                 
                  <div class="row">
                  <div class="col-sm-6">
                  
                    <ImageUpload  :imageType="'user-profile'" :initialImageUrl="form.profile_picture"   :flexStyle="'0 0 calc(50% - 20px)'" :aspectRatio="'5 / 5'"   
                      @image-selected="(file) => handleImageSelected(file, 'profile_picture')" @image-removed="() => handleImageRemoved('profile_picture')"  id="profilePictureInput" @change="onFileChange">
                      </ImageUpload>
                    <span v-if="errors.profilePictureFile" class="text-danger">{{ errors.profilePictureFile }}</span>
                  </div>  
                </div>        
                  <div class="col-lg-12">
                    <div class="text-end">
                      <button type="submit" class="btn btn-primary"> {{ franchise ? $t('update') : $t('save') }}</button>
                    </div>
                  </div>
                </div>                 
                
              </FormValidation>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
    <div>
      <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show" role="alert"
        id="alertMsg">
        <div class="alert-content">
          <i class="ri-notification-off-line me-3 align-middle"></i>
          <strong>Success</strong> - {{ successMessage }}
          <button type="button" class="btn-close btn-close-success" @click="dismissMessage"
            aria-label="Close Success Message"></button>
        </div>
      </div>

      <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show" role="alert"
        id="alertMsg">
        <div class="alert-content">
          <i class="ri-notification-off-line me-3 align-middle"></i>
          <strong>Alert</strong> - {{ alertMessage }}
          <button type="button" class="btn-close btn-close-danger" @click="dismissMessage"
            aria-label="Close Alert Message"></button>
        </div>
      </div>
    </div>
  </Layout>
</template>

<style>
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
