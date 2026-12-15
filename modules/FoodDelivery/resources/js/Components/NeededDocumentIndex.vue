<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link, Pagination },
  props: {
    app_for: String,
    basePath: { type: String, required: true },
    title: { type: String, required: true },
  },
  setup(props) {
    const limit = ref(10);
    const results = ref([]);
    const paginator = ref({});
    const alertMessage = ref('');

    const fetchDatas = async (page = 1) => {
      const response = await axios.get(`${props.basePath}/list`, {
        params: { limit: limit.value, page },
      });
      results.value = response.data.results;
      paginator.value = response.data.paginator;
    };

    const editData = (row) => router.get(`${props.basePath}/edit/${row.id}`);

    const toggleActiveStatus = async (id, status) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const result = await Swal.fire({
        title: 'Are you sure?',
        text: 'You are about to change status',
        icon: 'warning',
        showCancelButton: true,
      });
      if (!result.isConfirmed) return;
      await axios.post(`${props.basePath}/update-status`, { id, status });
      const index = results.value.findIndex((item) => item.id === id);
      if (index !== -1) results.value[index].active = status;
      Swal.fire('Updated', 'Status updated successfully', 'success');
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
        await axios.delete(`${props.basePath}/delete/${id}`);
        results.value = results.value.filter((item) => item.id !== id);
        Swal.fire('Deleted', 'Document deleted successfully', 'success');
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else {
          Swal.fire('Error', 'Failed to delete document', 'error');
        }
      }
    };

    onMounted(() => fetchDatas(1));

    return {
      limit, results, paginator, alertMessage, fetchDatas, editData, toggleActiveStatus, deleteModal,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="title" />
    <PageHeader :title="title" pageTitle="Food Delivery" />

    <BRow>
      <BCol lg="12">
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
                </div>
              </BCol>
              <BCol md="auto" class="ms-auto">
                <Link :href="`${basePath}/create`">
                  <BButton variant="primary">
                    <i class="ri-add-line align-bottom me-1"></i>
                    Add Document
                  </BButton>
                </Link>
              </BCol>
            </BRow>
          </BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th>Name</th>
                    <th>Image type</th>
                    <th>Has expiry</th>
                    <th>Required</th>
                    <th>Status</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody v-if="results.length">
                  <tr v-for="row in results" :key="row.id">
                    <td>{{ row.name }}</td>
                    <td>{{ row.image_type || '—' }}</td>
                    <td>{{ row.has_expiry_date ? 'Yes' : 'No' }}</td>
                    <td>{{ row.is_required ? 'Yes' : 'No' }}</td>
                    <td>
                      <div class="form-check form-switch form-switch-lg" :class="{ 'form-switch-success': row.active }">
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
                      <BButton class="btn btn-soft-warning btn-sm m-1" @click.prevent="editData(row)">
                        <i class="bx bxs-edit-alt"></i>
                      </BButton>
                      <BButton class="btn btn-soft-danger btn-sm m-1" :disabled="app_for === 'demo'" @click.prevent="deleteModal(row.id)">
                        <i class="bx bx-trash"></i>
                      </BButton>
                    </td>
                  </tr>
                </tbody>
                <tbody v-else>
                  <tr><td colspan="6" class="text-center py-4 text-muted">No documents found</td></tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <Pagination :paginator="paginator" @page-changed="fetchDatas" />

    <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show">
      <div class="alert-content">{{ alertMessage }}</div>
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
