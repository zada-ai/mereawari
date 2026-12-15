<script>
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import BulkImportPanel from '@/Components/BulkImportPanel.vue';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

export default {
  components: { StorePortalLayout, Link, BulkImportPanel, SpListPageTemplate, SpAlert },
  props: { store: Object, limits: Object, storePortal: Object, app_for: String },
  setup() {
    return { backPath: '/food-delivery/store/menu', basePath: '/food-delivery/store/menu/import' };
  },
};
</script>

<template>
  <StorePortalLayout :title="`Bulk upload menu — ${store.name}`" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.canManageMenu" variant="warning" title="Menu unavailable">
      Bulk upload unlocks when this branch is approved and active.
    </SpAlert>

    <SpListPageTemplate v-else title="Bulk upload menu" :subtitle="`Branch: ${store.name}`">
      <template #actions>
        <Link :href="backPath" class="sp-btn sp-btn--secondary sp-btn--sm">Back to menu</Link>
      </template>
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
    </SpListPageTemplate>
  </StorePortalLayout>
</template>
