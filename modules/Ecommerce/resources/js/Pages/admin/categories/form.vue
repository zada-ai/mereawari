<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: { category: { type: Object, default: null }, parents: Array, app_for: String },
  data() {
    const c = this.category;

    return {
      form: {
        name: c?.name || '',
        parent_id: c?.parent_id || '',
        sort_order: c?.sort_order ?? 0,
        active: c ? !!c.active : true,
        commission_percent: c?.commission_percent ?? '',
        return_window_days: c?.return_window_days ?? '',
        is_returnable: c ? !!c.is_returnable : true,
      },
      image: null,
      errors: {},
      saving: false,
    };
  },
  methods: {
    async save() {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      this.saving = true;
      this.errors = {};
      const body = new FormData();
      Object.entries(this.form).forEach(([k, v]) => {
        if (typeof v === 'boolean') body.append(k, v ? '1' : '0');
        else if (v !== '' && v !== null) body.append(k, v);
      });
      if (this.image) body.append('image', this.image);
      try {
        const url = this.category ? `/ecommerce/admin/categories/update/${this.category.id}` : '/ecommerce/admin/categories/store';
        await axios.post(url, body);
        router.get('/ecommerce/admin/categories');
      } catch (error) {
        if (error.response?.status === 422) this.errors = error.response.data.errors || {};
        else Swal.fire('Error', error.response?.data?.alertMessage || 'Could not save the category.', 'error');
      } finally {
        this.saving = false;
      }
    },
    err(field) {
      return this.errors[field]?.[0];
    },
  },
};
</script>

<template>
  <Layout>
    <Head :title="category ? 'Edit Category' : 'Add Category'" />
    <PageHeader :title="category ? 'Edit category' : 'Add category'" pageTitle="Ecommerce" />
    <BRow>
      <BCol lg="8">
        <BCard no-body>
          <BCardBody>
            <form @submit.prevent="save">
              <div class="row g-3">
                <div class="col-md-8">
                  <label class="form-label">Name</label>
                  <input v-model="form.name" type="text" class="form-control" required />
                  <div v-if="err('name')" class="text-danger small">{{ err('name') }}</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Sort order</label>
                  <input v-model="form.sort_order" type="number" min="0" class="form-control" />
                </div>
                <div class="col-md-6">
                  <label class="form-label">Parent category</label>
                  <select v-model="form.parent_id" class="form-select">
                    <option value="">None (top level)</option>
                    <option v-for="p in parents" :key="p.id" :value="p.id">{{ p.name }}</option>
                  </select>
                  <div v-if="err('parent_id')" class="text-danger small">{{ err('parent_id') }}</div>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Image</label>
                  <input type="file" accept="image/*" class="form-control" @change="image = $event.target.files[0]" />
                </div>
                <div class="col-md-4">
                  <label class="form-label">Commission (%)</label>
                  <input v-model="form.commission_percent" type="number" min="0" max="100" step="any" class="form-control" placeholder="Use default" />
                  <div class="form-text">Blank = parent category, then the global default.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Return window (days)</label>
                  <input v-model="form.return_window_days" type="number" min="0" max="365" class="form-control" placeholder="Use default" />
                </div>
                <div class="col-md-4 d-flex flex-column justify-content-end">
                  <div class="form-check form-switch mb-2">
                    <input id="returnable" v-model="form.is_returnable" class="form-check-input" type="checkbox" />
                    <label for="returnable" class="form-check-label">Items are returnable</label>
                  </div>
                  <div class="form-check form-switch">
                    <input id="active" v-model="form.active" class="form-check-input" type="checkbox" />
                    <label for="active" class="form-check-label">Active</label>
                  </div>
                </div>
              </div>
              <div class="mt-4 d-flex justify-content-end gap-2">
                <BButton variant="light" @click.prevent="router.get('/ecommerce/admin/categories')">Cancel</BButton>
                <BButton type="submit" variant="primary" :disabled="saving">{{ saving ? 'Saving…' : 'Save' }}</BButton>
              </div>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
