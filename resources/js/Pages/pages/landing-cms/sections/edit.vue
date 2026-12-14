<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import Swal from "sweetalert2";
import { computed, ref } from "vue";
import { useI18n } from "vue-i18n";

const props = defineProps({
  section: Object,
  sectionFields: { type: Array, default: () => [] },
  sectionExtra: { type: Object, default: () => ({}) },
  settings: { type: Object, default: () => ({}) },
  extraOptions: { type: Object, default: () => ({}) },
  settingImages: { type: Object, default: () => ({}) },
  itemConfig: { type: Object, default: null },
  translations: { type: Object, default: () => ({}) },
  items: { type: Array, default: () => [] },
  languages: Array,
  defaultLocale: String,
  aiEnabled: Boolean,
  app_for: String,
});

const { t } = useI18n();
const page = usePage();

const codes = props.languages.map((language) => language.code);
const itemFields = props.itemConfig?.fields ?? [];
const maxItems = props.itemConfig?.max ?? 20;

const itemExtraDefs = Object.entries(props.itemConfig?.extra ?? {});
const itemLabels = props.itemConfig?.labels ?? {};
const labelFor = (field, fallback) => itemLabels[field] ?? fallback;
const extraEntries = Object.entries(props.sectionExtra);
const translatedExtra = extraEntries.filter(([, field]) => field.translatable !== false);
const sharedExtra = extraEntries.filter(([, field]) => field.translatable === false);

const toItem = (item) => ({
  id: item.id ?? null,
  icon: item.icon ?? '',
  link: item.link ?? '',
  value: item.value ?? '',
  is_active: item.is_active ?? true,
  image: null,
  image_url: item.image_url ?? null,
  translations: Object.fromEntries(codes.map((code) => [code, {
    title: item.translations?.[code]?.title ?? '',
    text: item.translations?.[code]?.text ?? '',
    extra: Object.fromEntries(itemExtraDefs.map(([key]) => [key, item.translations?.[code]?.extra?.[key] ?? ''])),
  }])),
});

const form = useForm({
  is_active: props.section.is_active,
  settings: Object.fromEntries(sharedExtra.filter(([, field]) => field.type !== 'image').map(([key, field]) => [key, props.settings?.[key] ?? (field.type === 'multiselect' ? [] : '')])),
  section_images: {},
  translations: Object.fromEntries(codes.map((code) => [code, {
    title: props.translations[code]?.title ?? '',
    subtitle: props.translations[code]?.subtitle ?? '',
    extra: Object.fromEntries(translatedExtra.map(([key]) => [key, props.translations[code]?.extra?.[key] ?? ''])),
  }])),
  items: props.items.map(toItem),
});

const activeLocale = ref(props.defaultLocale);
const translating = ref(false);
const isDefault = computed(() => activeLocale.value === props.defaultLocale);
const demo = computed(() => props.app_for === 'demo');
const success = computed(() => page.props.flash?.successMessage);
const direction = computed(() => (props.languages.find((l) => l.code === activeLocale.value)?.direction === 'rtl' ? 'rtl' : 'ltr'));
const has = (field) => itemFields.includes(field);

const filled = (code) => !!form.translations[code]?.title?.trim()
  || translatedExtra.some(([key]) => form.translations[code]?.extra?.[key]?.trim())
  || form.items.some((item) => item.translations[code]?.title?.trim());

const addItem = () => {
  if (form.items.length >= maxItems) return;
  form.items.push(toItem({ ...(props.itemConfig?.defaults ?? {}), translations: {} }));
};

const removeItem = (index) => form.items.splice(index, 1);

const moveItem = (index, offset) => {
  const target = index + offset;
  if (target < 0 || target >= form.items.length) return;
  const list = [...form.items];
  [list[index], list[target]] = [list[target], list[index]];
  form.items = list;
};

const imagePreviews = ref({ ...props.settingImages });

const onSectionImage = (key, event) => {
  const file = event.target.files[0];
  form.section_images[key] = file ?? null;
  if (file) imagePreviews.value[key] = URL.createObjectURL(file);
};

const onImage = (item, event) => {
  const file = event.target.files[0];
  item.image = file ?? null;
  if (file) item.image_url = URL.createObjectURL(file);
};

const itemError = (index, field) => form.errors[`items.${index}.translations.${activeLocale.value}.${field}`];

