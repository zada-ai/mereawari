<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { errorText } from '../../../composables/courierStatus';

const blank = () => ({
  id: null, code: '', surcharge: 0, default_fragile: false, blocked: false, sort_order: 0, active: true,
  image_url: null, translations: {},
});

export default {
  components: { Layout, PageHeader, Head },
  props: {
    categories: { type: Array, default: () => [] },
    languages: { type: Array, default: () => [] },
    default_locale: { type: String, default: 'en' },
    ai_enabled: Boolean,
    app_for: String,
  },
  setup(props) {
    const list = ref(props.categories.map((c) => ({ ...c })));
    const form = ref(null);
    const activeLocale = ref(props.default_locale);
    const imageFile = ref(null);
    const preview = ref(null);
    const removeImage = ref(false);
    const saving = ref(false);
    const translating = ref(false);
    const formError = ref('');
    const isDemo = computed(() => props.app_for === 'demo');

    const row = (locale) => {
      if (!form.value.translations[locale]) form.value.translations[locale] = { name: '', description: '' };
      return form.value.translations[locale];
    };
    const nameOf = (c) => c.translations?.[props.default_locale]?.name || Object.values(c.translations || {})[0]?.name || c.code;
    const filled = (locale) => !!form.value?.translations?.[locale]?.name;

    const edit = (category) => {
      formError.value = '';
      imageFile.value = null;
      removeImage.value = false;
      form.value = category ? JSON.parse(JSON.stringify(category)) : blank();
      if (Array.isArray(form.value.translations)) form.value.translations = {};
      preview.value = form.value.image_url;
      activeLocale.value = props.default_locale;
    };

    const onImage = (e) => {
      const file = e.target.files?.[0];
      if (!file) return;
      imageFile.value = file;
      removeImage.value = false;
      preview.value = URL.createObjectURL(file);
    };
    const clearImage = () => { imageFile.value = null; preview.value = null; removeImage.value = true; };

    const save = async () => {
      formError.value = '';
      saving.value = true;
      try {
        const f = form.value;
        const body = new FormData();
        body.append('code', f.code);
        body.append('surcharge', f.surcharge ?? 0);
        body.append('sort_order', f.sort_order ?? 0);
        ['default_fragile', 'blocked', 'active'].forEach((k) => body.append(k, f[k] ? '1' : '0'));
        body.append('remove_image', removeImage.value ? '1' : '0');
        if (imageFile.value) body.append('image', imageFile.value);
        props.languages.forEach((l) => {
          const t = f.translations[l.code] || {};
          body.append(`translations[${l.code}][name]`, t.name || '');
          body.append(`translations[${l.code}][description]`, t.description || '');
        });

        const { data } = await axios.post(f.id ? `/courier/admin/categories/${f.id}` : '/courier/admin/categories', body);
        const saved = data.category;
        const i = list.value.findIndex((c) => c.id === saved.id);
        if (i >= 0) list.value[i] = saved; else list.value.push(saved);
        list.value.sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
        form.value = null;
      } catch (e) {
        formError.value = errorText(e);
      } finally {
        saving.value = false;
      }
    };

    const remove = async (category) => {
      const ok = await Swal.fire({ title: `Delete "${nameOf(category)}"?`, text: 'Existing orders keep their price history.', icon: 'warning', showCancelButton: true });
      if (!ok.isConfirmed) return;
      try {
        await axios.delete(`/courier/admin/categories/${category.id}`);
        list.value = list.value.filter((c) => c.id !== category.id);
      } catch (e) {
        Swal.fire('Could not delete', errorText(e), 'error');
      }
    };

    // Fill the current language tab from the default language; the admin reviews it before saving.
    const translate = async () => {
      const source = form.value.translations[props.default_locale];
      if (!source?.name) { formError.value = 'Fill in the default language first.'; return; }
      formError.value = '';
      translating.value = true;
      try {
        const { data } = await axios.post('/courier/admin/categories/translate', {
          kind: 'category', from: props.default_locale, to: activeLocale.value,
          fields: { name: source.name, description: source.description || '' },
        });
        const target = row(activeLocale.value);
        target.name = data.fields.name;
        target.description = data.fields.description;
      } catch (e) {
        formError.value = errorText(e);
      } finally {
        translating.value = false;
      }
    };

    return { list, form, activeLocale, preview, saving, translating, formError, isDemo, row, nameOf, filled, edit, onImage, clearImage, save, remove, translate, languages: props.languages, default_locale: props.default_locale, ai_enabled: props.ai_enabled };
  },
};
</script>

