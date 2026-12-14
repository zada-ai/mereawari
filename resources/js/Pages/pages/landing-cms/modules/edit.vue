<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import Swal from "sweetalert2";
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";

const props = defineProps({
  module: Object,
  translations: { type: Object, default: () => ({}) },
  languages: Array,
  defaultLocale: String,
  aiEnabled: Boolean,
  app_for: String,
});

const { t } = useI18n();
const page = usePage();
const MAX_STEPS = 8;

const blank = () => ({ name: '', tagline: '', cta_label: '', steps: [] });

const initial = {};
props.languages.forEach((language) => {
  const saved = props.translations[language.code];
  initial[language.code] = saved
    ? { name: saved.name ?? '', tagline: saved.tagline ?? '', cta_label: saved.cta_label ?? '', steps: (saved.steps ?? []).map((s) => ({ ...s })) }
    : blank();
});

const form = useForm({
  icon: props.module.icon ?? '',
  cta_url: props.module.cta_url ?? '',
  is_active: props.module.is_active,
  image: null,
  screenshot: null,
  screenshot_is_mockup: props.module.screenshot_is_mockup ?? false,
  translations: initial,
});

const activeLocale = ref(props.defaultLocale);
const translating = ref(false);
const current = computed(() => form.translations[activeLocale.value]);
const isDefault = computed(() => activeLocale.value === props.defaultLocale);
const demo = computed(() => props.app_for === 'demo');
const success = computed(() => page.props.flash?.successMessage);

const filled = (code) => !!form.translations[code]?.name?.trim();
const errorFor = (field) => form.errors[`translations.${activeLocale.value}.${field}`];

const addStep = () => {
  if (current.value.steps.length < MAX_STEPS) current.value.steps.push({ title: '', text: '' });
};

const removeStep = (index) => current.value.steps.splice(index, 1);

const preview = ref(props.module.image_url);
const onImage = (event) => {
  const file = event.target.files[0];
  form.image = file ?? null;
  if (file) preview.value = URL.createObjectURL(file);
};

const shotPreview = ref(props.module.screenshot_url);
const onScreenshot = (event) => {
  const file = event.target.files[0];
  form.screenshot = file ?? null;
  if (file) shotPreview.value = URL.createObjectURL(file);
};

const translate = async () => {
  const source = form.translations[props.defaultLocale];
  if (!source?.name?.trim()) {
    Swal.fire(t('error'), t('lcms_fill_default_first'), 'warning');
    return;
  }

  translating.value = true;
  try {
    const { data } = await axios.post('/landing-cms/translate', {
      kind: 'module',
      from: props.defaultLocale,
      to: activeLocale.value,
      fields: source,
    });
    form.translations[activeLocale.value] = data.fields;
  } catch (error) {
    Swal.fire(t('error'), error.response?.data?.message ?? t('lcms_translate_failed'), 'error');
  } finally {
    translating.value = false;
  }
};

