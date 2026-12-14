<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: { app_for: String },
  data() {
    return { rows: [], loading: true, editing: null, name: '', logo: null, errors: {}, saving: false };
  },
  mounted() {
    this.load();
  },
  methods: {
    async load() {
      this.loading = true;
      const { data } = await axios.get('/ecommerce/admin/brands/list');
      this.rows = data.brands;
      this.loading = false;
    },
    startEdit(row) {
      this.editing = row;
      this.name = row.name;
      this.logo = null;
    },
    reset() {
      this.editing = null;
      this.name = '';
      this.logo = null;
      this.errors = {};
      if (this.$refs.logoInput) this.$refs.logoInput.value = '';
    },
    async save() {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      this.saving = true;
      this.errors = {};
      const body = new FormData();
      body.append('name', this.name);
      body.append('active', this.editing ? (this.editing.active ? '1' : '0') : '1');
      if (this.logo) body.append('logo', this.logo);
      try {
        const url = this.editing ? `/ecommerce/admin/brands/update/${this.editing.id}` : '/ecommerce/admin/brands/store';
        await axios.post(url, body);
        this.reset();
        await this.load();
      } catch (error) {
        if (error.response?.status === 422) this.errors = error.response.data.errors || {};
        else Swal.fire('Error', 'Could not save the brand.', 'error');
      } finally {
        this.saving = false;
      }
    },
    async toggle(row) {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      await axios.post('/ecommerce/admin/brands/update-status', { id: row.id, status: !row.active });
      row.active = !row.active;
    },
    async remove(row) {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      const result = await Swal.fire({ title: 'Delete brand?', text: 'Products keep selling without a brand.', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`/ecommerce/admin/brands/delete/${row.id}`);
      this.rows = this.rows.filter((r) => r.id !== row.id);
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Brands" />
    <PageHeader title="Brands" pageTitle="Ecommerce" />
    <BRow>
      <BCol lg="4">
        <BCard no-body>
          <BCardBody>
            <h5 class="mb-3">{{ editing ? 'Edit brand' : 'Add brand' }}</h5>
            <form @submit.prevent="save">
              <label class="form-label">Name</label>
              <input v-model="name" type="text" class="form-control mb-1" required />
              <div v-if="errors.name" class="text-danger small mb-2">{{ errors.name[0] }}</div>
              <label class="form-label mt-2">Logo</label>
              <input ref="logoInput" type="file" accept="image/*" class="form-control" @change="logo = $event.target.files[0]" />
              <div class="mt-3 d-flex gap-2">
                <BButton type="submit" variant="primary" :disabled="saving">{{ editing ? 'Update' : 'Add' }}</BButton>
                <BButton v-if="editing" variant="light" @click.prevent="reset">Cancel</BButton>
              </div>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="8">
        <BCard no-body>
          <BCardBody>
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active"><tr><th>Brand</th><th>Products</th><th>Status</th><th>Action</th></tr></thead>
                <tbody v-if="rows.length">
                  <tr v-for="row in rows" :key="row.id">
                    <td>
                      <img v-if="row.logo_url" :src="row.logo_url" alt="" class="rounded me-2" style="width: 32px; height: 32px; object-fit: contain" />
                      {{ row.name }}
                    </td>
                    <td>{{ row.products_count }}</td>
                    <td>
                      <div class="form-check form-switch form-switch-lg" :class="{ 'form-switch-success': row.active }">
                        <input class="form-check-input" type="checkbox" role="switch" :checked="row.active" :disabled="app_for === 'demo'" @click.prevent="toggle(row)" />
                      </div>
                    </td>
                    <td>
                      <BButton class="btn btn-soft-warning btn-sm m-1" @click.prevent="startEdit(row)"><i class="bx bxs-edit-alt"></i></BButton>
                      <BButton class="btn btn-soft-danger btn-sm m-1" :disabled="app_for === 'demo'" @click.prevent="remove(row)"><i class="bx bx-trash"></i></BButton>
                    </td>
                  </tr>
                </tbody>
                <tbody v-else>
                  <tr><td colspan="4" class="text-center py-4"><h5 class="text-muted mb-0">{{ loading ? 'Loading…' : 'No brands yet' }}</h5></td></tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
