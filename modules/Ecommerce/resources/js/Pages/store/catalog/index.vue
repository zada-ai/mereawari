<script>
import EcommerceStorePortalLayout from '../../../Components/EcommerceStorePortalLayout.vue';
import { Link } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';
import SpSpinner from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

export default {
  components: { EcommerceStorePortalLayout, Link, SpListPageTemplate, SpAlert, SpSpinner, SpEmptyState, SpBadge, SpCard },
  props: {
    store: Object,
    categories: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const basePath = '/ecommerce/store/catalog';
    const products = ref([]);
    const meta = ref({ current_page: 1, last_page: 1, total: 0 });
    const loading = ref(true);
    const filters = ref({ q: '', category_id: '', status: '' });
    let searchTimer = null;

    const money = (n) => (n === null || n === undefined ? '—' : Number(n).toFixed(2));
    const priceLabel = (p) => (p.price_min === p.price_max ? money(p.price_min) : `${money(p.price_min)} – ${money(p.price_max)}`);
    const statusVariant = (s) => ({ active: 'success', draft: 'warning', hidden: 'neutral' }[s] || 'neutral');

    const fetchProducts = async (page = 1) => {
      loading.value = true;
      try {
        const { data } = await axios.get(`${basePath}/list`, { params: { ...filters.value, page } });
        products.value = data.products;
        meta.value = data.meta;
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Unable to load products.', 'error');
      } finally {
        loading.value = false;
      }
    };

    const onSearch = () => {
      clearTimeout(searchTimer);
      searchTimer = setTimeout(() => fetchProducts(1), 300);
    };

    const setStatus = async (product, status) => {
      try {
        await axios.post(`${basePath}/products/update-status`, { id: product.id, status });
        product.status = status;
      } catch (error) {
        Swal.fire('Error', error.response?.data?.errors?.status?.[0] || 'Could not change the status.', 'error');
      }
    };

    const deleteProduct = async (product) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Delete product?', text: 'All of its variants are removed.', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath}/products/delete/${product.id}`);
      fetchProducts(meta.value.current_page);
    };

    const onBranchChanged = () => fetchProducts(1);

    onMounted(() => {
      fetchProducts(1);
      window.addEventListener('ecommerce-store-branch-changed', onBranchChanged);
    });
    onUnmounted(() => {
      window.removeEventListener('ecommerce-store-branch-changed', onBranchChanged);
      clearTimeout(searchTimer);
    });
    watch(() => [filters.value.category_id, filters.value.status], () => fetchProducts(1));

    return { basePath, products, meta, loading, filters, priceLabel, statusVariant, fetchProducts, onSearch, setStatus, deleteProduct };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout :title="`Catalog — ${store.name}`" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.canManageInventory" variant="warning" title="Catalog unavailable">
      Catalog management unlocks when this branch is approved and active.
    </SpAlert>

    <SpListPageTemplate v-else :title="store.name" :subtitle="`${meta.total} product${meta.total === 1 ? '' : 's'}`">
      <template #actions>
        <Link :href="`${basePath}/product-import`" class="sp-btn sp-btn--secondary sp-btn--sm"><i class="ri-upload-2-line me-1" /> Bulk upload</Link>
        <Link :href="`${basePath}/bulk`" class="sp-btn sp-btn--secondary sp-btn--sm"><i class="ri-file-excel-2-line me-1" /> Bulk update</Link>
        <Link :href="`${basePath}/products/create`" class="sp-btn sp-btn--primary sp-btn--sm">
          <i class="ri-add-line me-1" /> Add product
        </Link>
      </template>

      <div class="d-flex flex-wrap gap-2 mb-3">
        <input v-model="filters.q" type="search" class="sp-input" style="max-width: 260px" placeholder="Search name or SKU" @input="onSearch" />
        <select v-model="filters.category_id" class="sp-input" style="max-width: 220px">
          <option value="">All categories</option>
          <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.label }}</option>
        </select>
        <select v-model="filters.status" class="sp-input" style="max-width: 160px">
          <option value="">Any status</option>
          <option v-for="s in statuses" :key="s" :value="s">{{ s }}</option>
        </select>
      </div>

      <SpSpinner v-if="loading" large />

      <SpEmptyState
        v-else-if="!products.length"
        icon="ri-t-shirt-line"
        title="No products yet"
        description="Create your first product with its sizes, colours and stock."
        action-label="Add product"
        :action-href="`${basePath}/products/create`"
      />

      <div v-else class="vstack gap-2">
        <SpCard v-for="product in products" :key="product.id">
          <div class="d-flex align-items-center gap-3 flex-wrap">
            <img v-if="product.image_url" :src="product.image_url" alt="" style="width: 56px; height: 56px; object-fit: cover; border-radius: 8px" />
            <div v-else class="d-flex align-items-center justify-content-center bg-light" style="width: 56px; height: 56px; border-radius: 8px">
              <i class="ri-image-line" />
            </div>
            <div class="flex-grow-1" style="min-width: 200px">
              <div class="sp-section-title">{{ product.name }}</div>
              <div class="sp-caption">
                {{ product.category }} · {{ product.variant_count }} variant{{ product.variant_count === 1 ? '' : 's' }} · {{ product.skus.join(', ') }}<span v-if="product.variant_count > 3">…</span>
              </div>
            </div>
            <div class="text-end">
              <div class="fw-semibold">{{ priceLabel(product) }}</div>
              <div class="sp-caption" :class="{ 'text-danger': product.available_total === 0 }">{{ product.available_total }} in stock</div>
            </div>
            <SpBadge :variant="statusVariant(product.status)">{{ product.status }}</SpBadge>
            <div class="d-flex gap-2">
              <Link :href="`${basePath}/products/edit/${product.id}`" class="sp-btn sp-btn--secondary sp-btn--sm">Edit</Link>
              <button v-if="product.status !== 'active'" type="button" class="sp-btn sp-btn--secondary sp-btn--sm" @click="setStatus(product, 'active')">Publish</button>
              <button v-else type="button" class="sp-btn sp-btn--secondary sp-btn--sm" @click="setStatus(product, 'hidden')">Hide</button>
              <button type="button" class="sp-btn sp-btn--danger sp-btn--sm" @click="deleteProduct(product)">Delete</button>
            </div>
          </div>
        </SpCard>

        <div v-if="meta.last_page > 1" class="d-flex justify-content-center gap-2 mt-2">
          <button type="button" class="sp-btn sp-btn--secondary sp-btn--sm" :disabled="meta.current_page <= 1" @click="fetchProducts(meta.current_page - 1)">Previous</button>
          <span class="sp-caption align-self-center">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
          <button type="button" class="sp-btn sp-btn--secondary sp-btn--sm" :disabled="meta.current_page >= meta.last_page" @click="fetchProducts(meta.current_page + 1)">Next</button>
        </div>
      </div>
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
