<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import BulkImportPanel from '@/Components/BulkImportPanel.vue';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

export default {
  components: { PharmacyStorePortalLayout, Link, BulkImportPanel, SpListPageTemplate, SpAlert },
  props: { store: Object, limits: Object, storePortal: Object, app_for: String },
  setup() {
    return { backPath: '/pharmacy-delivery/store/catalog', basePath: '/pharmacy-delivery/store/catalog/import' };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout :title="`Bulk upload products — ${store.name}`" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.canManageInventory" variant="warning" title="Catalog unavailable">
      Bulk upload unlocks when this branch is approved and active.
    </SpAlert>

    <SpListPageTemplate v-else title="Bulk upload products" :subtitle="`Branch: ${store.name}`">
      <template #actions>
        <Link :href="backPath" class="sp-btn sp-btn--secondary sp-btn--sm">Back to catalog</Link>
      </template>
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
    </SpListPageTemplate>
  </PharmacyStorePortalLayout>
</template>
