<script>
import EcommerceStorePortalLayout from '../../../Components/EcommerceStorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import BulkImportPanel from '@/Components/BulkImportPanel.vue';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

export default {
  components: { EcommerceStorePortalLayout, Link, BulkImportPanel, SpListPageTemplate, SpAlert },
  props: { store: Object, limits: Object, storePortal: Object, app_for: String },
  setup() {
    return { backPath: '/ecommerce/store/catalog', basePath: '/ecommerce/store/catalog/product-import' };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout :title="`Bulk upload products — ${store.name}`" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.canManageInventory" variant="warning" title="Catalog unavailable">
      Bulk upload unlocks when this branch is approved and active.
    </SpAlert>

    <SpListPageTemplate v-else title="Bulk upload products" :subtitle="`Branch: ${store.name}`">
      <template #actions>
        <Link :href="`${backPath}/bulk`" class="sp-btn sp-btn--secondary sp-btn--sm me-2">Price and stock only</Link>
        <Link :href="backPath" class="sp-btn sp-btn--secondary sp-btn--sm">Back to catalog</Link>
      </template>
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
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
