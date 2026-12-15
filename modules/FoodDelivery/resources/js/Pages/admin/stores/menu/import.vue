<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import BulkImportPanel from '@/Components/BulkImportPanel.vue';

export default {
  components: { Layout, PageHeader, Head, Link, BulkImportPanel },
  props: { store: Object, limits: Object, app_for: String },
  setup(props) {
    return { backPath: '/food-delivery/admin/stores/{id}/menu'.replace('{id}', props.store.id), basePath: '/food-delivery/admin/stores/{id}/menu/import'.replace('{id}', props.store.id) };
  },
};
</script>

<template>
  <Layout>
    <Head :title="`Bulk upload menu — ${store.name}`" />
    <PageHeader :title="`Bulk upload menu — ${store.name}`" pageTitle="Food Delivery" pageLink="/food-delivery/admin/dashboard" />

    <div class="card mb-3">
      <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <div class="fw-semibold">{{ store.name }}</div>
          <small class="text-muted">{{ store.owner_name }} &middot; {{ store.address }}</small>
        </div>
        <Link :href="backPath" class="btn btn-outline-secondary btn-sm">
          <i class="ri-arrow-left-line me-1"></i> Back to menu
        </Link>
      </div>
    </div>

    <BulkImportPanel
      :base-path="basePath"
      :limits="limits"
      noun="menu items"
      key-label="Item"
      intro="One row per dish (item), plus one row per variant option and per add-on, all sharing the same item_name. The file explains every column, and new menu categories are created for you."
      picture-naming="the item name, for example Margherita Pizza.jpg"
      link-column="image_url"
      :disabled="app_for === 'demo'"
    />
  </Layout>
</template>
