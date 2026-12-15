<script>
import EntityDocumentUpload from '../../../Components/EntityDocumentUpload.vue';

export default {
  components: { EntityDocumentUpload },
  props: {
    entityId: Number,
    entity: Object,
    document: Object,
    uploaded: Object,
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
  <EntityDocumentUpload
    :entity-id="entityId"
    :entity="entity"
    :document="document"
    :uploaded="uploaded"
    base-path="/food-delivery/admin/store-owners"
    back-link="/food-delivery/admin/store-owners"
    page-title="Store Owners"
    :entity-label="entityLabel"
    :app_for="app_for"
  />
</template>
