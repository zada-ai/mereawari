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
      return this.entity?.company_name || this.entity?.user?.name || 'Store owner';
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
    base-path="/pharmacy-delivery/admin/store-owners"
    back-link="/pharmacy-delivery/admin/store-owners"
    page-title="Pharmacy"
    :entity-label="entityLabel"
    :app_for="app_for"
  />
</template>