<template>
  <Layout>
    <Head title="Parcel Categories" />
    <PageHeader title="Parcel Categories" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div v-if="isDemo" class="alert alert-warning border-0">Changes are disabled in demo mode.</div>

    <div class="card border-0 shadow-sm">
      <div class="card-header d-flex align-items-center justify-content-between">
        <div>
          <h5 class="mb-0">What are you sending?</h5>
          <small class="text-muted">Customers pick one for each parcel. The surcharge is a flat amount added per parcel. A blocked category is shown as something we do not carry and cannot be ordered.</small>
        </div>
        <button class="btn btn-primary btn-sm" @click="edit(null)">+ Add category</button>
      </div>
      <div class="card-body">
        <div v-if="form" class="border rounded p-3 mb-3 bg-light">
          <h6>{{ form.id ? 'Edit category' : 'New category' }}</h6>
          <div v-if="formError" class="alert alert-danger py-2 small">{{ formError }}</div>

          <div class="row g-2 mb-3">
            <div class="col-md-3"><label class="form-label small mb-1">Code</label><input v-model="form.code" class="form-control form-control-sm" maxlength="40" placeholder="gifts" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Surcharge / parcel</label><input v-model.number="form.surcharge" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Sort order</label><input v-model.number="form.sort_order" type="number" min="0" class="form-control form-control-sm" /></div>
            <div class="col-md-5">
              <label class="form-label small mb-1">Image</label>
              <input type="file" accept="image/*" class="form-control form-control-sm" @change="onImage" />
              <div v-if="preview" class="mt-1 d-flex align-items-center gap-2">
                <img :src="preview" alt="" style="height: 40px; width: 40px; object-fit: contain" />
                <button class="btn btn-link btn-sm text-danger p-0" type="button" @click="clearImage">Remove</button>
              </div>
            </div>
            <div class="col-md-3"><div class="form-check form-switch"><input id="cat-fragile" v-model="form.default_fragile" type="checkbox" class="form-check-input" /><label for="cat-fragile" class="form-check-label">Handle with care (fragile by default)</label></div></div>
            <div class="col-md-3"><div class="form-check form-switch"><input id="cat-blocked" v-model="form.blocked" type="checkbox" class="form-check-input" /><label for="cat-blocked" class="form-check-label">Blocked (cannot be ordered)</label></div></div>
            <div class="col-md-3"><div class="form-check form-switch"><input id="cat-active" v-model="form.active" type="checkbox" class="form-check-input" /><label for="cat-active" class="form-check-label">Active</label></div></div>
          </div>

          <ul class="nav nav-tabs nav-tabs-custom mb-3">
            <li v-for="l in languages" :key="l.code" class="nav-item">
              <a href="#" class="nav-link" :class="{ active: activeLocale === l.code }" @click.prevent="activeLocale = l.code">
                {{ l.name }}
                <span v-if="l.is_default" class="badge bg-primary-subtle text-primary ms-1">Default</span>
                <i v-if="filled(l.code)" class="ri-check-line text-success ms-1"></i>
              </a>
            </li>
          </ul>
          <div class="row g-2">
            <div class="col-md-4"><label class="form-label small mb-1">Name</label><input v-model="row(activeLocale).name" class="form-control form-control-sm" maxlength="80" :dir="languages.find((l) => l.code === activeLocale)?.direction === 'rtl' ? 'rtl' : 'ltr'" /></div>
            <div class="col-md-8"><label class="form-label small mb-1">Short description</label><input v-model="row(activeLocale).description" class="form-control form-control-sm" maxlength="255" :dir="languages.find((l) => l.code === activeLocale)?.direction === 'rtl' ? 'rtl' : 'ltr'" /></div>
          </div>
          <div v-if="ai_enabled && activeLocale !== default_locale" class="mt-2">
            <button class="btn btn-soft-primary btn-sm" type="button" :disabled="translating" @click="translate">{{ translating ? 'Translating…' : 'Translate from default language' }}</button>
            <small class="text-muted ms-2">Review the result, then save.</small>
          </div>

          <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary btn-sm" :disabled="saving" @click="save">{{ saving ? 'Saving…' : 'Save category' }}</button>
            <button class="btn btn-light btn-sm" @click="form = null">Cancel</button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active"><tr><th>Order</th><th></th><th>Name</th><th>Code</th><th>Surcharge / parcel</th><th>Fragile</th><th>Blocked</th><th>Active</th><th></th></tr></thead>
            <tbody v-if="list.length">
              <tr v-for="c in list" :key="c.id">
                <td>{{ c.sort_order }}</td>
                <td><img v-if="c.image_url" :src="c.image_url" alt="" style="height: 32px; width: 32px; object-fit: contain" /></td>
                <td>{{ nameOf(c) }}</td>
                <td><code>{{ c.code }}</code></td>
                <td>{{ c.surcharge }}</td>
                <td>{{ c.default_fragile ? 'Yes' : '—' }}</td>
                <td><span v-if="c.blocked" class="badge bg-danger">Blocked</span><span v-else>—</span></td>
                <td><span class="badge" :class="c.active ? 'bg-success' : 'bg-secondary'">{{ c.active ? 'Yes' : 'No' }}</span></td>
                <td>
                  <button class="btn btn-soft-warning btn-sm m-1" @click="edit(c)"><i class="bx bxs-edit-alt"></i></button>
                  <button class="btn btn-soft-danger btn-sm m-1" :disabled="isDemo" @click="remove(c)"><i class="bx bx-trash"></i></button>
                </td>
              </tr>
            </tbody>
            <tbody v-else><tr><td colspan="9" class="text-center py-4 text-muted">No categories yet. Customers can still send parcels; they just will not be asked what they are sending.</td></tr></tbody>
          </table>
        </div>
      </div>
    </div>
  </Layout>
</template>
