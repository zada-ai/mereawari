<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: { app_for: String },
  data() {
    return { rows: [], loading: true };
  },
  computed: {
    /** Depth-first ordering so children sit under their parent. */
    tree() {
      const byParent = {};
      this.rows.forEach((r) => {
        (byParent[r.parent_id || 0] ||= []).push(r);
      });
      const out = [];
      const walk = (parent, depth) => (byParent[parent] || []).forEach((r) => {
        out.push({ ...r, depth });
        walk(r.id, depth + 1);
      });
      walk(0, 0);
      return out;
    },
  },
  mounted() {
    this.load();
  },
  methods: {
    async load() {
      this.loading = true;
      const { data } = await axios.get('/ecommerce/admin/categories/list');
      this.rows = data.categories;
      this.loading = false;
    },
    edit(row) {
      router.get(`/ecommerce/admin/categories/edit/${row.id}`);
    },
    async toggle(row) {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      await axios.post('/ecommerce/admin/categories/update-status', { id: row.id, status: !row.active });
      row.active = !row.active;
    },
    async remove(row) {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      const result = await Swal.fire({ title: 'Delete category?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      try {
        await axios.delete(`/ecommerce/admin/categories/delete/${row.id}`);
        this.rows = this.rows.filter((r) => r.id !== row.id);
      } catch (error) {
        Swal.fire('Cannot delete', error.response?.data?.alertMessage || 'Failed to delete category', 'error');
      }
    },
    pct(v) {
      return v === null || v === undefined ? 'Default' : `${v}%`;
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Categories" />
    <PageHeader title="Categories" pageTitle="Ecommerce" />
    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader class="border-0">
            <div class="d-flex justify-content-between align-items-center">
              <span class="text-muted">Commission and return rules set here apply to every seller's products in the category.</span>
              <Link href="/ecommerce/admin/categories/create">
                <BButton variant="primary"><i class="ri-add-line align-bottom me-1"></i>Add category</BButton>
              </Link>
            </div>
          </BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr><th>Category</th><th>Products</th><th>Commission</th><th>Return window</th><th>Returnable</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody v-if="tree.length">
                  <tr v-for="row in tree" :key="row.id">
                    <td :style="{ paddingLeft: `${row.depth * 24 + 8}px` }">
                      <img v-if="row.image_url" :src="row.image_url" alt="" class="rounded me-2" style="width: 32px; height: 32px; object-fit: cover" />
                      {{ row.name }}
                    </td>
                    <td>{{ row.products_count }}</td>
                    <td>{{ pct(row.commission_percent) }}</td>
                    <td>{{ row.return_window_days === null ? 'Default' : `${row.return_window_days} days` }}</td>
                    <td>{{ row.is_returnable ? 'Yes' : 'No' }}</td>
                    <td>
                      <div class="form-check form-switch form-switch-lg" :class="{ 'form-switch-success': row.active }">
                        <input class="form-check-input" type="checkbox" role="switch" :checked="row.active" :disabled="app_for === 'demo'" @click.prevent="toggle(row)" />
                      </div>
                    </td>
                    <td>
                      <BButton class="btn btn-soft-warning btn-sm m-1" @click.prevent="edit(row)"><i class="bx bxs-edit-alt"></i></BButton>
                      <BButton class="btn btn-soft-danger btn-sm m-1" :disabled="app_for === 'demo'" @click.prevent="remove(row)"><i class="bx bx-trash"></i></BButton>
                    </td>
                  </tr>
                </tbody>
                <tbody v-else>
                  <tr><td colspan="7" class="text-center py-4"><h5 class="text-muted mb-0">{{ loading ? 'Loading…' : 'No categories yet' }}</h5></td></tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
