<script>
import NeededDocumentIndex from '../../../Components/NeededDocumentIndex.vue';

export default {
  components: { NeededDocumentIndex },
  props: { app_for: String },
};
</script>

<template>
  <NeededDocumentIndex
    :app_for="app_for"
    base-path="/food-delivery/admin/store-owner-needed-documents"
    title="Store Owner Needed Documents"
  />
</template>
