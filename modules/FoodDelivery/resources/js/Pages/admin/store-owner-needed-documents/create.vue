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
    base-path="/food-delivery/admin/store-owner-needed-documents"
    title="Store Owner Needed Documents"
  />
</template>
