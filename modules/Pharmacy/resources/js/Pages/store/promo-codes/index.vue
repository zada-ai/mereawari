<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpDataTable from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpDataTable.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpSwitch from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';
import SpModal from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpModal.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';
import SpSpinner from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

const columns = [
  { key: 'code', label: 'Code' },
  { key: 'type', label: 'Type' },
  { key: 'discount', label: 'Discount' },
  { key: 'min_order_value', label: 'Min Order' },
  { key: 'scope', label: 'Scope' },
  { key: 'usage', label: 'Usage' },
  { key: 'performance', label: 'Performance' },
  { key: 'schedule', label: 'Schedule' },
  { key: 'status', label: 'Status' },
  { key: 'action', label: 'Action' },
];

export default {
  components: {
    PharmacyStorePortalLayout, Head, Link,
    SpListPageTemplate, SpDataTable, SpButton, SpBadge, SpSwitch, SpModal, SpAlert, SpSpinner, SpCard,
  },
  props: {
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const searchTerm     = ref('');
    const limit          = ref(10);
    const results        = ref([]);
    const paginator      = ref({});
    const successMessage = ref('');
    const alertMessage   = ref('');
    const usagesModalOpen = ref(false);
    const usagesLoading = ref(false);
    const usagesPromo = ref(null);
    const usagesResults = ref([]);

    const BASE = '/pharmacy-delivery/store/promo-codes';

    const dismissMessage = () => {
      successMessage.value = '';
      alertMessage.value   = '';
    };

    const fetchDatas = async (page = 1) => {
      try {
        const response = await axios.get(`${BASE}/list`, {
          params: { search: searchTerm.value, limit: limit.value, page },
        });
        results.value   = response.data.results;
        paginator.value = response.data.paginator;
      } catch (error) {
        console.error('Failed to fetch promo codes', error);
      }
    };

    const fetchSearch  = (value) => { searchTerm.value = value; fetchDatas(1); };
    const changePage   = (page)  => fetchDatas(page);
    const editData     = (row)   => router.get(`${BASE}/edit/${row.id}`);

    const typeVariant  = (type)   => type === 'percentage' ? 'info' : 'primary';
    const typeLabel  = (type)   => type === 'percentage' ? 'Percentage' : 'Flat';

    const targetVariant = (target) => target === 'items' ? 'warning' : 'neutral';
    const targetLabel = (target) => target === 'items' ? 'Items only' : 'Order-wide';

    const formatDiscount = (row) => {
      if (row.type === 'percentage') {
        let label = `${row.value}%`;
        if (row.max_discount_amount) label += ` (max ${row.max_discount_amount})`;
        return label;
      }
      return String(row.value);
    };

    const formatDate = (dateStr) => {
      if (!dateStr) return '—';
      return new Date(dateStr).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
    };

    const formatMoney = (value) => `₹${Number(value || 0).toFixed(2)}`;

    const toggleActiveStatus = async (id, status) => {
      if (props.app_for === 'demo') { Swal.fire('Error', 'You are not authorised', 'error'); return; }

      const result = await Swal.fire({
        title: 'Are you sure?',
        text: 'You are about to change the promo code status.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes',
      });
      if (!result.isConfirmed) return;

      try {
        await axios.post(`${BASE}/update-status`, { id, status });
        const index = results.value.findIndex((item) => item.id === id);
        if (index !== -1) results.value[index].active = status;
        Swal.fire('Updated', 'Status updated successfully', 'success');
      } catch {
        Swal.fire('Error', 'Failed to update status', 'error');
      }
    };

    const openUsages = async (row) => {
      usagesPromo.value = row;
      usagesModalOpen.value = true;
      usagesLoading.value = true;
      try {
        const { data } = await axios.get(`${BASE}/${row.id}/usages`);
        usagesResults.value = data.results || [];
      } finally {
        usagesLoading.value = false;
      }
    };

    const closeUsages = () => {
      usagesModalOpen.value = false;
      usagesPromo.value = null;
      usagesResults.value = [];
    };

    const deleteModal = async (id) => {
      if (props.app_for === 'demo') { Swal.fire('Error', 'You are not authorised', 'error'); return; }

      const result = await Swal.fire({
        title: 'Are you sure?',
        text: "You won't be able to revert this!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it!',
      });
      if (!result.isConfirmed) return;

      try {
        await axios.delete(`${BASE}/delete/${id}`);
        results.value = results.value.filter((item) => item.id !== id);
        Swal.fire('Deleted', 'Promo code deleted successfully', 'success');
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else {
          Swal.fire('Error', 'Failed to delete promo code', 'error');
        }
      }
    };

    onMounted(() => fetchDatas(1));

    return {
      columns,
      searchTerm, limit, results, paginator,
      successMessage, alertMessage, dismissMessage,
      fetchSearch, changePage, fetchDatas, editData,
      typeVariant, typeLabel, targetVariant, targetLabel,
      formatDiscount, formatDate, formatMoney, toggleActiveStatus, deleteModal,
      usagesModalOpen, usagesLoading, usagesPromo, usagesResults, openUsages, closeUsages,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Promo Codes" :storePortal="storePortal" :app_for="app_for">
    <Head title="Promo Codes" />

    <SpListPageTemplate title="Promo Codes" subtitle="Manage discount codes for your store">
      <template #actions>
        <Link href="/pharmacy-delivery/store/promo-codes/create" class="sp-btn sp-btn--primary sp-btn--sm">
          <i class="ri-add-line me-1" /> New Promo Code
        </Link>
      </template>

      <SpDataTable
        :columns="columns"
        :rows="results"
        v-model:search="searchTerm"
        :pagination="{ page: paginator.current_page, limit, total: paginator.total }"
        empty-title="No promo codes yet"
        empty-description="Create your first promo code to get started."
        @update:search="fetchSearch"
        @page-change="changePage"
      >
        <template #toolbar>
          <div class="d-flex align-items-center gap-2">
            <label class="sp-caption mb-0">Show</label>
            <select v-model="limit" class="sp-select sp-select--sm" style="width: auto" @change="fetchDatas(1)">
              <option :value="10">10</option>
              <option :value="25">25</option>
              <option :value="50">50</option>
            </select>
            <label class="sp-caption mb-0">entries</label>
          </div>
        </template>

        <template #cell-code="{ row }">
          <code class="fw-semibold">{{ row.code }}</code>
        </template>
        <template #cell-type="{ row }">
          <SpBadge :variant="typeVariant(row.type)">{{ typeLabel(row.type) }}</SpBadge>
        </template>
        <template #cell-discount="{ row }">{{ formatDiscount(row) }}</template>
        <template #cell-min_order_value="{ row }">{{ row.min_order_value > 0 ? row.min_order_value : '—' }}</template>
        <template #cell-scope="{ row }">
          <div class="d-flex flex-wrap gap-1">
            <SpBadge :variant="targetVariant(row.discount_target)">{{ targetLabel(row.discount_target) }}</SpBadge>
            <SpBadge v-if="row.products_count > 0" variant="info" :title="`${row.products_count} specific product(s)`">
              {{ row.products_count }} item{{ row.products_count !== 1 ? 's' : '' }}
            </SpBadge>
            <SpBadge v-if="row.categories_count > 0" variant="warning" :title="`${row.categories_count} category/ies`">
              {{ row.categories_count }} cat{{ row.categories_count !== 1 ? 's' : '' }}
            </SpBadge>
          </div>
        </template>
        <template #cell-usage="{ row }">
          {{ row.usages_count }}
          <span v-if="row.total_uses_limit" class="sp-caption">/ {{ row.total_uses_limit }}</span>
        </template>
        <template #cell-performance="{ row }">
          <div class="small">{{ formatMoney(row.total_discount_given) }} saved</div>
          <div class="sp-caption">Last: {{ formatDate(row.last_used_at) }}</div>
          <SpButton v-if="row.usages_count > 0" variant="ghost" size="sm" @click="openUsages(row)">View redemptions</SpButton>
        </template>
        <template #cell-schedule="{ row }">
          <span v-if="row.starts_at || row.ends_at" class="small sp-caption">
            {{ formatDate(row.starts_at) }} → {{ formatDate(row.ends_at) }}
          </span>
          <span v-else class="sp-caption">Always</span>
        </template>
        <template #cell-status="{ row }">
          <SpSwitch
            :model-value="row.active"
            :disabled="app_for === 'demo'"
            @update:model-value="toggleActiveStatus(row.id, $event)"
          />
        </template>
        <template #cell-action="{ row }">
          <SpButton variant="secondary" size="sm" class="me-1" @click="editData(row)">
            <i class="ri-edit-line" />
          </SpButton>
          <SpButton variant="danger" size="sm" :disabled="app_for === 'demo'" @click="deleteModal(row.id)">
            <i class="ri-delete-bin-line" />
          </SpButton>
        </template>
      </SpDataTable>
    </SpListPageTemplate>

    <SpModal v-model="usagesModalOpen" :title="`Redemptions — ${usagesPromo?.code}`" size="lg">
      <SpSpinner v-if="usagesLoading" />
      <div v-else class="sp-table-wrap">
        <div class="sp-table-desktop table-responsive">
          <table class="sp-table">
            <thead><tr><th>Order</th><th>Customer</th><th>Discount</th><th>Date</th></tr></thead>
            <tbody>
              <tr v-for="usage in usagesResults" :key="usage.id">
                <td>#{{ usage.order?.order_no || '—' }}</td>
                <td>{{ usage.user?.name || usage.user?.mobile || '—' }}</td>
                <td>{{ formatMoney(usage.discount_applied) }}</td>
                <td>{{ formatDate(usage.created_at) }}</td>
              </tr>
              <tr v-if="!usagesResults.length"><td colspan="4" class="sp-caption">No redemptions yet.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </SpModal>

    <SpAlert
      v-if="successMessage"
      variant="success"
      :title="successMessage"
      class="position-fixed"
      style="top: 80px; right: 20px; z-index: 1050; max-width: 400px"
      @click="dismissMessage"
    />
    <SpAlert
      v-if="alertMessage"
      variant="danger"
      :title="alertMessage"
      class="position-fixed"
      style="top: 80px; right: 20px; z-index: 1050; max-width: 400px"
      @click="dismissMessage"
    />
  </PharmacyStorePortalLayout>
</template>