const translate = async () => {
  const source = {
    title: form.translations[props.defaultLocale].title,
    subtitle: form.translations[props.defaultLocale].subtitle,
    extra: form.translations[props.defaultLocale].extra,
    items: form.items.map((item) => ({
      title: item.translations[props.defaultLocale].title,
      text: item.translations[props.defaultLocale].text,
      extra: item.translations[props.defaultLocale].extra,
    })),
  };

  if (!source.title.trim() && !Object.values(source.extra).some((value) => value.trim()) && !source.items.some((item) => item.title.trim())) {
    Swal.fire(t('error'), t('lcms_fill_default_first'), 'warning');
    return;
  }

  translating.value = true;
  try {
    const { data } = await axios.post('/landing-cms/translate', {
      kind: 'section',
      from: props.defaultLocale,
      to: activeLocale.value,
      fields: source,
    });

    form.translations[activeLocale.value] = { title: data.fields.title, subtitle: data.fields.subtitle, extra: data.fields.extra ?? {} };
    form.items.forEach((item, index) => {
      item.translations[activeLocale.value] = {
        title: data.fields.items[index]?.title ?? '',
        text: data.fields.items[index]?.text ?? '',
        extra: Object.fromEntries(itemExtraDefs.map(([key]) => [key, data.fields.items[index]?.extra?.[key] ?? ''])),
      };
    });
  } catch (error) {
    Swal.fire(t('error'), error.response?.data?.message ?? t('lcms_translate_failed'), 'error');
  } finally {
    translating.value = false;
  }
};

