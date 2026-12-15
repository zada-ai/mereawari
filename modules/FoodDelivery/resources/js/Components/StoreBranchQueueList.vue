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
  props: {
    queue: { type: String, required: true },
    title: { type: String, required: true },
    app_for: String,
  },
  setup(props) {
    const limit = ref(10);
    const workflowStatus = ref('');
    const results = ref([]);
    const paginator = ref({});
    const searchTerm = ref('');

    const statusLabel = (status) => {
      const map = {
        pending: 'Pending',
        documents_submitted: 'Docs submitted',
        approved: 'Approved',
        declined: 'Declined',
        suspended: 'Suspended',
      };
      return map[status] || status || '—';
    };

    const statusClass = (status) => ({
      badge: true,
      'bg-warning': status === 'pending' || status === 'documents_submitted',
      'bg-success': status === 'approved',
      'bg-danger': status === 'declined',
      'bg-secondary': status === 'suspended',
    });

    const fetchDatas = async (page = 1) => {
      const response = await axios.get('/food-delivery/admin/stores/list', {
        params: {
          queue: props.queue,
          limit: limit.value,
          page,
          search: searchTerm.value,
          workflow_status: workflowStatus.value || undefined,
        },
      });
      results.value = response.data.results;
      paginator.value = response.data.paginator;
    };

    const fetchSearch = (value) => {
      searchTerm.value = value;
      fetchDatas(1);
    };

    const editBranch = (row) => router.get(`/food-delivery/admin/stores/edit/${row.id}`);
    const openMenu = (row) => router.get(`/food-delivery/admin/stores/${row.id}/menu`);
    const openDocuments = (row) => router.get(`/food-delivery/admin/stores/${row.id}/documents`);

    const tryApprove = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }
      try {
        const response = await axios.get(`/food-delivery/admin/stores/${row.id}/approve`);
        if (response.data.data === 'uploaddocument') {
          const result = await Swal.fire({
            icon: 'warning',
            title: 'Documents incomplete',
            text: 'Owner must be approved and all required branch documents must be approved first.',
            showCancelButton: true,
            confirmButtonText: 'Review documents',
            cancelButtonText: 'Close',
          });
          if (result.isConfirmed) {
            openDocuments(row);
          }
          return;
        }
        Swal.fire('Approved', response.data.successMessage || 'Branch approved', 'success');
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        const msg = error.response?.data?.alertMessage || 'Failed to approve branch';
        Swal.fire('Error', msg, 'error');
      }
    };

    const suspendBranch = async (row) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Suspend this branch?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post('/food-delivery/admin/stores/update-status', {
        id: row.id,
        field: 'suspend',
      });
      Swal.fire('Updated', 'Branch suspended', 'success');
      fetchDatas(paginator.value.current_page || 1);
    };

    onMounted(() => fetchDatas(1));

    return {
      limit, workflowStatus, results, paginator, fetchDatas, fetchSearch,
      editBranch, openMenu, openDocuments, tryApprove, suspendBranch, statusLabel, statusClass,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="title" />
    <PageHeader :title="title" pageTitle="Food Delivery" />

    <BCard no-body>
      <BCardHeader class="border-0">
        <BRow class="align-items-center g-2">
          <BCol md="3">
            <select v-model="limit" class="form-select form-select-sm w-auto" @change="fetchDatas(1)">
              <option :value="10">10</option>
              <option :value="25">25</option>
              <option :value="50">50</option>
            </select>
          </BCol>
          <BCol md="3">
            <select v-model="workflowStatus" class="form-select form-select-sm" @change="fetchDatas(1)">
              <option value="">All statuses</option>
              <option value="pending">Pending</option>
              <option value="documents_submitted">Docs submitted</option>
              <option value="declined">Declined</option>
            </select>
          </BCol>
          <BCol md="auto" class="ms-auto d-flex gap-2">
            <searchbar @search="fetchSearch" />
            <Link v-if="queue === 'pending'" href="/food-delivery/admin/stores/create" class="btn btn-primary btn-sm">
              <i class="ri-add-line"></i> Add branch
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
                <th>Status</th>
                <th>Documents</th>
                <th>Active</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody v-if="results.length">
              <tr v-for="row in results" :key="row.id">
                <td>{{ row.name }}</td>
                <td>{{ row.owner_name }}</td>
                <td>{{ row.service_location?.name || '—' }}</td>
                <td><span :class="statusClass(row.status)">{{ statusLabel(row.status) }}</span></td>
                <td>
                  <small class="text-muted">
                    {{ row.document_stats?.approved || 0 }}/{{ row.document_stats?.required || 0 }} approved
                  </small>
                </td>
                <td>
                  <span class="badge" :class="row.active ? 'bg-success' : 'bg-secondary'">
                    {{ row.active ? 'Yes' : 'No' }}
                  </span>
                </td>
                <td class="text-nowrap">
                  <BButton class="btn btn-soft-warning btn-sm m-1" @click.prevent="editBranch(row)"><i class="bx bxs-edit-alt"></i></BButton>
                  <BButton class="btn btn-soft-success btn-sm m-1" @click.prevent="openMenu(row)" title="Menu"><i class="ri-restaurant-2-line"></i></BButton>
                  <BButton class="btn btn-soft-primary btn-sm m-1" @click.prevent="openDocuments(row)"><i class="ri-file-list-3-line"></i></BButton>
                  <BButton
                    v-if="queue === 'pending'"
                    class="btn btn-soft-success btn-sm m-1"
                    :disabled="app_for === 'demo'"
                    @click.prevent="tryApprove(row)"
                  >
                    Approve
                  </BButton>
                  <BButton
                    v-if="queue === 'approved'"
                    class="btn btn-soft-danger btn-sm m-1"
                    :disabled="app_for === 'demo'"
                    @click.prevent="suspendBranch(row)"
                  >
                    Suspend
                  </BButton>
                </td>
              </tr>
            </tbody>
            <tbody v-else>
              <tr><td colspan="7" class="text-center text-muted py-4">No records found</td></tr>
            </tbody>
          </table>
        </div>
      </BCardBody>
    </BCard>

    <Pagination :paginator="paginator" @page-changed="fetchDatas" />
  </Layout>
</template>
