<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import { switchActiveEcommerceStoreBranch } from '../../composables/ecommerceBranchSwitch.js';
import SpListPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpButton from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpBadge from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';

export default {
  components: { EcommerceStorePortalLayout, SpListPageTemplate, SpCard, SpButton, SpBadge },
  props: {
    storePortal: Object,
    app_for: String,
  },
  methods: {
    async switchTo(storeId) {
      if (storeId === this.storePortal?.currentStore?.id) {
        return;
      }

      await switchActiveEcommerceStoreBranch(storeId);
    },
    statusVariant(branch) {
      if (branch.approve && branch.active) return 'success';
      if (branch.approve) return 'warning';
      return 'neutral';
    },
    statusText(branch) {
      if (branch.approve && branch.active) return 'Live';
      if (branch.approve) return 'Approved';
      return 'Pending';
    },
    branchInitials(name) {
      if (!name) return 'BR';
      const parts = String(name).trim().split(/\s+/);
      if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
      return name.slice(0, 2).toUpperCase();
    },
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Branches" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Branches" subtitle="Select which ecommerce branch you are managing in the portal">
      <SpCard class="mb-3">
        <p class="sp-caption mb-0">Switch between your ecommerce branches to manage catalog, orders, and settings.</p>
      </SpCard>

      <div class="fd-store-branch-grid">
        <SpCard
          v-for="branch in storePortal.branches"
          :key="branch.id"
          :class="{ 'fd-store-branch-card--active': storePortal.currentStore?.id === branch.id }"
        >
          <div class="d-flex align-items-start gap-3">
            <div
              class="fd-store-portal__user-avatar"
              style="background: rgba(234, 88, 12, 0.15); color: var(--fd-sp-primary); width: 44px; height: 44px; border-radius: 12px;"
            >
              {{ branchInitials(branch.name) }}
            </div>
            <div class="flex-grow-1">
              <div class="sp-section-title">{{ branch.name }}</div>
              <div class="sp-caption">{{ branch.branch_code || 'No branch code' }}</div>
              <div class="mt-2 d-flex flex-wrap gap-1">
                <SpBadge :variant="statusVariant(branch)">{{ statusText(branch) }}</SpBadge>
                <SpBadge v-if="storePortal.currentStore?.id === branch.id" variant="primary">Active</SpBadge>
              </div>
            </div>
          </div>

          <div class="mt-3 pt-3 border-top">
            <SpButton
              v-if="storePortal.currentStore?.id !== branch.id"
              variant="primary"
              size="sm"
              class="w-100"
              @click="switchTo(branch.id)"
            >
              Switch to this branch
            </SpButton>
            <div v-else class="text-center sp-caption fw-medium">
              <i class="ri-check-line text-success" /> Currently managing this branch
            </div>
          </div>
        </SpCard>
      </div>
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
