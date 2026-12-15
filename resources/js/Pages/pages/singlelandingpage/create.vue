<script>
import { Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Pagination from "@/Components/Pagination.vue";
import { ref, computed,onMounted } from "vue";
import axios from "axios";
import Multiselect from "@vueform/multiselect";
import FormValidation from "@/Components/FormValidation.vue";
import imageUpload from "@/Components/widgets/imageUpload.vue";
import ImageUp from "@/Components/ImageUp.vue";
import CKEditor from "@ckeditor/ckeditor5-vue";
import ClassicEditor from "@ckeditor/ckeditor5-build-classic";
import { useSharedState } from '@/composables/useSharedState';
import Swal from "sweetalert2";
import { useI18n } from 'vue-i18n';
import MultiUpload from "@/Components/SingleUpload.vue";

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Pagination,
    Multiselect,
    FormValidation,
    imageUpload,
    ImageUp,
    ckeditor: CKEditor.component,
    ImageUp,  
    MultiUpload 
  
  },
  data() {
    return {
      editor: ClassicEditor,
      editorData: "",
    };
  },
  props: {
    successMessage: String,
    alertMessage: String,
    singlelandingpage: Object,
    validate: Function,
    app_for: String,
    languages: {
      type: Array,
      required: true
    },
    settings: Array,
  },
  setup(props) {
    const enableOpenAI = ref(props.settings);
    const { t } = useI18n();
    const { languages } = useSharedState();
    const storedLanguages = ref([]);  
    const form = useForm({
      hero_para: props.singlelandingpage ? props.singlelandingpage.hero_para || "" : "",
      hero_img_1: props.singlelandingpage ? props.singlelandingpage.hero_img_1 || "" : "",
      hero_img_2: props.singlelandingpage ? props.singlelandingpage.hero_img_2 || "" : "",
      hero_img_3: props.singlelandingpage ? props.singlelandingpage.hero_img_3 || "" : "",
      hero_img_4: props.singlelandingpage ? props.singlelandingpage.hero_img_4 || "" : "",
      hero_img_5: props.singlelandingpage ? props.singlelandingpage.hero_img_5 || "" : "",
      modules_title: props.singlelandingpage ? props.singlelandingpage.modules_title || "" : "",
      modules_para: props.singlelandingpage ? props.singlelandingpage.modules_para || "" : "",
      modules_coming_soon: props.singlelandingpage ? props.singlelandingpage.modules_coming_soon || "" : "",
      adv_title: props.singlelandingpage ? props.singlelandingpage.adv_title || "" : "",
      adv_para: props.singlelandingpage ? props.singlelandingpage.adv_para || "" : "",
      adv_box1_title: props.singlelandingpage ? props.singlelandingpage.adv_box1_title || "" : "",
      adv_box1_para: props.singlelandingpage ? props.singlelandingpage.adv_box1_para || "" : "",
      adv_box1_img: [],
      adv_box2_title: props.singlelandingpage ? props.singlelandingpage.adv_box2_title || "" : "",
      adv_box2_para: props.singlelandingpage ? props.singlelandingpage.adv_box2_para || "" : "",
      adv_box2_img: [],
      adv_box3_title: props.singlelandingpage ? props.singlelandingpage.adv_box3_title || "" : "",
      adv_box3_para: props.singlelandingpage ? props.singlelandingpage.adv_box3_para || "" : "",
      adv_box3_img: [],
      adv_box4_title: props.singlelandingpage ? props.singlelandingpage.adv_box4_title || "" : "",
      adv_box4_para: props.singlelandingpage ? props.singlelandingpage.adv_box4_para || "" : "",
      adv_box4_img: [],
      adv_box5_title: props.singlelandingpage ? props.singlelandingpage.adv_box5_title || "" : "",
      adv_box5_para: props.singlelandingpage ? props.singlelandingpage.adv_box5_para || "" : "",
      adv_box5_img: [],
      locale: props.singlelandingpage ? props.singlelandingpage.locale || "" : "",
      language: props.singlelandingpage ? props.singlelandingpage.language || "" : "",
    });


    const validationRules = {
      hero_para: { required: true },
      hero_img_1: { required: true },
      hero_img_2: { required: true },
      hero_img_3: { required: true },
      hero_img_4: { required: true },
      hero_img_5: { required: true },
      adv_title: { required: true },
      adv_para: { required: true },
      adv_box1_title: { required: true },
      adv_box1_para: { required: true },
      adv_box1_img: { required: true },
      adv_box2_title: { required: true },
      adv_box2_para: { required: true },
      adv_box2_img: { required: true },
      adv_box3_title: { required: true },
      adv_box3_para: { required: true },
      adv_box3_img: { required: true },
      adv_box4_title: { required: true },
      adv_box4_para: { required: true } ,
      adv_box4_img: { required: true },
      adv_box5_title: { required: true },
      adv_box5_para: { required: true },
      adv_box5_img: { required: true } ,
      locale: { required: true } ,
      language: { required: true } ,
    };

    const validateIconSize = () => {
      const fileInput = document.getElementById('iconInput');
      if (fileInput.files.length > 0) {
        const file = fileInput.files[0];
        const img = new Image();
        img.onload = function () {
          if (img.width !== 512 || img.height !== 512) {
            alert('Icon must be 512x512 pixels.');
            fileInput.value = '';
          }
        };
        img.src = URL.createObjectURL(file);
      }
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
      if(props.app_for == "demo"){
          Swal.fire(t('error'), t('you_are_not_authorised'), 'error');
          return;
      }
      try {
        const formData = new FormData();
        const formFields = form.data();
        for (const key in form) {
          if (key === 'iconFile' && form[key]) {
            formData.append('icon', form[key]);
          }  
      else if (
        ['adv_box1_img','adv_box2_img','adv_box3_img','adv_box4_img','adv_box5_img']
        .includes(key)
      ) {

        if (form[key] && form[key].length) {
          form[key].forEach(fileObj => {
            const file = fileObj.file || fileObj;
            formData.append(`${key}[]`, file);
          });
        }

      }
          else {
            formData.append(key, form[key]);
          }
         
        }
   

        let response;
        if (props.singlelandingpage && props.singlelandingpage.id) {
          response = await axios.post(`/single-landing-page/update/${props.singlelandingpage.id}`, formData, {
            headers: {
              'Content-Type': 'multipart/form-data',
            },
          });

        } else {
          response = await axios.post('/single-landing-page/store', formData, {
            headers: {
              'Content-Type': 'multipart/form-data',
            },
          });
        }

        if (response.status === 201) {
          successMessage.value = t('landing_page_created_successfully');
          form.reset();
          router.get('/single-landing-page');
        } else {
          alertMessage.value = t('failed_to_create_landing_page');
        }
      } catch (error) {
        console.error(t('error_creating_landing_page'), error);
        alertMessage.value = t('failed_to_create_landing_page');
        if (error.response && error.response.data.errors) {
          errors.value = error.response.data.errors;
        }
      }
    };

    onMounted(async () => {
      
      if (Object.keys(languages).length == 0) {
        await fetchData();
      }
      fetchStoredLanguages();
    });


    const fetchStoredLanguages = async () => {     
      try {
        const response = await axios.get('/single-landing-page/list');
        storedLanguages.value = response.data.results.map(lang => ({language: lang.language }) );

        const commonLanguages = storedLanguages.value.filter(storedLang =>
            languages.value.some(lang => lang.label === storedLang.language)
        );

          languages.value = languages.value.map(lang => ({
          ...lang,  // All existing properties of lang
          disabled: commonLanguages.some(commonLang => commonLang.language === lang.label),
        }));
      } catch (error) {
        console.error(t('error_fetching_stored_languages'), error);
      }
    };

      // Construct the full URL for the vehicle type icon
      const iconUrl = props.vehicleType ? props.vehicleType.icon :null;

      const handleImageSelected = (file, fieldName) => {
      if(props.app_for == "demo"){
          Swal.fire(t('error'), t('you_are_not_authorised'), 'error');
          return;
      }
      form[fieldName] = file;
    };

    const handleImageRemoved = (fieldName) => {
      if(props.app_for == "demo"){
          Swal.fire(t('error'), t('you_are_not_authorised'), 'error');
          return;
      }
      form[fieldName] = null;
    };


    const selectlanguages = async () =>{
      const selectedLanguage = languages.value.find(
        (lang) => lang.label === form.language,(lang)=>lang.direction === form.direction
      );
        form.language = selectedLanguage.label;
        form.locale = selectedLanguage.code;
        form.direction = selectedLanguage.direction;
    }

   const handleFilesSelected = (files, field) => {
    form[field] = files;
};
        
    const ai_text = ref({});
    const generateAiText = async (field) => {
      try {

          ai_text.value[field] = 'Generating...';

          let response = await axios.post('/generate-ai-landing-text', {
              type: field,
              value: form[field]
          });

          //  THIS decides which input to update
          form[field] = response.data.text;

          ai_text.value[field] = 'Re-generate';

      } catch (error) {
          ai_text.value[field] = 'Generate';
      }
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
      validateIconSize,
      singlelandingpage: props.singlelandingpage,
      iconUrl,
      handleImageSelected,
      handleImageRemoved,
      languages,
      selectlanguages,      
      handleFilesSelected,
      ai_text,
      generateAiText,
      enableOpenAI
    };
  }
};
</script>

