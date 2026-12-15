<script>
import { Head } from '@inertiajs/vue3';
import EcommerceStorePortalLayout from '../../../Components/EcommerceStorePortalLayout.vue';
import EcommerceProductForm from '../../../Components/EcommerceProductForm.vue';
import SpPageContainer from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpPageContainer.vue';
import SpPageHeader from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpPageHeader.vue';

export default {
  components: { EcommerceStorePortalLayout, EcommerceProductForm, SpPageContainer, SpPageHeader, Head },
  props: {
    store: Object,
    product: { type: Object, default: null },
    categories: Array,
    brands: Array,
    statuses: Array,
    limits: Object,
    app_for: String,
    storePortal: Object,
  },
  setup() {
    const base = '/ecommerce/store/catalog';

    return {
      urls: {
        create: `${base}/products/store`,
        update: `${base}/products/update/:id`,
        edit: `${base}/products/edit/:id`,
        imageAdd: `${base}/products/:id/images`,
        imageUpdate: `${base}/products/:id/images/:imageId`,
        imageRemove: `${base}/products/:id/images/:imageId`,
        back: base,
      },
    };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout :title="product ? 'Edit product' : 'Add product'" :store-portal="storePortal" :app_for="app_for">
    <Head :title="product ? 'Edit Product' : 'Add Product'" />
    <SpPageContainer>
      <SpPageHeader :title="product ? 'Edit product' : 'Add product'" :subtitle="`Branch: ${store.name}`" />
      <EcommerceProductForm
        :product="product"
        :categories="categories"
        :brands="brands"
        :statuses="statuses"
        :limits="limits"
        :urls="urls"
        :app-for="app_for"
        :allow-demo-editing="true"
      />
    </SpPageContainer>
  </EcommerceStorePortalLayout>
</template>
