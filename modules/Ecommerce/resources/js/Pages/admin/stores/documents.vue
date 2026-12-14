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
      return this.entity?.name || 'Ecommerce branch';
    },
  },
};
</script>

<template>
  <EntityDocuments
    :entity-id="entityId"
    :entity="entity"
    :documents="documents"
    base-path="/ecommerce/admin/stores"
    back-link="/ecommerce/admin/stores"
    page-title="Ecommerce"
    :entity-label="entityLabel"
    :app_for="app_for"
  />
</template>
