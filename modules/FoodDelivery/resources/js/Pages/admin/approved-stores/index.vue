<script>
import StoreBranchQueueList from '../../../Components/StoreBranchQueueList.vue';

export default {
  components: { StoreBranchQueueList },
  props: { app_for: String },
};
</script>

<template>
  <StoreBranchQueueList queue="approved" title="Approved Branches" :app_for="app_for" />
</template>
