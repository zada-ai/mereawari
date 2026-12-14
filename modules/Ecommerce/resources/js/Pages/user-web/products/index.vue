<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import EcommerceCustomerLayout from '../../../Components/EcommerceCustomerLayout.vue';
import EcListing from '../../../Components/ec/EcListing.vue';

const props = defineProps({ moduleName: String, googleMapKey: String, savedLocation: Object, categoryId: { type: Number, default: null }, heading: { type: String, default: null } });

// A category page pins its category; /products and /search take everything from the URL.
const fixed = computed(() => (props.categoryId ? { category_id: props.categoryId } : {}));
const title = computed(() => (props.heading ? props.heading.split(' | ')[0] : 'Products'));
</script>

<template>
  <EcommerceCustomerLayout :title="title" :module-name="moduleName" :google-map-key="googleMapKey" :saved-location="savedLocation" active-tab="categories" require-location>
    <Head :title="title" />
    <div class="container py-3 py-lg-4">
      <div class="ec-page-hero"><h1 class="ec-page-hero__title">{{ title }}</h1></div>
      <EcListing :fixed="fixed" :show-category-filter="!categoryId" />
    </div>
  </EcommerceCustomerLayout>
</template>