const submit = () => form.post(`/landing-modules/update/${props.module.id}`, { forceFormData: true, preserveScroll: true });
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_landing_modules')" />
    <PageHeader :title="$t('edit')" :pageTitle="$t('lcms_landing_modules')" />
    <BRow>
      <BCol lg="12">
        <div v-if="success" class="alert alert-success alert-border-left">{{ success }}</div>
        <div v-if="demo" class="alert bg-warning border-warning fs-18"><strong>{{ $t('note') }} : <em>{{ $t('actions_restricted_due_to_demo_mode') }}</em></strong></div>

        <form @submit.prevent="submit">
          <BCard no-body>
            <BCardBody>
              <h5 class="mb-3">{{ $t('lcms_general') }} <span class="badge bg-light text-body ms-2">{{ module.key }}</span></h5>
              <div class="row">
                <div class="col-md-4 mb-3">
                  <label class="form-label">{{ $t('lcms_icon_class') }}</label>
                  <input v-model="form.icon" type="text" class="form-control" placeholder="ri-restaurant-line" />
                  <small class="text-muted">{{ $t('lcms_icon_help') }}</small>
                  <div v-if="form.errors.icon" class="text-danger">{{ form.errors.icon }}</div>
                </div>
                <div class="col-md-4 mb-3">
                  <label class="form-label">{{ $t('lcms_image') }}</label>
                  <input type="file" accept="image/*" class="form-control" @change="onImage" />
                  <img v-if="preview" :src="preview" class="mt-2 rounded" style="max-height: 60px" alt="" />
                  <div v-if="form.errors.image" class="text-danger">{{ form.errors.image }}</div>
                </div>
                <div class="col-md-4 mb-3">
                  <label class="form-label">{{ $t('lcms_screenshot') }}</label>
                  <input type="file" accept="image/*" class="form-control" @change="onScreenshot" />
                  <small class="text-muted">{{ $t('lcms_screenshot_help') }}</small>
                  <div class="form-check mt-2">
                    <input id="shot_is_mockup" v-model="form.screenshot_is_mockup" type="checkbox" class="form-check-input" />
                    <label class="form-check-label" for="shot_is_mockup">{{ $t('lcms_screenshot_is_mockup') }}</label>
                  </div>
                  <img v-if="shotPreview" :src="shotPreview" class="mt-2 rounded d-block" style="max-height: 110px" alt="" />
                  <div v-if="form.errors.screenshot" class="text-danger">{{ form.errors.screenshot }}</div>
                </div>
                <div class="col-md-4 mb-3">
                  <label class="form-label">{{ $t('lcms_cta_url') }}</label>
                  <input v-model="form.cta_url" type="text" class="form-control" :placeholder="$t('lcms_cta_url_placeholder')" />
                  <small class="text-muted">{{ $t('lcms_cta_url_help') }}</small>
                </div>
                <div class="col-12">
                  <div class="form-check form-switch">
                    <input id="is_active" v-model="form.is_active" class="form-check-input" type="checkbox" role="switch" />
                    <label class="form-check-label" for="is_active">{{ $t('lcms_active') }}</label>
                  </div>
                </div>
              </div>
            </BCardBody>
          </BCard>

          <BCard no-body>
            <BCardBody>
              <ul class="nav nav-tabs nav-tabs-custom mb-3">
                <li v-for="language in languages" :key="language.code" class="nav-item">
                  <a href="#" class="nav-link" :class="{ active: activeLocale === language.code }" @click.prevent="activeLocale = language.code">
                    {{ language.name }}
                    <span v-if="language.is_default" class="badge bg-primary-subtle text-primary ms-1">{{ $t('lcms_default') }}</span>
                    <i v-if="filled(language.code)" class="ri-check-line text-success ms-1"></i>
                  </a>
                </li>
              </ul>

              <div v-if="aiEnabled && !isDefault" class="mb-3">
                <button type="button" class="btn btn-soft-primary" :disabled="translating || demo" @click="translate">
                  <span v-if="translating" class="spinner-border spinner-border-sm me-1"></span>
                  <i v-else class="ri-translate-2 me-1"></i>{{ $t('lcms_translate_from_default') }}
                </button>
                <small class="text-muted ms-2">{{ $t('lcms_translate_help') }}</small>
              </div>

              <div class="row" :dir="languages.find((l) => l.code === activeLocale)?.direction === 'rtl' ? 'rtl' : 'ltr'">
                <div class="col-md-6 mb-3">
                  <label class="form-label">{{ $t('name') }} <span v-if="isDefault" class="text-danger">*</span></label>
                  <input v-model="current.name" type="text" class="form-control" :disabled="demo" />
                  <div v-if="errorFor('name')" class="text-danger">{{ errorFor('name') }}</div>
                </div>
                <div class="col-md-6 mb-3">
                  <label class="form-label">{{ $t('lcms_cta_label') }}</label>
                  <input v-model="current.cta_label" type="text" class="form-control" :disabled="demo" />
                </div>
                <div class="col-12 mb-3">
                  <label class="form-label">{{ $t('lcms_tagline') }}</label>
                  <input v-model="current.tagline" type="text" class="form-control" :disabled="demo" />
                </div>

                <div class="col-12">
                  <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">{{ $t('lcms_how_it_works') }}</h6>
                    <button type="button" class="btn btn-sm btn-soft-success" :disabled="current.steps.length >= 8 || demo" @click="addStep">
                      <i class="ri-add-line me-1"></i>{{ $t('lcms_add_step') }}
                    </button>
                  </div>
                  <div v-for="(step, index) in current.steps" :key="index" class="border rounded p-3 mb-2">
                    <div class="d-flex justify-content-between mb-2">
                      <strong>{{ $t('lcms_step') }} {{ index + 1 }}</strong>
                      <button type="button" class="btn btn-sm btn-soft-danger" :disabled="demo" @click="removeStep(index)"><i class="ri-delete-bin-line"></i></button>
                    </div>
                    <input v-model="step.title" type="text" class="form-control mb-2" :placeholder="$t('title')" :disabled="demo" />
                    <textarea v-model="step.text" rows="2" class="form-control" :placeholder="$t('lcms_step_text')" :disabled="demo"></textarea>
                  </div>
                  <p v-if="!current.steps.length" class="text-muted">{{ $t('lcms_no_steps') }}</p>
                </div>
              </div>
            </BCardBody>
          </BCard>

          <div class="text-end mb-4">
            <Link href="/landing-modules" class="btn btn-light me-2">{{ $t('cancel') }}</Link>
            <button type="submit" class="btn btn-primary" :disabled="form.processing || demo">{{ $t('save') }}</button>
          </div>
        </form>
      </BCol>
    </BRow>
  </Layout>
</template>
