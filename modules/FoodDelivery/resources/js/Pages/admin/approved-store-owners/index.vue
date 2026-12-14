<script>
import StoreOwnerQueueList from '../../../Components/StoreOwnerQueueList.vue';

export default {
  components: { StoreOwnerQueueList },
  props: { app_for: String },
};
</script>

<template>
  <StoreOwnerQueueList queue="approved" title="Approved Store Owners" :app_for="app_for" />
</template>
