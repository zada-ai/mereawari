<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import EcommerceProductForm from '../../../../Components/EcommerceProductForm.vue';

export default {
  components: { Layout, PageHeader, Head, EcommerceProductForm },
  props: {
    store: Object,
    product: { type: Object, default: null },
    categories: Array,
    brands: Array,
    statuses: Array,
    limits: Object,
    app_for: String,
  },
  setup(props) {
    const base = `/ecommerce/admin/stores/${props.store.id}/catalog`;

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
  <Layout>
    <Head :title="product ? 'Edit Product' : 'Add Product'" />
    <PageHeader :title="product ? 'Edit product' : 'Add product'" :pageTitle="store.name" />
    <BRow>
      <BCol lg="10" xl="9">
        <EcommerceProductForm
          :product="product"
          :categories="categories"
          :brands="brands"
          :statuses="statuses"
          :limits="limits"
          :urls="urls"
          :app-for="app_for"
        />
      </BCol>
    </BRow>
  </Layout>
</template>
