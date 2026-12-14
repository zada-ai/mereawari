<script>
import StorePortalLayout from '../../Components/StorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import SpListPageTemplate from '../../Components/store-ui/SpListPageTemplate.vue';
import SpButton from '../../Components/store-ui/SpButton.vue';

export default {
  components: { StorePortalLayout, Link, SpListPageTemplate, SpButton },
  props: {
    storePortal: Object,
    app_for: String,
  },
};
</script>

<template>
  <StorePortalLayout title="Documents" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Documents" subtitle="Upload and manage required verification documents">
      <div class="sp-hub-grid">
        <div v-if="storePortal.canManageOwnerDocuments" class="sp-hub-card">
          <div class="sp-hub-card__icon">
            <i class="ri-user-line" />
          </div>
          <h2 class="sp-hub-card__title">Owner documents</h2>
          <p class="sp-hub-card__desc">Upload KYC documents for your store owner account.</p>
          <Link href="/food-delivery/store/documents/owner" class="sp-btn sp-btn--primary sp-btn--sm">
            Manage owner documents
          </Link>
        </div>

        <div v-if="storePortal.canManageBranchDocuments" class="sp-hub-card">
          <div class="sp-hub-card__icon">
            <i class="ri-store-2-line" />
          </div>
          <h2 class="sp-hub-card__title">Branch documents</h2>
          <p class="sp-hub-card__desc">Upload documents for the active restaurant branch.</p>
          <Link
            v-if="storePortal.currentStore"
            href="/food-delivery/store/documents/branch"
            class="sp-btn sp-btn--primary sp-btn--sm"
          >
            Manage branch documents
          </Link>
          <span v-else class="sp-caption">Select a branch first.</span>
        </div>
      </div>
    </SpListPageTemplate>
  </StorePortalLayout>
</template>
