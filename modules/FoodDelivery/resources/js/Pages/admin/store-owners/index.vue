<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import searchbar from '@/Components/widgets/searchbar.vue';
import StoreOwnerSectionNav from '../../../Components/StoreOwnerSectionNav.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Link,
    Pagination,
    searchbar,
    StoreOwnerSectionNav,
  },
  props: { app_for: String },
  setup(props) {
    const limit = ref(10);
    const results = ref([]);
    const paginator = ref({});
    const searchTerm = ref('');
    const loading = ref(false);

    const fetchDatas = async (page = 1) => {
      loading.value = true;
      try {
        const response = await axios.get('/food-delivery/admin/store-owners/list', {
          params: { limit: limit.value, page, search: searchTerm.value },
        });
        results.value = response.data.results;
        paginator.value = response.data.paginator;
      } catch (error) {
        console.error('Failed to fetch store owners', error);
      } finally {
        loading.value = false;
      }
    };

    const fetchSearch = (value) => {
      searchTerm.value = value;
      fetchDatas(1);
    };

    const handlePageChanged = (page) => fetchDatas(page);

    const editData = (row) => router.get(`/food-delivery/admin/store-owners/edit/${row.id}`);
    const viewOwner = (row) => router.get(`/food-delivery/admin/store-owners/show/${row.id}`);
    const openDocuments = (row) => router.get(`/food-delivery/admin/store-owners/${row.id}/documents`);
    const openStaff = (row) => router.get(`/food-delivery/admin/store-owners/${row.id}/staff`);

    const toggleStatus = async (id, field, status) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const result = await Swal.fire({ title: 'Are you sure?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post('/food-delivery/admin/store-owners/update-status', { id, field, status });
      const row = results.value.find((item) => item.id === id);
      if (row) row[field] = status;
      Swal.fire('Updated', 'Status updated successfully', 'success');
    };

    const deleteModal = async (id) => {
      if (props.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      const result = await Swal.fire({ title: 'Delete store owner?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`/food-delivery/admin/store-owners/delete/${id}`);
      results.value = results.value.filter((item) => item.id !== id);
      Swal.fire('Deleted', 'Store owner deleted', 'success');
    };

    onMounted(() => fetchDatas(1));

    return {
      limit,
      results,
      paginator,
      loading,
      fetchDatas,
      fetchSearch,
      handlePageChanged,
      editData,
      viewOwner,
      openDocuments,
      openStaff,
      toggleStatus,
      deleteModal,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Store Owners" />
    <PageHeader title="Store Owners" pageTitle="Food Delivery" />

    <StoreOwnerSectionNav active="all" />

    <BRow>
      <BCol lg="12">
        <BCard v-if="app_for === 'demo'" class="mb-3">
          <BCardBody>
            <div class="alert bg-warning border-warning mb-0" role="alert">
              <strong>Note:</strong> Actions are restricted in demo mode.
            </div>
          </BCardBody>
        </BCard>

        <BCard no-body>
          <BCardHeader class="border-0">
            <BRow class="g-2 align-items-center">
              <BCol md="3" lg="2">
                <div class="d-flex align-items-center">
                  <label class="me-2 text-muted text-nowrap">Show</label>
                  <select v-model="limit" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
                    <option :value="10">10</option>
                    <option :value="25">25</option>
                    <option :value="50">50</option>
                  </select>
                  <label class="ms-2 text-muted text-nowrap">entries</label>
                </div>
              </BCol>
              <BCol md="auto" class="ms-auto">
                <div class="d-flex align-items-center gap-2">
                  <searchbar @search="fetchSearch" />
                  <Link href="/food-delivery/admin/store-owners/create">
                    <BButton variant="primary">
                      <i class="ri-add-line align-bottom me-1"></i>
                      Add Store Owner
                    </BButton>
                  </Link>
                </div>
              </BCol>
            </BRow>
          </BCardHeader>

          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div v-if="loading" class="text-center text-muted py-5">
              <div class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></div>
              Loading store owners…
            </div>
            <div v-else class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th>Owner</th>
                    <th>Company</th>
                    <th>Mobile</th>
                    <th>Branches</th>
                    <th>Approved</th>
                    <th>Active</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody v-if="results.length">
                  <tr v-for="row in results" :key="row.id">
                    <td>
                      <div class="fw-medium">{{ row.owner_name }}</div>
                      <small class="text-muted">{{ row.email || '—' }}</small>
                    </td>
                    <td>{{ row.company_name || '—' }}</td>
                    <td>{{ row.mobile }}</td>
                    <td>
                      <span class="badge bg-light text-dark border">{{ row.stores_count ?? row.branch_count ?? 0 }}</span>
                    </td>
                    <td>
                      <div class="form-check form-switch" :class="{ 'form-switch-success': row.approve }">
                        <input
                          class="form-check-input"
                          type="checkbox"
                          :checked="row.approve"
                          :disabled="app_for === 'demo'"
                          @click.prevent="toggleStatus(row.id, 'approve', !row.approve)"
                        />
                      </div>
                    </td>
                    <td>
                      <div class="form-check form-switch" :class="{ 'form-switch-success': row.active }">
                        <input
                          class="form-check-input"
                          type="checkbox"
                          :checked="row.active"
                          :disabled="app_for === 'demo'"
                          @click.prevent="toggleStatus(row.id, 'active', !row.active)"
                        />
                      </div>
                    </td>
                    <td class="text-end text-nowrap">
                      <BButton class="btn btn-soft-info btn-sm" title="View" @click.prevent="viewOwner(row)">
                        <i class="ri-eye-line"></i>
                      </BButton>
                      <BButton class="btn btn-soft-primary btn-sm ms-1" title="Documents" @click.prevent="openDocuments(row)">
                        <i class="ri-file-list-3-line"></i>
                      </BButton>
                      <BButton class="btn btn-soft-success btn-sm ms-1" title="Staff" @click.prevent="openStaff(row)">
                        <i class="ri-team-line"></i>
                      </BButton>
                      <BButton class="btn btn-soft-warning btn-sm ms-1" title="Edit" @click.prevent="editData(row)">
                        <i class="bx bxs-edit-alt"></i>
                      </BButton>
                      <BButton
                        class="btn btn-soft-danger btn-sm ms-1"
                        title="Delete"
                        :disabled="app_for === 'demo'"
                        @click.prevent="deleteModal(row.id)"
                      >
                        <i class="bx bx-trash"></i>
                      </BButton>
                    </td>
                  </tr>
                </tbody>
                <tbody v-else>
                  <tr>
                    <td colspan="7" class="text-center py-5">
                      <i class="ri-user-search-line fs-2 text-muted d-block mb-2"></i>
                      <h5 class="text-muted mb-0">No store owners found</h5>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <Pagination :paginator="paginator" @page-changed="handlePageChanged" />
  </Layout>
</template>