const submit = () => form.post(`/landing-sections/update/${props.section.id}`, { forceFormData: true, preserveScroll: true });
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_landing_sections')" />
    <PageHeader :title="$t('edit')" :pageTitle="$t('lcms_landing_sections')" />
    <BRow>
      <BCol lg="12">
        <div v-if="success" class="alert alert-success alert-border-left">{{ success }}</div>
        <div v-if="demo" class="alert bg-warning border-warning fs-18"><strong>{{ $t('note') }} : <em>{{ $t('actions_restricted_due_to_demo_mode') }}</em></strong></div>

        <form @submit.prevent="submit">
          <BCard no-body>
            <BCardBody>
              <div class="d-flex justify-content-between align-items-center mb-1">
                <h5 class="mb-0">{{ section.label }}</h5>
                <div v-if="!section.fixed" class="form-check form-switch">
                  <input id="is_active" v-model="form.is_active" class="form-check-input" type="checkbox" role="switch" />
                  <label class="form-check-label" for="is_active">{{ $t('lcms_active') }}</label>
                </div>
              </div>
              <p class="text-muted mb-0">{{ section.description }}</p>
            </BCardBody>
          </BCard>

          <BCard v-if="sharedExtra.length" no-body>
            <BCardBody>
              <div class="row">
                <div v-for="[key, field] in sharedExtra" :key="key" class="col-md-6 mb-2">
                  <label class="form-label">{{ field.label }}</label>
                  <div v-if="field.type === 'image'">
                    <input type="file" accept="image/*" class="form-control" :disabled="demo" @change="onSectionImage(key, $event)" />
                    <img v-if="imagePreviews[key]" :src="imagePreviews[key]" class="mt-2 rounded d-block" style="max-height: 90px" alt="" />
                  </div>
                  <div v-else-if="field.type === 'color'" class="d-flex align-items-center gap-2">
                    <input v-model="form.settings[key]" type="color" class="form-control form-control-color" :disabled="demo" style="width: 56px" />
                    <input v-model="form.settings[key]" type="text" maxlength="7" class="form-control" style="max-width: 140px" placeholder="#0d9488" :disabled="demo" />
                  </div>
                  <select v-else-if="field.type === 'select'" v-model="form.settings[key]" class="form-select" :disabled="demo">
                    <option v-for="(label, value) in field.options" :key="value" :value="value">{{ label }}</option>
                  </select>
                  <div v-else-if="field.type === 'multiselect'" class="border rounded p-2" style="max-height: 180px; overflow-y: auto">
                    <div v-for="option in extraOptions[key] ?? []" :key="option.value" class="form-check">
                      <input :id="`${key}-${option.value}`" v-model="form.settings[key]" :value="option.value" type="checkbox" class="form-check-input" :disabled="demo" />
                      <label class="form-check-label" :for="`${key}-${option.value}`">{{ option.label }}</label>
                    </div>
                    <span v-if="!(extraOptions[key] ?? []).length" class="text-muted">{{ $t('lcms_no_options') }}</span>
                  </div>
                  <input v-else v-model="form.settings[key]" :type="field.type === 'number' ? 'number' : 'text'" :min="field.type === 'number' ? 0 : undefined" class="form-control" :disabled="demo" />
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

              <div :dir="direction">
                <div v-if="sectionFields.includes('title')" class="mb-3">
                  <label class="form-label">{{ $t('lcms_section_heading') }}</label>
                  <input v-model="form.translations[activeLocale].title" type="text" class="form-control" :disabled="demo" />
                </div>
                <div v-if="sectionFields.includes('subtitle')" class="mb-3">
                  <label class="form-label">{{ $t('lcms_section_intro') }}</label>
                  <textarea v-model="form.translations[activeLocale].subtitle" rows="2" class="form-control" :disabled="demo"></textarea>
                </div>
                <div v-for="[key, field] in translatedExtra" :key="key" class="mb-3">
                  <label class="form-label">{{ field.label }}</label>
                  <input v-model="form.translations[activeLocale].extra[key]" type="text" class="form-control" :disabled="demo" />
                </div>
              </div>
            </BCardBody>
          </BCard>

          <BCard v-if="itemConfig" no-body>
            <BCardBody>
              <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="mb-0">{{ itemConfig.label }} ({{ form.items.length }}/{{ maxItems }})</h6>
                <button type="button" class="btn btn-sm btn-soft-success" :disabled="form.items.length >= maxItems || demo" @click="addItem">
                  <i class="ri-add-line me-1"></i>{{ $t('lcms_add_item') }}
                </button>
              </div>

              <div v-for="(item, index) in form.items" :key="item.id ?? `new-${index}`" class="border rounded p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                  <strong>{{ itemConfig.label }} {{ index + 1 }}</strong>
                  <div>
                    <div class="form-check form-switch d-inline-block me-3 align-middle">
                      <input v-model="item.is_active" class="form-check-input" type="checkbox" role="switch" :id="`item-active-${index}`" />
                      <label class="form-check-label" :for="`item-active-${index}`">{{ $t('lcms_active') }}</label>
                    </div>
                    <button type="button" class="btn btn-sm btn-soft-secondary me-1" :disabled="index === 0" @click="moveItem(index, -1)"><i class="ri-arrow-up-line"></i></button>
                    <button type="button" class="btn btn-sm btn-soft-secondary me-1" :disabled="index === form.items.length - 1" @click="moveItem(index, 1)"><i class="ri-arrow-down-line"></i></button>
                    <button type="button" class="btn btn-sm btn-soft-danger" :disabled="demo" @click="removeItem(index)"><i class="ri-delete-bin-line"></i></button>
                  </div>
                </div>

                <div class="row">
                  <div v-if="has('icon')" class="col-md-4 mb-2">
                    <label class="form-label">{{ $t('lcms_icon_class') }}</label>
                    <input v-model="item.icon" type="text" class="form-control" placeholder="ri-user-smile-line" :disabled="demo" />
                  </div>
                  <div v-if="has('value')" class="col-md-4 mb-2">
                    <label class="form-label">{{ labelFor('value', $t('lcms_value')) }}</label>
                    <input v-model="item.value" type="text" class="form-control" placeholder="50,000+" :disabled="demo" />
                  </div>
                  <div v-if="has('link')" class="col-md-4 mb-2">
                    <label class="form-label">{{ labelFor('link', $t('lcms_item_link')) }}</label>
                    <input v-model="item.link" type="text" class="form-control" :disabled="demo" />
                  </div>
                  <div v-if="has('image')" class="col-md-4 mb-2">
                    <label class="form-label">{{ labelFor('image', $t('lcms_image')) }}</label>
                    <input type="file" accept="image/*" class="form-control" @change="onImage(item, $event)" />
                    <img v-if="item.image_url" :src="item.image_url" class="mt-2 rounded" style="max-height: 50px" alt="" />
                  </div>
                </div>

                <div v-if="has('title') || has('text')" class="row" :dir="direction">
                  <div v-if="has('title')" class="mb-2" :class="has('text') ? 'col-md-5' : 'col-12'">
                    <label class="form-label">{{ labelFor('title', $t('lcms_item_label')) }} <span v-if="isDefault" class="text-danger">*</span></label>
                    <input v-model="item.translations[activeLocale].title" type="text" class="form-control" :disabled="demo" />
                    <div v-if="itemError(index, 'title')" class="text-danger">{{ itemError(index, 'title') }}</div>
                  </div>
                  <div v-if="has('text')" class="mb-2" :class="has('title') ? 'col-md-7' : 'col-12'">
                    <label class="form-label">{{ labelFor('text', $t('lcms_item_text')) }}</label>
                    <textarea v-model="item.translations[activeLocale].text" rows="2" class="form-control" :disabled="demo"></textarea>
                  </div>
                </div>
                <div v-if="itemExtraDefs.length" class="row" :dir="direction">
                  <div v-for="[key, field] in itemExtraDefs" :key="key" class="col-md-6 mb-2">
                    <label class="form-label">{{ field.label }}</label>
                    <input v-model="item.translations[activeLocale].extra[key]" type="text" class="form-control" :disabled="demo" />
                  </div>
                </div>
              </div>

              <p v-if="!form.items.length" class="text-muted mb-0">{{ $t('lcms_no_items') }}</p>
            </BCardBody>
          </BCard>

          <div class="text-end mb-4">
            <Link href="/landing-sections" class="btn btn-light me-2">{{ $t('cancel') }}</Link>
            <button type="submit" class="btn btn-primary" :disabled="form.processing || demo">{{ $t('save') }}</button>
          </div>
        </form>
      </BCol>
    </BRow>
  </Layout>
</template>
