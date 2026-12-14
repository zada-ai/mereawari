<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpDataTable from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpDataTable.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpSwitch from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';

const columns = [
  { key: 'title', label: 'Title' },
  { key: 'promo_code', label: 'Promo code' },
  { key: 'discount', label: 'Discount' },
  { key: 'min_order_value', label: 'Min order' },
  { key: 'schedule', label: 'Schedule' },
  { key: 'status', label: 'Status' },
  { key: 'action', label: 'Action' },
];

export default {
  components: { PharmacyStorePortalLayout, Head, Link, SpListPageTemplate, SpDataTable, SpButton, SpSwitch },
  props: { storePortal: Object, app_for: String },
  setup(props) {
    const searchTerm = ref('');
    const limit = ref(10);
    const results = ref([]);
    const paginator = ref({});
    const BASE = '/pharmacy-delivery/store/offers';

    const fetchDatas = async (page = 1) => {
      const response = await axios.get(`${BASE}/list`, {
        params: { search: searchTerm.value, limit: limit.value, page },
      });
      results.value = response.data.results;
      paginator.value = response.data.paginator;
    };

    const formatDiscount = (row) =>
      row.discount_type === 'percentage' ? `${row.discount_value}%` : `₹${row.discount_value}`;

    const formatDate = (dateStr) => {
      if (!dateStr) return '—';
      return new Date(dateStr).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' });
    };

    const toggleActiveStatus = async (id, status) => {
      if (props.app_for === 'demo') return Swal.fire('Error', 'Not authorised', 'error');
      const ok = await Swal.fire({ title: 'Change status?', icon: 'warning', showCancelButton: true });
      if (!ok.isConfirmed) return;
      try {
        await axios.post(`${BASE}/update-status`, { id, status });
        const row = results.value.find((item) => item.id === id);
        if (row) row.active = status;
      } catch (e) {
        const msg = e.response?.data?.errors?.status?.[0]
          || e.response?.data?.message
          || 'Failed to update status';
        Swal.fire('Error', msg, 'error');
      }
    };

    const deleteModal = async (id) => {
      if (props.app_for === 'demo') return Swal.fire('Error', 'Not authorised', 'error');
      const ok = await Swal.fire({ title: 'Delete offer?', icon: 'warning', showCancelButton: true });
      if (!ok.isConfirmed) return;
      await axios.delete(`${BASE}/delete/${id}`);
      results.value = results.value.filter((item) => item.id !== id);
    };

    onMounted(() => fetchDatas(1));

    return {
      columns,
      searchTerm, limit, results, paginator, fetchDatas,
      formatDiscount, formatDate, toggleActiveStatus, deleteModal,
      editData: (row) => router.get(`${BASE}/edit/${row.id}`),
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Offers" :storePortal="storePortal" :app_for="app_for">
    <Head title="Offers" />

    <SpListPageTemplate title="Store Offers" subtitle="Advertise a promo code on your store page — customers still apply the code at checkout">
      <template #actions>
        <Link href="/pharmacy-delivery/store/offers/create" class="sp-btn sp-btn--primary sp-btn--sm">
          <i class="ri-add-line me-1" /> New Offer
        </Link>
      </template>

      <SpDataTable
        :columns="columns"
        :rows="results"
        v-model:search="searchTerm"
        :pagination="{ page: paginator.current_page, limit, total: paginator.total }"
        empty-title="No offers yet"
        empty-description="Create a promo code first, then link it to an offer."
        @update:search="fetchDatas(1)"
        @page-change="fetchDatas"
      >
        <template #toolbar>
          <div class="d-flex align-items-center gap-2">
            <label class="sp-caption mb-0">Show</label>
            <select v-model="limit" class="sp-select sp-select--sm" style="width: auto" @change="fetchDatas(1)">
              <option :value="10">10</option>
              <option :value="25">25</option>
              <option :value="50">50</option>
            </select>
          </div>
        </template>

        <template #cell-title="{ row }">
          <div class="fw-semibold">{{ row.title }}</div>
          <small v-if="row.description" class="sp-caption">{{ row.description }}</small>
        </template>
        <template #cell-promo_code="{ row }">
          <code v-if="row.promo_code?.code || row.promoCode?.code" class="fw-semibold">
            {{ row.promo_code?.code || row.promoCode?.code }}
          </code>
          <span v-else class="sp-caption text-warning">Not linked</span>
        </template>
        <template #cell-discount="{ row }">{{ formatDiscount(row) }}</template>
        <template #cell-min_order_value="{ row }">{{ row.min_order_value > 0 ? `₹${row.min_order_value}` : '—' }}</template>
        <template #cell-schedule="{ row }">
          <span class="small sp-caption">{{ formatDate(row.starts_at) }} → {{ formatDate(row.ends_at) }}</span>
        </template>
        <template #cell-status="{ row }">
          <SpSwitch
            :model-value="row.active"
            @update:model-value="toggleActiveStatus(row.id, $event)"
          />
        </template>
        <template #cell-action="{ row }">
          <SpButton variant="secondary" size="sm" class="me-1" @click="editData(row)">
            <i class="ri-edit-line" />
          </SpButton>
          <SpButton variant="danger" size="sm" @click="deleteModal(row.id)">
            <i class="ri-delete-bin-line" />
          </SpButton>
        </template>
      </SpDataTable>
    </SpListPageTemplate>
  </PharmacyStorePortalLayout>
</template>
