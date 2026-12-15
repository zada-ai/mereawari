<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import searchbar from '@/Components/widgets/searchbar.vue';
import StoreOwnerSectionNav from './StoreOwnerSectionNav.vue';
import { ref, computed, onMounted } from 'vue';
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
    const loading = ref(false);

    const sectionActive = computed(() => props.queue);

    const workflowOptions = computed(() => {
      if (props.queue === 'approved') {
        return [
          { value: '', label: 'All statuses' },
          { value: 'approved', label: 'Approved' },
          { value: 'suspended', label: 'Suspended' },
        ];
      }

      return [
        { value: '', label: 'All statuses' },
        { value: 'pending', label: 'Pending' },
        { value: 'documents_submitted', label: 'Docs submitted' },
        { value: 'declined', label: 'Declined' },
      ];
    });

    const emptyMessage = computed(() => (
      props.queue === 'pending'
        ? 'No pending store owners found'
        : 'No approved store owners found'
    ));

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
      'bg-warning-subtle': status === 'pending' || status === 'documents_submitted',
      'text-warning': status === 'pending' || status === 'documents_submitted',
      'bg-success-subtle': status === 'approved',
      'text-success': status === 'approved',
      'bg-danger-subtle': status === 'declined',
      'text-danger': status === 'declined',
      'bg-secondary-subtle': status === 'suspended',
      'text-secondary': status === 'suspended',
    });

    const documentProgress = (row) => {
      const required = row.document_stats?.required || 0;
      const approved = row.document_stats?.approved || 0;
      if (!required) return 100;
      return Math.min(100, Math.round((approved / required) * 100));
    };

    const fetchDatas = async (page = 1) => {
      loading.value = true;
      try {
        const response = await axios.get('/food-delivery/admin/store-owners/list', {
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

    const viewOwner = (row) => router.get(`/food-delivery/admin/store-owners/show/${row.id}`);
    const openDocuments = (row) => router.get(`/food-delivery/admin/store-owners/${row.id}/documents`);
    const editOwner = (row) => router.get(`/food-delivery/admin/store-owners/edit/${row.id}`);

    const tryApprove = async (row) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }
      try {
        const response = await axios.get(`/food-delivery/admin/store-owners/${row.id}/approve`);
        if (response.data.data === 'uploaddocument') {
          const result = await Swal.fire({
            icon: 'warning',
            title: 'Documents incomplete',
            text: 'All required owner documents must be uploaded and approved first.',
            showCancelButton: true,
            confirmButtonText: 'Review documents',
            cancelButtonText: 'Close',
          });
          if (result.isConfirmed) {
            openDocuments(row);
          }
          return;
        }
        Swal.fire('Approved', response.data.successMessage || 'Store owner approved', 'success');
        fetchDatas(paginator.value.current_page || 1);
      } catch (error) {
        const msg = error.response?.data?.alertMessage || 'Failed to approve store owner';
        Swal.fire('Error', msg, 'error');
      }
    };

    const suspendOwner = async (row) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({
        title: 'Suspend this owner?',
        icon: 'warning',
        showCancelButton: true,
      });
      if (!result.isConfirmed) return;
      await axios.post('/food-delivery/admin/store-owners/update-status', {
        id: row.id,
        field: 'suspend',
      });
      Swal.fire('Updated', 'Owner suspended', 'success');
      fetchDatas(paginator.value.current_page || 1);
    };

    onMounted(() => fetchDatas(1));

    return {
      limit,
      workflowStatus,
      results,
      paginator,
      loading,
      sectionActive,
      workflowOptions,
      emptyMessage,
      fetchDatas,
      fetchSearch,
      handlePageChanged,
      viewOwner,
      openDocuments,
      editOwner,
      tryApprove,
      suspendOwner,
      statusLabel,
      statusClass,
      documentProgress,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="title" />
    <PageHeader :title="title" pageTitle="Food Delivery" />

    <StoreOwnerSectionNav :active="sectionActive" />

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
              <BCol md="3" lg="2">
                <select v-model="workflowStatus" class="form-select form-select-sm" @change="fetchDatas(1)">
                  <option v-for="option in workflowOptions" :key="option.value" :value="option.value">
                    {{ option.label }}
                  </option>
                </select>
              </BCol>
              <BCol md="auto" class="ms-auto">
                <div class="d-flex align-items-center gap-2">
                  <searchbar @search="fetchSearch" />
                  <Link v-if="queue === 'pending'" href="/food-delivery/admin/store-owners/create">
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
                    <th>Contact</th>
                    <th>Branches</th>
                    <th>Workflow</th>
                    <th>Documents</th>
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
                    <td>
                      <div>{{ row.mobile || '—' }}</div>
                    </td>
                    <td>
                      <span class="badge bg-light text-dark border">{{ row.stores_count ?? 0 }}</span>
                    </td>
                    <td>
                      <span :class="statusClass(row.status)">{{ statusLabel(row.status) }}</span>
                    </td>
                    <td style="min-width: 140px;">
                      <div class="d-flex align-items-center gap-2">
                        <div class="progress flex-grow-1" style="height: 6px;">
                          <div
                            class="progress-bar"
                            :class="documentProgress(row) === 100 ? 'bg-success' : 'bg-warning'"
                            role="progressbar"
                            :style="{ width: `${documentProgress(row)}%` }"
                          ></div>
                        </div>
                        <small class="text-muted text-nowrap">
                          {{ row.document_stats?.approved || 0 }}/{{ row.document_stats?.required || 0 }}
                        </small>
                      </div>
                    </td>
                    <td class="text-end text-nowrap">
                      <BButton
                        class="btn btn-soft-info btn-sm"
                        title="View profile"
                        @click.prevent="viewOwner(row)"
                      >
                        <i class="ri-eye-line"></i>
                      </BButton>
                      <BButton
                        class="btn btn-soft-primary btn-sm ms-1"
                        title="Documents"
                        @click.prevent="openDocuments(row)"
                      >
                        <i class="ri-file-list-3-line"></i>
                      </BButton>
                      <BButton
                        class="btn btn-soft-warning btn-sm ms-1"
                        title="Edit"
                        @click.prevent="editOwner(row)"
                      >
                        <i class="bx bxs-edit-alt"></i>
                      </BButton>
                      <BButton
                        v-if="queue === 'pending'"
                        class="btn btn-soft-success btn-sm ms-1"
                        title="Approve"
                        :disabled="app_for === 'demo'"
                        @click.prevent="tryApprove(row)"
                      >
                        <i class="ri-check-line"></i>
                      </BButton>
                      <BButton
                        v-if="queue === 'approved'"
                        class="btn btn-soft-danger btn-sm ms-1"
                        title="Suspend"
                        :disabled="app_for === 'demo'"
                        @click.prevent="suspendOwner(row)"
                      >
                        <i class="ri-forbid-line"></i>
                      </BButton>
                    </td>
                  </tr>
                </tbody>
                <tbody v-else>
                  <tr>
                    <td colspan="7" class="text-center py-5">
                      <i class="ri-user-search-line fs-2 text-muted d-block mb-2"></i>
                      <h5 class="text-muted mb-0">{{ emptyMessage }}</h5>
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
