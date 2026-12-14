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
  components: {
    Layout,
    PageHeader,
    Head,
    Link,
    Pagination,
    searchbar,
  },
  props: {
    app_for: String,
  },
  setup(props) {
    const searchTerm = ref('');
    const limit = ref(10);
    const results = ref([]);
    const paginator = ref({});
    const successMessage = ref('');
    const alertMessage = ref('');

    const dismissMessage = () => {
      successMessage.value = '';
      alertMessage.value = '';
    };

    const fetchDatas = async (page = 1) => {
      try {
        const response = await axios.get('/pharmacy-delivery/admin/banners/list', {
          params: { search: searchTerm.value, limit: limit.value, page },
        });
        results.value = response.data.results;
        paginator.value = response.data.paginator;
      } catch (error) {
        console.error('Failed to fetch banners', error);
      }
    };

    const fetchSearch = (value) => {
      searchTerm.value = value;
      fetchDatas(1);
    };

    const handlePageChanged = (page) => fetchDatas(page);

    const editData = (row) => router.get(`/pharmacy-delivery/admin/banners/edit/${row.id}`);

    const linkTypeLabel = (type) => {
      const map = {
        none: 'None',
        store: 'Store',
        category: 'Category',
        promo_code: 'Promo Code',
      };
      return map[type] || type;
    };

    const linkTypeBadge = (type) => {
      const map = {
        none: 'secondary',
        store: 'primary',
        category: 'success',
        promo_code: 'warning',
      };
      return `badge bg-${map[type] || 'secondary'}`;
    };

    const toggleActiveStatus = async (id, status) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title: 'Are you sure?',
        text: 'You are about to change the banner status.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes',
        cancelButtonText: 'Cancel',
      });

      if (!result.isConfirmed) return;

      try {
        await axios.post('/pharmacy-delivery/admin/banners/update-status', { id, status });
        const index = results.value.findIndex((item) => item.id === id);
        if (index !== -1) results.value[index].active = status;
        Swal.fire('Updated', 'Status updated successfully', 'success');
      } catch (error) {
        Swal.fire('Error', 'Failed to update status', 'error');
      }
    };

    const deleteModal = async (id) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title: 'Are you sure?',
        text: "You won't be able to revert this!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it!',
      });

      if (!result.isConfirmed) return;

      try {
        await axios.delete(`/pharmacy-delivery/admin/banners/delete/${id}`);
        results.value = results.value.filter((item) => item.id !== id);
        Swal.fire('Deleted', 'Banner deleted successfully', 'success');
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else {
          Swal.fire('Error', 'Failed to delete banner', 'error');
        }
      }
    };

    const formatDate = (dateStr) => {
      if (!dateStr) return '—';
      return new Date(dateStr).toLocaleDateString(undefined, {
        year: 'numeric', month: 'short', day: 'numeric',
      });
    };

    onMounted(() => fetchDatas(1));

    return {
      searchTerm, limit, results, paginator,
      successMessage, alertMessage, dismissMessage,
      fetchSearch, handlePageChanged, fetchDatas,
      editData, toggleActiveStatus, deleteModal,
      linkTypeLabel, linkTypeBadge, formatDate,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Banners" />
    <PageHeader title="Banners" pageTitle="Pharmacy" />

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
              <BCol md="3">
                <div class="d-flex align-items-center">
                  <label class="me-2 text-muted">Show</label>
                  <select v-model="limit" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
                    <option :value="10">10</option>
                    <option :value="25">25</option>
                    <option :value="50">50</option>
                  </select>
                  <label class="ms-2 text-muted">entries</label>
                </div>
              </BCol>
              <BCol md="auto" class="ms-auto">
                <div class="d-flex align-items-center gap-2">
                  <searchbar @search="fetchSearch" />
                  <Link href="/pharmacy-delivery/admin/banners/create">
                    <BButton variant="primary">
                      <i class="ri-add-line align-bottom me-1"></i>
                      Add Banner
                    </BButton>
                  </Link>
                </div>
              </BCol>
            </BRow>
          </BCardHeader>

          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th>Image</th>
                    <th>Title</th>
                    <th>Link type</th>
                    <th>Link target</th>
                    <th>Sort</th>
                    <th>Schedule</th>
                    <th>Status</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody v-if="results.length">
                  <tr v-for="row in results" :key="row.id">
                    <td>
                      <img
                        v-if="row.image_url"
                        :src="row.image_url"
                        alt=""
                        class="rounded"
                        style="width: 80px; height: 44px; object-fit: cover;"
                      />
                      <span v-else class="text-muted">—</span>
                    </td>
                    <td>{{ row.title }}</td>
                    <td>
                      <span :class="linkTypeBadge(row.link_type)">
                        {{ linkTypeLabel(row.link_type) }}
                      </span>
                    </td>
                    <td>
                      <span class="text-muted" style="max-width: 140px; display: inline-block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: bottom;">
                        {{ row.link_target || '—' }}
                      </span>
                    </td>
                    <td>{{ row.sort_order }}</td>
                    <td>
                      <span v-if="row.starts_at || row.ends_at" class="small text-muted">
                        {{ formatDate(row.starts_at) }} → {{ formatDate(row.ends_at) }}
                      </span>
                      <span v-else class="text-muted">Always</span>
                    </td>
                    <td>
                      <div
                        class="form-check form-switch form-switch-lg"
                        :class="{ 'form-switch-success': row.active }"
                      >
                        <input
                          class="form-check-input"
                          type="checkbox"
                          role="switch"
                          :checked="row.active"
                          :disabled="app_for === 'demo'"
                          @click.prevent="toggleActiveStatus(row.id, !row.active)"
                        />
                      </div>
                    </td>
                    <td>
                      <BButton
                        class="btn btn-soft-warning btn-sm m-1"
                        @click.prevent="editData(row)"
                      >
                        <i class="bx bxs-edit-alt"></i>
                      </BButton>
                      <BButton
                        class="btn btn-soft-danger btn-sm m-1"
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
                    <td colspan="8" class="text-center py-4">
                      <h5 class="text-muted mb-0">No banners found</h5>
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

    <div>
      <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show" role="alert">
        <div class="alert-content">
          <i class="ri-notification-off-line me-3 align-middle"></i>
          <strong>Success</strong> - {{ successMessage }}
          <button type="button" class="btn-close btn-close-success" @click="dismissMessage"></button>
        </div>
      </div>
      <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show" role="alert">
        <div class="alert-content">
          <i class="ri-notification-off-line me-3 align-middle"></i>
          <strong>Alert</strong> - {{ alertMessage }}
          <button type="button" class="btn-close btn-close-danger" @click="dismissMessage"></button>
        </div>
      </div>
    </div>
  </Layout>
</template>

<style scoped>
.custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 20px;
  z-index: 1050;
}
</style>
