<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Link, router } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';
import SpSpinner from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

export default {
  components: {
    PharmacyStorePortalLayout, Link, SpListPageTemplate, SpAlert, SpSpinner, SpEmptyState, SpButton, SpBadge, SpCard,
  },
  props: {
    store: Object,
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const categories = ref([]);
    const loading = ref(true);
    const basePath = '/pharmacy-delivery/store/catalog';

    const productImage = (product) => product.image_url || null;

    const priceLabel = (product) => {
      if (product.discount_price) {
        return `₹${Number(product.discount_price).toFixed(2)}`;
      }
      return `₹${Number(product.price).toFixed(2)}`;
    };

    const fetchCatalog = async () => {
      loading.value = true;
      try {
        const response = await axios.get(`${basePath}/list`);
        categories.value = response.data.categories;
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Unable to load catalog.', 'error');
      } finally {
        loading.value = false;
      }
    };

    const toggleCategoryActive = async (category) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Change category status?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post(`${basePath}/categories/update-status`, { id: category.id, status: !category.active });
      category.active = !category.active;
    };

    const toggleProductField = async (product, field) => {
      const result = await Swal.fire({ title: 'Change product status?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post(`${basePath}/products/update-status`, { id: product.id, field, status: !product[field] });
      product[field] = !product[field];
    };

    const deleteCategory = async (category) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Delete category?', text: 'All products will be deleted.', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath}/categories/delete/${category.id}`);
      categories.value = categories.value.filter((c) => c.id !== category.id);
    };

    const deleteProduct = async (category, product) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Delete product?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath}/products/delete/${product.id}`);
      category.products = category.products.filter((p) => p.id !== product.id);
    };

    const onBranchChanged = () => {
      fetchCatalog();
    };

    onMounted(() => {
      fetchCatalog();
      window.addEventListener('pharmacy-store-branch-changed', onBranchChanged);
    });

    onUnmounted(() => {
      window.removeEventListener('pharmacy-store-branch-changed', onBranchChanged);
    });

    watch(
      () => props.storePortal?.currentStore?.id,
      (storeId, previousId) => {
        if (storeId && previousId && storeId !== previousId) {
          fetchCatalog();
        }
      },
    );

    return {
      categories,
      loading,
      basePath,
      productImage,
      priceLabel,
      fetchCatalog,
      toggleCategoryActive,
      toggleProductField,
      deleteCategory,
      deleteProduct,
      router,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout :title="`Catalog — ${store.name}`" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.canManageInventory" variant="warning" title="Catalog unavailable">
      Catalog management unlocks when this branch is approved and active.
    </SpAlert>

    <SpListPageTemplate v-else :title="store.name" :subtitle="store.address">
      <template #actions>
        <Link :href="`${basePath}/import`" class="sp-btn sp-btn--secondary sp-btn--sm me-2">
          <i class="ri-upload-2-line me-1" /> Bulk upload
        </Link>
        <Link :href="`${basePath}/categories/create`" class="sp-btn sp-btn--primary sp-btn--sm">
          <i class="ri-add-line me-1" /> Add category
        </Link>
      </template>

      <SpSpinner v-if="loading" large />

      <SpEmptyState
        v-else-if="!categories.length"
        icon="ri-store-2-line"
        title="No catalog categories yet"
        description="Start by adding your first category."
        action-label="Add first category"
        :action-href="`${basePath}/categories/create`"
      />

      <div v-else class="vstack gap-3">
        <SpCard v-for="category in categories" :key="category.id">
          <template #header>
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
              <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="sp-section-title">{{ category.name }}</span>
                <SpBadge :variant="category.active ? 'success' : 'neutral'">
                  {{ category.active ? 'Active' : 'Hidden' }}
                </SpBadge>
                <span class="sp-caption">
                  {{ category.products_count ?? category.products?.length ?? 0 }} products
                </span>
              </div>
              <div class="d-flex gap-1 flex-wrap">
                <SpButton variant="secondary" size="sm" :disabled="app_for === 'demo'" @click="toggleCategoryActive(category)">
                  {{ category.active ? 'Hide' : 'Show' }}
                </SpButton>
                <SpButton variant="secondary" size="sm" @click="router.get(`${basePath}/categories/edit/${category.id}`)">
                  <i class="ri-edit-line" />
                </SpButton>
                <SpButton variant="primary" size="sm" @click="router.get(`${basePath}/products/create?category_id=${category.id}`)">
                  <i class="ri-add-line me-1" /> Product
                </SpButton>
                <SpButton variant="danger" size="sm" :disabled="app_for === 'demo'" @click="deleteCategory(category)">
                  <i class="ri-delete-bin-line" />
                </SpButton>
              </div>
            </div>
          </template>

          <SpEmptyState
            v-if="!category.products?.length"
            title="No products in this category"
            description="Add your first product to this category."
            action-label="Add product"
            @action="router.get(`${basePath}/products/create?category_id=${category.id}`)"
          />

          <div v-else>
            <div v-for="product in category.products" :key="product.id" class="fd-store-menu-item">
              <img
                v-if="productImage(product)"
                :src="productImage(product)"
                :alt="product.name"
                class="fd-store-menu-item__thumb"
                loading="lazy"
              />
              <div v-else class="fd-store-menu-item__thumb fd-store-menu-item__thumb--placeholder">
                <i class="ri-image-line" />
              </div>

              <div class="fd-store-menu-item__info">
                <div class="fd-store-menu-item__name">{{ product.name }}</div>
                <div class="fd-store-menu-item__desc">SKU {{ product.sku }} · {{ product.unit_value }}{{ product.unit_of_measure }}</div>
                <div class="fd-store-menu-item__meta">
                  <SpBadge v-if="product.requires_prescription" variant="warning">
                    <i class="ri-file-list-3-line me-1" />Requires Rx
                  </SpBadge>
                  <SpBadge :variant="product.stock_qty > 0 ? 'neutral' : 'danger'">
                    {{ product.stock_qty }} in stock
                  </SpBadge>
                  <SpBadge :variant="product.is_available ? 'success' : 'neutral'">
                    {{ product.is_available ? 'Available' : 'Unavailable' }}
                  </SpBadge>
                  <SpButton
                    variant="secondary"
                    size="sm"
                    class="ms-1"
                    @click="toggleProductField(product, 'is_available')"
                  >
                    {{ product.is_available ? 'Delist' : 'Restock' }}
                  </SpButton>
                </div>
              </div>

              <div class="fd-store-menu-item__price">
                <span v-if="product.discount_price" class="text-decoration-line-through sp-caption me-1">₹{{ Number(product.price).toFixed(2) }}</span>
                {{ priceLabel(product) }}
              </div>

              <div class="fd-store-menu-item__actions">
                <SpButton variant="secondary" size="sm" title="Edit" @click="router.get(`${basePath}/products/edit/${product.id}`)">
                  <i class="ri-edit-line" />
                </SpButton>
                <SpButton variant="danger" size="sm" title="Delete" :disabled="app_for === 'demo'" @click="deleteProduct(category, product)">
                  <i class="ri-delete-bin-line" />
                </SpButton>
              </div>
            </div>
          </div>
        </SpCard>
      </div>
    </SpListPageTemplate>
  </PharmacyStorePortalLayout>
</template>
