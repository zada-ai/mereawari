<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import BulkImportPanel from '@/Components/BulkImportPanel.vue';

export default {
  components: { Layout, PageHeader, Head, Link, BulkImportPanel },
  props: { store: Object, limits: Object, app_for: String },
  setup(props) {
    return {
      backPath: `/ecommerce/admin/stores/${props.store.id}/catalog`,
      basePath: `/ecommerce/admin/stores/${props.store.id}/catalog/product-import`,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="`Bulk upload products — ${store.name}`" />
    <PageHeader :title="`Bulk upload products — ${store.name}`" pageTitle="Ecommerce" />

    <div class="card mb-3">
      <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <div class="fw-semibold">{{ store.name }}</div>
          <small class="text-muted">{{ store.owner_name }} &middot; {{ store.address }}</small>
        </div>
        <Link :href="backPath" class="btn btn-outline-secondary btn-sm">
          <i class="ri-arrow-left-line me-1"></i> Back to catalog
        </Link>
      </div>
    </div>

    <BulkImportPanel
      :base-path="basePath"
      :limits="limits"
      noun="products"
      key-label="Product"
      intro="One row per variant. Rows of one product share a product_ref; a simple product is a single row. Existing SKUs update that product and new SKUs add variants. The file explains every column and the Reference sheet lists your category paths and brands."
      picture-naming="a variant SKU, for example TEE-S-RED.jpg (more pictures: TEE-S-RED_2.jpg, TEE-S-RED_3.jpg)"
      link-column="image_urls"
      :disabled="app_for === 'demo'"
    />
  </Layout>
</template>
