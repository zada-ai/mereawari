<script>
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import EntityDocumentUpload from '../../../Components/EntityDocumentUpload.vue';
import SpListPageTemplate from '../../../Components/store-ui/SpListPageTemplate.vue';
import { Link } from '@inertiajs/vue3';

export default {
  components: { StorePortalLayout, EntityDocumentUpload, SpListPageTemplate, Link },
  props: {
    entityId: Number,
    entity: Object,
    document: Object,
    uploaded: Object,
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
  <StorePortalLayout title="Upload document" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate :title="`Upload: ${document.name}`" :subtitle="entityLabel">
      <template #actions>
        <Link href="/food-delivery/store/documents/owner" class="sp-btn sp-btn--ghost sp-btn--sm">← Back</Link>
      </template>

      <EntityDocumentUpload
        :entity-id="entityId"
        :entity="entity"
        :document="document"
        :uploaded="uploaded"
        base-path="/food-delivery/store/documents/owner"
        back-link="/food-delivery/store/documents/owner"
        page-title="Owner documents"
        :entity-label="entityLabel"
        :app_for="app_for"
        embedded
      />
    </SpListPageTemplate>
  </StorePortalLayout>
</template>
