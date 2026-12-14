<script>
import NeededDocumentCreate from '../../../Components/NeededDocumentCreate.vue';

export default {
  components: { NeededDocumentCreate },
  props: { document: Object },
};
</script>

<template>
  <NeededDocumentCreate
    :document="document"
    base-path="/food-delivery/admin/store-needed-documents"
    title="Store Needed Documents"
  />
</template>
