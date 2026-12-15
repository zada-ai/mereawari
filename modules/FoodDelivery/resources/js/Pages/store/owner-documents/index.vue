<script>
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import EntityDocuments from '../../../Components/EntityDocuments.vue';
import SpListPageTemplate from '../../../Components/store-ui/SpListPageTemplate.vue';
import { Link } from '@inertiajs/vue3';

export default {
  components: { StorePortalLayout, EntityDocuments, SpListPageTemplate, Link },
  props: {
    entityId: Number,
    entity: Object,
    documents: Array,
    storePortal: Object,
    app_for: String,
  },
  computed: {
    entityLabel() {
      return this.entity?.owner_name || this.entity?.user?.name || 'Store owner';
    },
  },
};
</script>

<template>
  <StorePortalLayout title="Owner documents" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate :title="entityLabel" subtitle="Owner documents">
      <template #actions>
        <Link href="/food-delivery/store/documents" class="sp-btn sp-btn--ghost sp-btn--sm">← Back to documents</Link>
      </template>

      <EntityDocuments
        :entity-id="entityId"
        :entity="entity"
        :documents="documents"
        base-path="/food-delivery/store/documents/owner"
        back-link="/food-delivery/store/documents"
        page-title="Owner documents"
        :entity-label="entityLabel"
        :app_for="app_for"
        owner-mode
        embedded
      />
    </SpListPageTemplate>
  </StorePortalLayout>
</template>
