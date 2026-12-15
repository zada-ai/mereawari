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
      return this.entity?.name || 'Pharmacy branch';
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
    base-path="/pharmacy-delivery/admin/stores"
    back-link="/pharmacy-delivery/admin/stores"
    page-title="Pharmacy"
    :entity-label="entityLabel"
    :app_for="app_for"
  />
</template>
