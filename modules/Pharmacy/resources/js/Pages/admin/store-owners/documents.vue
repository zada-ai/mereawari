<script>
import EntityDocuments from '../../../Components/EntityDocuments.vue';

export default {
  components: { EntityDocuments },
  props: {
    entityId: Number,
    entity: Object,
    documents: Array,
    app_for: String,
  },
  computed: {
    entityLabel() {
      return this.entity?.company_name || this.entity?.user?.name || 'Store owner';
    },
  },
};
</script>

<template>
  <EntityDocuments
    :entity-id="entityId"
    :entity="entity"
    :documents="documents"
    base-path="/pharmacy-delivery/admin/store-owners"
    back-link="/pharmacy-delivery/admin/store-owners"
    page-title="Pharmacy"
    :entity-label="entityLabel"
    :app_for="app_for"
  />
</template>
