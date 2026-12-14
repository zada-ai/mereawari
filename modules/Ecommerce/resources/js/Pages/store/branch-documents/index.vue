<script>
import EcommerceStorePortalLayout from '../../../Components/EcommerceStorePortalLayout.vue';
import EntityDocuments from '../../../Components/EntityDocuments.vue';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import { Link } from '@inertiajs/vue3';

export default {
  components: { EcommerceStorePortalLayout, EntityDocuments, SpListPageTemplate, Link },
  props: {
    entityId: Number,
    entity: Object,
    documents: Array,
    storePortal: Object,
    app_for: String,
  },
  computed: {
    entityLabel() {
      return this.entity?.name || 'Ecommerce branch';
    },
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Branch documents" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate :title="entityLabel" subtitle="Branch documents">
      <template #actions>
        <Link href="/ecommerce/store/documents" class="sp-btn sp-btn--ghost sp-btn--sm">← Back to documents</Link>
      </template>

      <EntityDocuments
        :entity-id="entityId"
        :entity="entity"
        :documents="documents"
        base-path="/ecommerce/store/documents/branch"
        back-link="/ecommerce/store/documents"
        page-title="Branch documents"
        :entity-label="entityLabel"
        :app_for="app_for"
        owner-mode
        embedded
      />
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
