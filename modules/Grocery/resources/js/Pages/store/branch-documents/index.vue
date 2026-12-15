<script>
import GroceryStorePortalLayout from '../../../Components/GroceryStorePortalLayout.vue';
import EntityDocuments from '../../../Components/EntityDocuments.vue';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import { Link } from '@inertiajs/vue3';

export default {
  components: { GroceryStorePortalLayout, EntityDocuments, SpListPageTemplate, Link },
  props: {
    entityId: Number,
    entity: Object,
    documents: Array,
    storePortal: Object,
    app_for: String,
  },
  computed: {
    entityLabel() {
      return this.entity?.name || 'Grocery branch';
    },
  },
};
</script>

<template>
  <GroceryStorePortalLayout title="Branch documents" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate :title="entityLabel" subtitle="Branch documents">
      <template #actions>
        <Link href="/grocery-delivery/store/documents" class="sp-btn sp-btn--ghost sp-btn--sm">← Back to documents</Link>
      </template>

      <EntityDocuments
        :entity-id="entityId"
        :entity="entity"
        :documents="documents"
        base-path="/grocery-delivery/store/documents/branch"
        back-link="/grocery-delivery/store/documents"
        page-title="Branch documents"
        :entity-label="entityLabel"
        :app_for="app_for"
        owner-mode
        embedded
      />
    </SpListPageTemplate>
  </GroceryStorePortalLayout>
</template>
