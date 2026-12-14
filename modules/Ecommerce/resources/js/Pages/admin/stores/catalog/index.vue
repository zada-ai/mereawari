<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import EcommerceAdminProductTable from '../../../../Components/EcommerceAdminProductTable.vue';

export default {
  components: { Layout, PageHeader, Head, Link, EcommerceAdminProductTable },
  props: { store: Object, categories: Array, statuses: Array, app_for: String },
};
</script>

<template>
  <Layout>
    <Head :title="`Catalog - ${store.name}`" />
    <PageHeader :title="`Catalog — ${store.name}`" pageTitle="Ecommerce" />
    <BRow>
      <BCol lg="12">
        <div class="d-flex justify-content-end mb-2">
          <Link :href="`/ecommerce/admin/stores/${store.id}/catalog/product-import`" class="btn btn-outline-primary btn-sm">
            <i class="ri-upload-2-line me-1"></i> Bulk upload
          </Link>
        </div>
        <EcommerceAdminProductTable
          :list-url="`/ecommerce/admin/stores/${store.id}/catalog/list`"
          :store-id="store.id"
          :categories="categories"
          :statuses="statuses"
          :app-for="app_for"
        />
      </BCol>
    </BRow>
  </Layout>
</template>
