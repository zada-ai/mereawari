<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import EntityDocumentUpload from '../../../Components/EntityDocumentUpload.vue';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import { Link } from '@inertiajs/vue3';

export default {
  components: { PharmacyStorePortalLayout, EntityDocumentUpload, SpListPageTemplate, Link },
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
  <PharmacyStorePortalLayout title="Upload document" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate :title="`Upload: ${document.name}`" :subtitle="entityLabel">
      <template #actions>
        <Link href="/pharmacy-delivery/store/documents/owner" class="sp-btn sp-btn--ghost sp-btn--sm">← Back</Link>
      </template>

      <EntityDocumentUpload
        :entity-id="entityId"
        :entity="entity"
        :document="document"
        :uploaded="uploaded"
        base-path="/pharmacy-delivery/store/documents/owner"
        back-link="/pharmacy-delivery/store/documents/owner"
        page-title="Owner documents"
        :entity-label="entityLabel"
        :app_for="app_for"
        embedded
      />
    </SpListPageTemplate>
  </PharmacyStorePortalLayout>
</template>
