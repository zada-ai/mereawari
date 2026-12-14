<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import FoodPayoutHelp from '../../../Components/FoodPayoutHelp.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link, Pagination, FoodPayoutHelp },
  props: { app_for: String },
  setup(props) {
    const limit = ref(10);
    const results = ref([]);
    const paginator = ref({});
    const loading = ref(false);

    const fetchDatas = async (page = 1) => {
      loading.value = true;
      try {
        const { data } = await axios.get('/food-delivery/admin/payout-methods/list', {
          params: { limit: limit.value, page },
        });
        results.value = data.results || [];
        paginator.value = data.paginator || {};
      } finally {
        loading.value = false;
      }
    };

    const editData = (row) => router.get(`/food-delivery/admin/payout-methods/edit/${row.id}`);

    const toggleActiveStatus = async (id, status) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      const ok = await Swal.fire({
        title: 'Change status?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes',
      });

      if (!ok.isConfirmed) return;

      await axios.post('/food-delivery/admin/payout-methods/update-status', { id, status });
      const index = results.value.findIndex((item) => item.id === id);
      if (index !== -1) results.value[index].active = status;
      Swal.fire('Updated', 'Status updated successfully.', 'success');
    };

    const deleteModal = async (id) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      const ok = await Swal.fire({
        title: 'Delete method?',
        text: 'Stores using this method may lose payout details.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete',
      });

      if (!ok.isConfirmed) return;

      await axios.delete(`/food-delivery/admin/payout-methods/delete/${id}`);
      results.value = results.value.filter((item) => item.id !== id);
      Swal.fire('Deleted', 'Payout method deleted.', 'success');
    };

    onMounted(fetchDatas);

    return {
      limit,
      results,
      paginator,
      loading,
      fetchDatas,
      editData,
      toggleActiveStatus,
      deleteModal,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Store Payout Methods" />
    <PageHeader title="Store Payout Methods" pageTitle="Food Delivery" />

    <FoodPayoutHelp context="adminPayoutMethods" />

    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader class="border-0">
            <BRow class="g-2 align-items-center">
              <BCol md="auto">
                <label class="me-2 text-muted">Show</label>
                <select v-model="limit" class="form-select form-select-sm d-inline-block w-auto" @change="fetchDatas(1)">
                  <option :value="10">10</option>
                  <option :value="25">25</option>
                  <option :value="50">50</option>
                </select>
              </BCol>
              <BCol md="auto" class="ms-auto">
                <Link href="/food-delivery/admin/payout-methods/create">
                  <BButton variant="primary"><i class="ri-add-line me-1"></i> Add method</BButton>
                </Link>
              </BCol>
            </BRow>
          </BCardHeader>

          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th>Method</th>
                    <th>Fields</th>
                    <th>Status</th>
                    <th>Action</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="loading">
                    <td colspan="4" class="text-center text-muted py-4">Loading…</td>
                  </tr>
                  <tr v-else-if="!results.length">
                    <td colspan="4" class="text-center text-muted py-4">No payout methods configured yet.</td>
                  </tr>
                  <tr v-for="row in results" :key="row.id">
                    <td>{{ row.method_name }}</td>
                    <td>{{ (row.field_names || []).join(', ') }}</td>
                    <td>
                      <div class="form-check form-switch form-switch-lg form-switch-success">
                        <input
                          class="form-check-input"
                          type="checkbox"
                          role="switch"
                          :checked="row.active"
                          @click.prevent="toggleActiveStatus(row.id, !row.active)"
                        />
                      </div>
                    </td>
                    <td>
                      <BButton class="btn btn-soft-primary btn-sm me-1" @click="editData(row)"><i class="ri-pencil-line"></i></BButton>
                      <BButton class="btn btn-soft-danger btn-sm" @click="deleteModal(row.id)"><i class="ri-delete-bin-line"></i></BButton>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <Pagination v-if="paginator.total" :paginator="paginator" @page-changed="fetchDatas" />
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
