<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import searchbar from '@/Components/widgets/searchbar.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link, Pagination, searchbar },
  props: { app_for: String },
  setup(props) {
    const limit = ref(10);
    const results = ref([]);
    const paginator = ref({});
    const searchTerm = ref('');

    const fetchDatas = async (page = 1) => {
      const response = await axios.get('/food-delivery/admin/stores/list', {
        params: { limit: limit.value, page, search: searchTerm.value },
      });
      results.value = response.data.results;
      paginator.value = response.data.paginator;
    };

    const fetchSearch = (value) => {
      searchTerm.value = value;
      fetchDatas(1);
    };

    const editData = (row) => router.get(`/food-delivery/admin/stores/edit/${row.id}`);

    const toggleStatus = async (id, field, status) => {
      if (props.app_for === 'demo') return Swal.fire('Error', 'Not authorised', 'error');
      const result = await Swal.fire({ title: 'Are you sure?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post('/food-delivery/admin/stores/update-status', { id, field, status });
      const row = results.value.find((item) => item.id === id);
      if (row) row[field] = status;
      Swal.fire('Updated', 'Status updated', 'success');
    };

    const deleteModal = async (id) => {
      if (props.app_for === 'demo') return Swal.fire('Error', 'Not authorised', 'error');
      const result = await Swal.fire({ title: 'Delete branch?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`/food-delivery/admin/stores/delete/${id}`);
      results.value = results.value.filter((item) => item.id !== id);
      Swal.fire('Deleted', 'Branch deleted', 'success');
    };

    onMounted(() => fetchDatas(1));

    return { limit, results, paginator, fetchDatas, fetchSearch, editData, toggleStatus, deleteModal, router };
  },
};
</script>

<template>
  <Layout>
    <Head title="Restaurants" />
    <PageHeader title="Restaurants (Branches)" pageTitle="Food Delivery" />

    <BCard no-body>
      <BCardHeader class="border-0">
        <BRow class="align-items-center g-2">
          <BCol md="auto" class="ms-auto d-flex gap-2">
            <searchbar @search="fetchSearch" />
            <Link href="/food-delivery/admin/stores/create">
              <BButton variant="primary"><i class="ri-add-line me-1"></i>Add Branch</BButton>
            </Link>
          </BCol>
        </BRow>
      </BCardHeader>
      <BCardBody class="border border-dashed border-end-0 border-start-0">
        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active">
              <tr>
                <th>Branch</th>
                <th>Owner</th>
                <th>Location</th>
                <th>Cuisines</th>
                <th>Approved</th>
                <th>Active</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody v-if="results.length">
              <tr v-for="row in results" :key="row.id">
                <td>
                  <div class="d-flex align-items-center gap-2">
                    <img v-if="row.logo_url" :src="row.logo_url" alt="" class="rounded" style="width:36px;height:36px;object-fit:cover;" />
                    <div>
                      <div>{{ row.name }}</div>
                      <small class="text-muted">{{ row.branch_code || row.slug }}</small>
                    </div>
                  </div>
                </td>
                <td>{{ row.owner_name }}</td>
                <td>{{ row.service_location?.name || '—' }}</td>
                <td>{{ row.cuisine_names }}</td>
                <td>
                  <div class="form-check form-switch" :class="{ 'form-switch-success': row.approve }">
                    <input class="form-check-input" type="checkbox" :checked="row.approve" :disabled="app_for === 'demo'" @click.prevent="toggleStatus(row.id, 'approve', !row.approve)" />
                  </div>
                </td>
                <td>
                  <div class="form-check form-switch" :class="{ 'form-switch-success': row.active }">
                    <input class="form-check-input" type="checkbox" :checked="row.active" :disabled="app_for === 'demo'" @click.prevent="toggleStatus(row.id, 'active', !row.active)" />
                  </div>
                </td>
                <td>
                  <BButton class="btn btn-soft-success btn-sm m-1" @click.prevent="router.get(`/food-delivery/admin/stores/${row.id}/menu`)" title="Menu"><i class="ri-restaurant-2-line"></i></BButton>
                  <BButton class="btn btn-soft-primary btn-sm m-1" @click.prevent="router.get(`/food-delivery/admin/stores/${row.id}/documents`)"><i class="ri-file-list-3-line"></i></BButton>
                  <BButton class="btn btn-soft-warning btn-sm m-1" @click.prevent="editData(row)"><i class="bx bxs-edit-alt"></i></BButton>
                  <BButton class="btn btn-soft-danger btn-sm m-1" :disabled="app_for === 'demo'" @click.prevent="deleteModal(row.id)"><i class="bx bx-trash"></i></BButton>
                </td>
              </tr>
            </tbody>
            <tbody v-else><tr><td colspan="7" class="text-center text-muted py-4">No branches found</td></tr></tbody>
          </table>
        </div>
      </BCardBody>
    </BCard>

    <Pagination :paginator="paginator" @page-changed="fetchDatas" />
  </Layout>
</template>
