<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import CKEditor from "@ckeditor/ckeditor5-vue";
import ClassicEditor from "@ckeditor/ckeditor5-build-classic";
import axios from "axios";
import Swal from "sweetalert2";
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";

const props = defineProps({
  page: Object,
  translations: { type: Object, default: () => ({}) },
  languages: Array,
  defaultLocale: String,
  aiEnabled: Boolean,
  app_for: String,
});

const ckeditor = CKEditor.component;
const editor = ClassicEditor;
const { t } = useI18n();
const inertiaPage = usePage();

const initial = {};
props.languages.forEach((language) => {
  const saved = props.translations[language.code];
  initial[language.code] = { title: saved?.title ?? '', body: saved?.body ?? '' };
});

const form = useForm({ is_active: props.page.is_active, translations: initial });

const activeLocale = ref(props.defaultLocale);
const translating = ref(false);
const current = computed(() => form.translations[activeLocale.value]);
const isDefault = computed(() => activeLocale.value === props.defaultLocale);
const demo = computed(() => props.app_for === 'demo');
const success = computed(() => inertiaPage.props.flash?.successMessage);
const filled = (code) => !!form.translations[code]?.title?.trim();
const titleError = computed(() => form.errors[`translations.${activeLocale.value}.title`]);

const translate = async () => {
  const source = form.translations[props.defaultLocale];
  if (!source?.title?.trim()) {
    Swal.fire(t('error'), t('lcms_fill_default_first'), 'warning');
    return;
  }

  translating.value = true;
  try {
    const { data } = await axios.post('/landing-cms/translate', {
      kind: 'page',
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

const submit = () => form.post(`/landing-legal-pages/update/${props.page.id}`, { preserveScroll: true });
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_legal_pages')" />
    <PageHeader :title="$t('edit')" :pageTitle="$t('lcms_legal_pages')" />
    <BRow>
      <BCol lg="12">
        <div v-if="success" class="alert alert-success alert-border-left">{{ success }}</div>
        <div v-if="demo" class="alert bg-warning border-warning fs-18"><strong>{{ $t('note') }} : <em>{{ $t('actions_restricted_due_to_demo_mode') }}</em></strong></div>

        <form @submit.prevent="submit">
          <BCard no-body>
            <BCardBody>
              <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="mb-0"><code>/{{ page.slug }}</code></h5>
                <div class="form-check form-switch">
                  <input id="is_active" v-model="form.is_active" class="form-check-input" type="checkbox" role="switch" />
                  <label class="form-check-label" for="is_active">{{ $t('lcms_active') }}</label>
                </div>
              </div>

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
                <small class="text-muted ms-2">{{ translating ? $t('lcms_translate_long') : $t('lcms_translate_help') }}</small>
              </div>

              <div :dir="languages.find((l) => l.code === activeLocale)?.direction === 'rtl' ? 'rtl' : 'ltr'">
                <div class="mb-3">
                  <label class="form-label">{{ $t('title') }} <span v-if="isDefault" class="text-danger">*</span></label>
                  <input v-model="current.title" type="text" class="form-control" :disabled="demo" />
                  <div v-if="titleError" class="text-danger">{{ titleError }}</div>
                </div>
                <div class="mb-3">
                  <label class="form-label">{{ $t('lcms_content') }}</label>
                  <ckeditor :key="activeLocale" v-model="current.body" :editor="editor" :disabled="demo"></ckeditor>
                </div>
              </div>
            </BCardBody>
          </BCard>

          <div class="text-end mb-4">
            <Link href="/landing-legal-pages" class="btn btn-light me-2">{{ $t('cancel') }}</Link>
            <button type="submit" class="btn btn-primary" :disabled="form.processing || demo">{{ $t('save') }}</button>
          </div>
        </form>
      </BCol>
    </BRow>
  </Layout>
</template>
