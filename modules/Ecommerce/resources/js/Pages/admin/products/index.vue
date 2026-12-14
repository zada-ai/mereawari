<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import EcommerceAdminProductTable from '../../../Components/EcommerceAdminProductTable.vue';

export default {
  components: { Layout, PageHeader, Head, EcommerceAdminProductTable },
  props: { categories: Array, statuses: Array, app_for: String },
};
</script>

<template>
  <Layout>
    <Head title="Products" />
    <PageHeader title="Products" pageTitle="Ecommerce" />
    <BRow>
      <BCol lg="12">
        <EcommerceAdminProductTable list-url="/ecommerce/admin/products/list" :categories="categories" :statuses="statuses" :app-for="app_for" />
      </BCol>
    </BRow>
  </Layout>
</template>
