<script>
import StoreBranchQueueList from '../../../Components/StoreBranchQueueList.vue';

export default {
  components: { StoreBranchQueueList },
  props: { app_for: String },
};
</script>

<template>
  <StoreBranchQueueList queue="pending" title="Pending Branches" :app_for="app_for" />
</template>
