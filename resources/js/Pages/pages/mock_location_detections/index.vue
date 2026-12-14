<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';

export default {
  components: {
    Layout,
    Head,
    PageHeader,
  },
  props: {
    detections: {
      type: Array,
      default: () => [],
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Mock Location Detections" />
    <PageHeader title="Mock Location Detections" pageTitle="Mock Location Detections" />

    <div class="table-responsive">
      <table class="table">
        <thead>
          <tr>
            <th>No</th>
            <th>Driver/User</th>
            <th>Count</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(detection, index) in detections" :key="index">
            <td>{{ index + 1 }}</td>
            <td>
              <template v-if="detection.driver">
                {{ detection.driver.name }}
              </template>
              <template v-else-if="detection.user">
                {{ detection.user.name }}
              </template>
              <template v-else>
                -
              </template>
            </td>
            <td>{{ detection.count }}</td>
          </tr>
          <tr v-if="!detections.length">
            <td colspan="3" class="text-center">No Data Found</td>
          </tr>
        </tbody>
      </table>
    </div>
  </Layout>
</template>