<template>
  <Layout>
    <Head title="Manage LandingSite-Home" />
    <PageHeader :title="singlelandingpage ? $t('edit') : $t('create')" :pageTitle="$t('single_landing_page')" />
    <BRow>
        <BCard v-if="app_for === 'demo'" no-body id="tasksList">
          <BCardHeader class="border-0">
            <div class="alert bg-warning border-warning fs-18" role="alert">
              <strong> {{$t('note')}} : <em> {{$t('actions_restricted_due_to_demo_mode')}}</em> </strong>
          </div>
        </BCardHeader>
      </BCard>
      <BCol lg="12">
        <BCard no-body id="tasksList">
          <BCardHeader class="border-0">
            <div>
              <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show" role="alert" id="alertMsg">
                <div class="alert-content">
                  <i class="ri-notification-off-line me-3 align-middle"></i>
                  <strong>Success</strong> - {{ successMessage }}
                  <button type="button" class="btn-close btn-close-success" @click="dismissMessage" aria-label="Close Success Message"></button>
                </div>
              </div>

              <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show" role="alert" id="alertMsg">
                <div class="alert-content">
                  <i class="ri-notification-off-line me-3 align-middle"></i>
                  <strong>Alert</strong> - {{ alertMessage }}
                  <button type="button" class="btn-close btn-close-danger" @click="dismissMessage" aria-label="Close Alert Message"></button>
                </div>
              </div>
            </div>
          </BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <form @submit.prevent="handleSubmit">
              <FormValidation :form="form" :rules="validationRules" ref="validationRef">
                <div class="row">
                  <div class="col-6 mt-3">
                    <div class="mb-3">
                      <label for="language" class="form-label">{{$t("languages")}}
                        <span class="text-danger">*</span>
                      </label>
                      <select :disabled="app_for === 'demo'" id="language" class="form-select" v-model="form.language"  @change="selectlanguages">
                        <option disabled value="">{{$t("choose_languages")}}</option>
                        <option v-for="languages in languages" :key="languages.id" :disabled="languages.disabled">
                        {{ languages.label }}
                      </option>
                      </select>
                      <span v-for="(error, index) in errors.language" :key="index" class="text-danger">{{ error }}</span>
                    </div>
                  </div>
                  <div class="card-header alert alert-success">
                      <h4 class="card-title mb-3">{{$t("hero_section")}}</h4>
                  </div>
                  <div class="col-12 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="hero_para" class="form-label">{{$t("hero_para")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('hero_para')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.hero_para || 'Generate'}}</span>
                          </button>
                      </div>
                      <ckeditor :disabled="app_for === 'demo'" v-model="form.hero_para"  :editor="editor"></ckeditor>
                      <span v-for="(error, index) in errors.hero_para" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                    <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="hero_img_1" class="form-label">{{$t("hero_image1")}}
                        <span class="text-danger">*</span>
                      </label>
                      <ImageUp :initialImageUrl="form.hero_img_1" @image-selected="(file) => handleImageSelected(file, 'hero_img_1')" @image-removed="() => handleImageRemoved('hero_img_1')"></ImageUp>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="hero_img_2" class="form-label">{{$t("hero_image2")}}
                        <span class="text-danger">*</span>
                      </label>
                      <ImageUp :initialImageUrl="form.hero_img_2" @image-selected="(file) => handleImageSelected(file, 'hero_img_2')" @image-removed="() => handleImageRemoved('hero_img_2')"></ImageUp>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="hero_img_3" class="form-label">{{$t("hero_image3")}}
                        <span class="text-danger">*</span>
                      </label>
                      <ImageUp :initialImageUrl="form.hero_img_3" @image-selected="(file) => handleImageSelected(file, 'hero_img_3')" @image-removed="() => handleImageRemoved('hero_img_3')"></ImageUp>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="hero_img_4" class="form-label">{{$t("hero_image4")}}
                        <span class="text-danger">*</span>
                      </label>
                      <ImageUp :initialImageUrl="form.hero_img_4" @image-selected="(file) => handleImageSelected(file, 'hero_img_4')" @image-removed="() => handleImageRemoved('hero_img_4')"></ImageUp>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="hero_img_5" class="form-label">{{$t("hero_image5")}}
                        <span class="text-danger">*</span>
                      </label>
                      <ImageUp :initialImageUrl="form.hero_img_5" @image-selected="(file) => handleImageSelected(file, 'hero_img_5')" @image-removed="() => handleImageRemoved('hero_img_5')"></ImageUp>
                    </div>
                  </div>
                 
                  <div class="card-header alert alert-success">
                      <h4 class="card-title mb-3">{{$t("lcms_modules_section")}}</h4>
                  </div>
                  <div class="col-12 mt-3">
                    <div class="mb-3">
                      <label for="modules_title" class="form-label">{{$t("lcms_modules_title")}}</label>
                      <input :readonly="app_for === 'demo'" type="text" class="form-control" :placeholder="$t('lcms_modules_title_placeholder')" id="modules_title" v-model="form.modules_title" />
                    </div>
                    <div class="mb-3">
                      <label for="modules_para" class="form-label">{{$t("lcms_modules_para")}}</label>
                      <textarea :readonly="app_for === 'demo'" rows="2" class="form-control" id="modules_para" v-model="form.modules_para"></textarea>
                      <small class="text-muted">{{$t("lcms_modules_section_help")}}</small>
                    </div>
                    <div class="mb-3">
                      <label for="modules_coming_soon" class="form-label">{{$t("lcms_modules_coming_soon")}}</label>
                      <input :readonly="app_for === 'demo'" type="text" class="form-control" placeholder="Coming soon" id="modules_coming_soon" v-model="form.modules_coming_soon" />
                    </div>
                  </div>
                  <div class="card-header alert alert-success">
                      <h4 class="card-title mb-3">{{$t("advantage_section")}}</h4>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="adv_title" class="form-label">{{$t("advantage_title")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_title')"  v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_title || 'Generate'}}</span>
                          </button>
                      </div>
                      <input type="text" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_advantage_title')" id="adv_title" v-model="form.adv_title" />
                      <span v-for="(error, index) in errors.adv_title" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="adv_para" class="form-label">{{$t("advantage_para")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_para')"  v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_para || 'Generate'}}</span>
                          </button>
                      </div>
                      <ckeditor :disabled="app_for === 'demo'" v-model="form.adv_para"  :editor="editor"></ckeditor>
                      <span v-for="(error, index) in errors.adv_para" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                   
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                       <div class="d-flex justify-content-between">                        
                        <label for="adv_box1_title" class="form-label">{{$t("sub_heading_1")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box1_title')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box1_title || 'Generate'}}</span>
                          </button>
                      </div>
                      <input type="text" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_sub_heading_2')" id="adv_box1_title" v-model="form.adv_box1_title" />
                      <span v-for="(error, index) in errors.adv_box1_title" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="adv_box1_para" class="form-label">{{$t("sub_heading_para_1")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box1_para')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box1_para || 'Generate'}}</span>
                          </button>
                      </div>
                      <ckeditor :disabled="app_for === 'demo'" v-model="form.adv_box1_para"  :editor="editor"></ckeditor>
                      <span v-for="(error, index) in errors.adv_box1_para" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="adv_box1_img" class="form-label">{{$t("advantage_image1")}}
                        <span class="text-danger">*</span>
                      </label>
                     <MultiUpload @files-selected="files => handleFilesSelected(files, 'adv_box1_img')" />
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="adv_box2_title" class="form-label">{{$t("sub_heading_2")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box2_title')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box2_title || 'Generate'}}</span>
                          </button>
                      </div>
                      <input type="text" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_sub_heading_2')" id="adv_box2_title" v-model="form.adv_box2_title" />
                      <span v-for="(error, index) in errors.adv_box2_title" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="adv_box2_para" class="form-label">{{$t("sub_heading_para_2")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box2_para')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box2_para || 'Generate'}}</span>
                          </button>
                      </div>
                      <ckeditor :disabled="app_for === 'demo'" v-model="form.adv_box2_para"  :editor="editor"></ckeditor>
                      <span v-for="(error, index) in errors.adv_box2_para" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="adv_box2_img" class="form-label">{{$t("advantage_image2")}}
                        <span class="text-danger">*</span>
                      </label>
                      <MultiUpload @files-selected="files => handleFilesSelected(files, 'adv_box2_img')" />
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                       <div class="d-flex justify-content-between">                        
                        <label for="adv_box3_title" class="form-label">{{$t("sub_heading_3")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box3_title')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box3_title || 'Generate'}}</span>
                          </button>
                      </div>
                      <input type="text" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_sub_heading_3')" id="adv_box3_title" v-model="form.adv_box3_title" />
                      <span v-for="(error, index) in errors.adv_box3_title" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between">                        
                        <label for="adv_box3_para" class="form-label">{{$t("sub_heading_para_3")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box3_para')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box3_para || 'Generate'}}</span>
                          </button>
                      </div>
                      <ckeditor :disabled="app_for === 'demo'" v-model="form.adv_box3_para"  :editor="editor"></ckeditor>
                      <span v-for="(error, index) in errors.adv_box3_para" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="adv_box3_img" class="form-label">{{$t("advantage_image3")}}
                        <span class="text-danger">*</span>
                      </label>
                      <MultiUpload @files-selected="files => handleFilesSelected(files, 'adv_box3_img')" />
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="adv_box4_title" class="form-label">{{$t("sub_heading_4")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box4_title')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box4_title || 'Generate'}}</span>
                          </button>
                      </div>
                      <input type="text" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_sub_heading_4')" id="adv_box4_title" v-model="form.adv_box4_title" />
                      <span v-for="(error, index) in errors.adv_box4_title" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                         <div class="d-flex justify-content-between">                        
                        <label for="adv_box4_para" class="form-label">{{$t("sub_heading_para_4")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box4_para')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box4_para || 'Generate'}}</span>
                          </button>
                      </div>
                      <ckeditor :disabled="app_for === 'demo'" v-model="form.adv_box4_para"  :editor="editor"></ckeditor>
                      <span v-for="(error, index) in errors.adv_box4_para" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                   <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="adv_box4_img" class="form-label">{{$t("advantage_image4")}}
                        <span class="text-danger">*</span>
                      </label>
                      <MultiUpload @files-selected="files => handleFilesSelected(files, 'adv_box4_img')" />
                    </div>
                  </div>
                   <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <div class="d-flex justify-content-between">                        
                        <label for="adv_box5_title" class="form-label">{{$t("sub_heading_5")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box5_title')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box5_title || 'Generate'}}</span>
                          </button>
                      </div>
                      <input type="text" :readonly="app_for === 'demo'" class="form-control" :placeholder="$t('enter_sub_heading_5')" id="adv_box5_title" v-model="form.adv_box5_title" />
                      <span v-for="(error, index) in errors.adv_box5_title" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                  <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                       <div class="d-flex justify-content-between">                        
                        <label for="adv_box5_para" class="form-label">{{$t("sub_heading_para_5")}}
                          <span class="text-danger">*</span>
                        </label>
                          <button type="submit" class="btn" @click.prevent="generateAiText('adv_box5_para')" v-if="enableOpenAI == 1"> 
                            <img src="@assets/images/ai-icon.jpg" alt="ai-icon" width="23px">
                            <span class="text-primary fs-16">{{ai_text.adv_box5_para || 'Generate'}}</span>
                          </button>
                      </div>
                      <ckeditor :disabled="app_for === 'demo'" v-model="form.adv_box5_para"  :editor="editor"></ckeditor>
                      <span v-for="(error, index) in errors.adv_box5_para" :key="index" class="text-danger">
                        {{ error }}
                      </span>
                    </div>
                  </div>
                   <div class="col-sm-6 mt-3">
                    <div class="mb-3">
                      <label for="adv_box5_img" class="form-label">{{$t("advantage_image5")}}
                        <span class="text-danger">*</span>
                      </label>
                      <MultiUpload @files-selected="files => handleFilesSelected(files, 'adv_box5_img')" />
                    </div>
                  </div>
                  <div class="col-lg-12">
                    <div class="text-end">
                      <button type="submit" class="btn btn-primary">{{ singlelandingpage ? 'Update' : 'Create' }}</button>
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
