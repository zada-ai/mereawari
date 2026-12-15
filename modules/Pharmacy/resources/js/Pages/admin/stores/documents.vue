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
      return this.entity?.name || 'Pharmacy branch';
    },
  },
};
</script>

<template>
  <EntityDocuments
    :entity-id="entityId"
    :entity="entity"
    :documents="documents"
    base-path="/pharmacy-delivery/admin/stores"
    back-link="/pharmacy-delivery/admin/stores"
    page-title="Pharmacy"
    :entity-label="entityLabel"
    :app_for="app_for"
  />
</template>
