<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import BulkImportPanel from '@/Components/BulkImportPanel.vue';

export default {
  components: { Layout, PageHeader, Head, Link, BulkImportPanel },
  props: { store: Object, limits: Object, app_for: String },
  setup(props) {
    return { backPath: '/pharmacy-delivery/admin/stores/{id}/catalog'.replace('{id}', props.store.id), basePath: '/pharmacy-delivery/admin/stores/{id}/catalog/import'.replace('{id}', props.store.id) };
  },
};
</script>

<template>
  <Layout>
    <Head :title="`Bulk upload products — ${store.name}`" />
    <PageHeader :title="`Bulk upload products — ${store.name}`" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/dashboard" />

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
      key-label="SKU"
      intro="One row per product. The file explains every column, and new categories are created for you."
      picture-naming="the SKU, for example PARA-500.jpg"
      link-column="image_url"
      :disabled="app_for === 'demo'"
    />
  </Layout>
</template>
