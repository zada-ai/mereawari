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
      return this.entity?.name || 'Pharmacy branch';
    },
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Upload document" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate :title="`Upload: ${document.name}`" :subtitle="entityLabel">
      <template #actions>
        <Link href="/pharmacy-delivery/store/documents/branch" class="sp-btn sp-btn--ghost sp-btn--sm">← Back</Link>
      </template>

      <EntityDocumentUpload
        :entity-id="entityId"
        :entity="entity"
        :document="document"
        :uploaded="uploaded"
        base-path="/pharmacy-delivery/store/documents/branch"
        back-link="/pharmacy-delivery/store/documents/branch"
        page-title="Branch documents"
        :entity-label="entityLabel"
        :app_for="app_for"
        embedded
      />
    </SpListPageTemplate>
  </PharmacyStorePortalLayout>
</template>
