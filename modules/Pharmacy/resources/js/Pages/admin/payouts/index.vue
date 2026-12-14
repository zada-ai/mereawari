<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import PharmacyPayoutHelp from '../../../Components/PharmacyPayoutHelp.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, PharmacyPayoutHelp },
  props: { app_for: String },
  setup(props) {
    const statusFilter = ref('');
    const results = ref([]);
    const paginator = ref({});
    const stores = ref([]);
    const loading = ref(false);
    const createStoreId = ref('');
    const detail = ref(null);
    const payoutDetails = ref(null);
    const referenceNo = ref('');

    const fetchList = async (page = 1) => {
      loading.value = true;
      try {
        const { data } = await axios.get('/pharmacy-delivery/admin/payouts/list', {
          params: { status: statusFilter.value, page },
        });
        results.value = data.results || [];
        paginator.value = data.paginator || {};
      } finally {
        loading.value = false;
      }
    };

    const loadStores = async () => {
      const { data } = await axios.get('/pharmacy-delivery/admin/payouts/stores');
      stores.value = data.stores || [];
    };

    const openDetail = async (row) => {
      const { data } = await axios.get(`/pharmacy-delivery/admin/payouts/${row.id}`);
      detail.value = data.payout;
      payoutDetails.value = data.payout_details || null;
      referenceNo.value = '';
    };

    const createBatch = async () => {
      if (props.app_for === 'demo' || !createStoreId.value) return;
      try {
        await axios.post('/pharmacy-delivery/admin/payouts/create-batch', { pharmacy_store_id: createStoreId.value });
        Swal.fire('Created', 'Payout batch created.', 'success');
        createStoreId.value = '';
        fetchList();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || 'Unable to create batch.', 'error');
      }
    };

    const markPaid = async () => {
      if (props.app_for === 'demo' || !detail.value || !referenceNo.value.trim()) return;
      try {
        await axios.post(`/pharmacy-delivery/admin/payouts/${detail.value.id}/mark-paid`, { reference_no: referenceNo.value.trim() });
        Swal.fire('Updated', 'Payout marked as paid.', 'success');
        detail.value = null;
        payoutDetails.value = null;
        fetchList();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || 'Unable to mark paid.', 'error');
      }
    };

    const cancelBatch = async (row) => {
      if (props.app_for === 'demo') return;
      const ok = await Swal.fire({ title: 'Cancel batch?', icon: 'warning', showCancelButton: true });
      if (!ok.isConfirmed) return;
      await axios.post(`/pharmacy-delivery/admin/payouts/${row.id}/cancel`);
      fetchList();
    };

    onMounted(() => {
      fetchList();
      loadStores();
    });

    return {
      statusFilter, results, paginator, stores, loading, createStoreId, detail, payoutDetails, referenceNo,
      fetchList, openDetail, createBatch, markPaid, cancelBatch,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Store Payouts" />
    <PageHeader title="Store Payouts" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/dashboard" />

    <PharmacyPayoutHelp context="adminPayouts" />

    <div class="card mb-3">
      <div class="card-body d-flex flex-wrap gap-2 align-items-end">
        <div>
          <label class="form-label small mb-1">Status</label>
          <select v-model="statusFilter" class="form-select form-select-sm" @change="fetchList(1)">
            <option value="">All</option>
            <option value="pending">Pending</option>
            <option value="paid">Paid</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
        <div>
          <label class="form-label small mb-1">Create batch for branch</label>
          <select v-model="createStoreId" class="form-select form-select-sm">
            <option value="">Select branch&hellip;</option>
            <option v-for="s in stores" :key="s.id" :value="s.id">{{ s.name }} ({{ s.branch_code || s.id }})</option>
          </select>
        </div>
        <button type="button" class="btn btn-primary btn-sm" :disabled="!createStoreId || app_for === 'demo'" @click="createBatch">Create batch</button>
      </div>
    </div>

    <div class="card">
      <div class="card-body table-responsive">
        <table class="table align-middle">
          <thead><tr><th>Branch</th><th>Amount</th><th>Orders</th><th>Status</th><th>Scheduled</th><th>Reference</th><th></th></tr></thead>
          <tbody v-if="results.length">
            <tr v-for="row in results" :key="row.id">
              <td>{{ row.store?.name }}</td>
              <td>₹{{ Number(row.amount).toFixed(2) }}</td>
              <td>{{ row.order_count }}</td>
              <td><span class="badge bg-light text-dark border text-capitalize">{{ row.status }}</span></td>
              <td>{{ row.scheduled_at ? new Date(row.scheduled_at).toLocaleString() : '—' }}</td>
              <td>{{ row.reference_no || '—' }}</td>
              <td class="text-nowrap">
                <button type="button" class="btn btn-sm btn-light me-1" @click="openDetail(row)">View</button>
                <button v-if="row.status === 'pending'" type="button" class="btn btn-sm btn-outline-danger" @click="cancelBatch(row)">Cancel</button>
              </td>
            </tr>
          </tbody>
          <tbody v-else><tr><td colspan="7" class="text-muted text-center py-4">No payout batches yet.</td></tr></tbody>
        </table>
      </div>
    </div>

    <div v-if="detail" class="modal fade show d-block" tabindex="-1" style="background:rgba(0,0,0,.45)">
      <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Payout #{{ detail.id }} — {{ detail.store?.name }}</h5>
            <button type="button" class="btn-close" @click="detail = null"></button>
          </div>
          <div class="modal-body">
            <p class="mb-2"><strong>Amount:</strong> ₹{{ Number(detail.amount).toFixed(2) }} · {{ detail.order_count }} orders</p>
            <div v-if="payoutDetails" class="small text-muted mb-3">
              <strong class="text-dark">Payout method:</strong> {{ payoutDetails.method_name }}
              <div v-for="field in payoutDetails.fields || []" :key="field.name" class="mt-1">
                {{ field.label }}: {{ field.value || '—' }}
              </div>
            </div>
            <p v-else class="small text-muted mb-3">No payout destination details on file.</p>
            <table class="table table-sm">
              <thead><tr><th>Order</th><th>Net</th><th>Date</th></tr></thead>
              <tbody>
                <tr v-for="line in detail.payout_orders || []" :key="line.id">
                  <td>#{{ line.order?.order_no }}</td>
                  <td>₹{{ Number(line.net_amount).toFixed(2) }}</td>
                  <td>{{ line.order?.created_at ? new Date(line.order.created_at).toLocaleDateString() : '—' }}</td>
                </tr>
              </tbody>
            </table>
            <div v-if="detail.status === 'pending'" class="mt-3">
              <label class="form-label">Bank reference / UTR</label>
              <input v-model="referenceNo" type="text" class="form-control form-control-sm mb-2" placeholder="UTR or transfer reference" />
              <button type="button" class="btn btn-success btn-sm" :disabled="!referenceNo.trim() || app_for === 'demo'" @click="markPaid">Mark as paid</button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
