<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpDashboardTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpDashboardTemplate.vue';
import SpAlert from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';
import SpStatCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpStatCard.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpSwitch from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';

export default {
  components: { EcommerceStorePortalLayout, Link, SpDashboardTemplate, SpAlert, SpStatCard, SpCard, SpSwitch },
  props: { storePortal: Object, app_for: String, stats: { type: Object, default: () => ({}) } },
  setup(props) {
    const isOpen = ref(Boolean(props.storePortal?.currentStore?.is_open));
    const togglingOpen = ref(false);
    const liveStats = ref({ ...props.stats });

    const refreshStats = async () => {
      try {
        const { data } = await axios.get('/ecommerce/store/dashboard/stats');
        if (data?.stats) liveStats.value = data.stats;
        if (data?.is_open !== undefined) isOpen.value = Boolean(data.is_open);
      } catch (error) {
        // keep the server-rendered numbers
      }
    };

    const toggleOpen = async () => {
      togglingOpen.value = true;
      try {
        const { data } = await axios.post('/ecommerce/store/dashboard/toggle-open', { is_open: !isOpen.value });
        isOpen.value = Boolean(data.is_open);
        Swal.fire('Updated', data.successMessage || 'Store status updated.', 'success');
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Unable to update store status.', 'error');
      } finally {
        togglingOpen.value = false;
      }
    };

    const onBranchChanged = () => refreshStats();
    onMounted(() => {
      isOpen.value = Boolean(props.storePortal?.currentStore?.is_open);
      refreshStats();
      window.addEventListener('ecommerce-store-branch-changed', onBranchChanged);
    });
    onUnmounted(() => window.removeEventListener('ecommerce-store-branch-changed', onBranchChanged));

    return { liveStats, isOpen, togglingOpen, toggleOpen };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Dashboard" :store-portal="storePortal" :app_for="app_for">
    <SpDashboardTemplate>
      <template #alert>
        <SpAlert v-if="storePortal.accessLevel === 'owner_pending'" variant="warning" title="Account pending approval">
          Your seller account is awaiting approval. Upload your documents so we can review it.
        </SpAlert>
        <SpAlert v-else-if="storePortal.accessLevel === 'branch_setup'" variant="info" title="Branch setup in progress">
          Complete branch setup and wait for branch approval to unlock your catalog.
        </SpAlert>
      </template>

      <template #status>
        <SpCard v-if="storePortal.canManageInventory && storePortal.currentStore" class="mb-4">
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div>
              <div class="sp-section-title">{{ isOpen ? 'Accepting orders' : 'Paused' }}</div>
              <p class="sp-caption mb-0">Customers {{ isOpen ? 'can' : 'cannot' }} order from this branch right now</p>
            </div>
            <SpSwitch :model-value="isOpen" :label="isOpen ? 'Open' : 'Paused'" :disabled="togglingOpen" @update:model-value="toggleOpen" />
          </div>
        </SpCard>
      </template>

      <template #stats>
        <div class="sp-stat-grid sp-stat-grid--4 mb-4">
          <SpStatCard label="Active products" :value="liveStats.products_active || 0" icon="ri-t-shirt-line" />
          <SpStatCard label="Drafts" :value="liveStats.products_draft || 0" icon="ri-draft-line" />
          <SpStatCard label="Low stock" :value="liveStats.low_stock || 0" icon="ri-error-warning-line" />
          <SpStatCard label="Out of stock" :value="liveStats.out_of_stock || 0" icon="ri-archive-line" />
        </div>
      </template>

      <template #actions>
        <SpCard v-if="storePortal.canManageInventory">
          <template #header>
            <div>
              <div class="sp-section-title">Quick actions</div>
              <p class="sp-caption mb-0">Jump to common tasks for your branch</p>
            </div>
          </template>
          <div class="sp-quick-actions">
            <Link href="/ecommerce/store/catalog/products/create" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-add-line" /></span>
              <span class="fw-semibold">Add a product</span>
            </Link>
            <Link href="/ecommerce/store/catalog" class="sp-quick-action">
              <span class="sp-quick-action__icon"><i class="ri-t-shirt-line" /></span>
              <span class="fw-semibold">Manage catalog</span>
              <span v-if="(liveStats.out_of_stock || 0) > 0" class="sp-badge sp-badge--danger">{{ liveStats.out_of_stock }} out of stock</span>
            </Link>
          </div>
        </SpCard>
      </template>
    </SpDashboardTemplate>
  </EcommerceStorePortalLayout>
</template>
