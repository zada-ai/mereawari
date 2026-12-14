<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, onMounted, computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    store: Object,
    app_for: String,
  },
  setup(props) {
    const categories = ref([]);
    const loading = ref(true);
    const basePath = computed(() => `/pharmacy-delivery/admin/stores/${props.store.id}/catalog`);

    const fetchCatalog = async () => {
      loading.value = true;
      try {
        const response = await axios.get(`${basePath.value}/list`);
        categories.value = response.data.categories;
      } finally {
        loading.value = false;
      }
    };

    const toggleCategoryActive = async (category) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Change category status?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post(`${basePath.value}/categories/update-status`, {
        id: category.id,
        status: !category.active,
      });
      category.active = !category.active;
      Swal.fire('Updated', 'Category status updated', 'success');
    };

    const toggleProductField = async (product, field) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Change product status?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post(`${basePath.value}/products/update-status`, {
        id: product.id,
        field,
        status: !product[field],
      });
      product[field] = !product[field];
      Swal.fire('Updated', 'Product status updated', 'success');
    };

    const deleteCategory = async (category) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({
        title: 'Delete category?',
        text: 'All products in this category will also be deleted.',
        icon: 'warning',
        showCancelButton: true,
      });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath.value}/categories/delete/${category.id}`);
      categories.value = categories.value.filter((c) => c.id !== category.id);
      Swal.fire('Deleted', 'Category deleted', 'success');
    };

    const deleteProduct = async (category, product) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Delete product?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath.value}/products/delete/${product.id}`);
      category.products = category.products.filter((p) => p.id !== product.id);
      Swal.fire('Deleted', 'Product deleted', 'success');
    };

    onMounted(fetchCatalog);

    return {
      categories,
      loading,
      basePath,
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
  <Layout>
    <Head :title="`Catalog — ${store.name}`" />
    <PageHeader :title="`Catalog — ${store.name}`" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/dashboard" />

    <div class="card mb-3">
      <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <div class="fw-semibold">{{ store.name }}</div>
          <small class="text-muted">{{ store.owner_name }} &middot; {{ store.address }}</small>
        </div>
        <div class="d-flex gap-2">
          <Link href="/pharmacy-delivery/admin/stores" class="btn btn-outline-secondary btn-sm">
            <i class="ri-arrow-left-line me-1"></i> Back to branches
          </Link>
          <Link :href="`${basePath}/import`" class="btn btn-outline-primary btn-sm">
            <i class="ri-upload-2-line me-1"></i> Bulk upload
          </Link>
          <Link :href="`${basePath}/categories/create`" class="btn btn-primary btn-sm">
            <i class="ri-add-line me-1"></i> Add category
          </Link>
        </div>
      </div>
    </div>

    <div v-if="loading" class="text-center text-muted py-5">Loading catalog&hellip;</div>

    <div v-else-if="!categories.length" class="text-center text-muted py-5">
      <p>No catalog categories yet.</p>
      <Link :href="`${basePath}/categories/create`" class="btn btn-primary btn-sm">Add first category</Link>
    </div>

    <div v-else class="vstack gap-3">
      <div v-for="category in categories" :key="category.id" class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div class="d-flex align-items-center gap-2">
            <span class="fw-semibold">{{ category.name }}</span>
            <span class="badge" :class="category.active ? 'bg-success' : 'bg-secondary'">
              {{ category.active ? 'Active' : 'Hidden' }}
            </span>
            <small class="text-muted">({{ category.products_count ?? category.products?.length ?? 0 }} products)</small>
          </div>
          <div class="d-flex gap-1">
            <button
              class="btn btn-outline-success btn-sm"
              :disabled="app_for === 'demo'"
              @click="toggleCategoryActive(category)"
            >
              {{ category.active ? 'Hide' : 'Show' }}
            </button>
            <button
              class="btn btn-outline-warning btn-sm"
              @click="router.get(`${basePath}/categories/edit/${category.id}`)"
            >
              <i class="bx bxs-edit-alt"></i>
            </button>
            <button
              class="btn btn-outline-primary btn-sm"
              @click="router.get(`${basePath}/products/create?category_id=${category.id}`)"
            >
              <i class="ri-add-line"></i> Product
            </button>
            <button
              class="btn btn-outline-danger btn-sm"
              :disabled="app_for === 'demo'"
              @click="deleteCategory(category)"
            >
              <i class="bx bx-trash"></i>
            </button>
          </div>
        </div>
        <div class="card-body p-0">
          <div v-if="!category.products?.length" class="text-center text-muted py-3">
            No products in this category.
            <a href="#" class="ms-1" @click.prevent="router.get(`${basePath}/products/create?category_id=${category.id}`)">Add product</a>
          </div>
          <div v-else class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Product</th>
                  <th>SKU</th>
                  <th>Unit</th>
                  <th>Price</th>
                  <th>Stock</th>
                  <th>Available</th>
                  <th>Active</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="product in category.products" :key="product.id">
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <img
                        v-if="product.image_url"
                        :src="product.image_url"
                        alt=""
                        class="rounded"
                        style="width:32px;height:32px;object-fit:cover;"
                      />
                      <div>
                        <div>
                          {{ product.name }}
                          <span v-if="product.requires_prescription" class="badge bg-warning-subtle text-warning ms-1">Rx</span>
                        </div>
                        <small v-if="product.description" class="text-muted text-truncate d-block" style="max-width:220px;">
                          {{ product.description }}
                        </small>
                      </div>
                    </div>
                  </td>
                  <td><code>{{ product.sku }}</code></td>
                  <td>{{ product.unit_value }} {{ product.unit_of_measure }}</td>
                  <td>
                    <div v-if="product.discount_price">
                      <span class="text-decoration-line-through text-muted small">₹{{ Number(product.price).toFixed(2) }}</span>
                      <div>₹{{ Number(product.discount_price).toFixed(2) }}</div>
                    </div>
                    <div v-else>₹{{ Number(product.price).toFixed(2) }}</div>
                  </td>
                  <td>{{ product.stock_qty }}</td>
                  <td>
                    <div class="form-check form-switch form-switch-sm">
                      <input
                        class="form-check-input"
                        type="checkbox"
                        :checked="product.is_available"
                        :disabled="app_for === 'demo'"
                        @click.prevent="toggleProductField(product, 'is_available')"
                      />
                    </div>
                  </td>
                  <td>
                    <div class="form-check form-switch form-switch-sm">
                      <input
                        class="form-check-input"
                        type="checkbox"
                        :checked="product.active"
                        :disabled="app_for === 'demo'"
                        @click.prevent="toggleProductField(product, 'active')"
                      />
                    </div>
                  </td>
                  <td class="text-nowrap">
                    <button
                      class="btn btn-outline-warning btn-sm"
                      @click="router.get(`${basePath}/products/edit/${product.id}`)"
                    >
                      <i class="bx bxs-edit-alt"></i>
                    </button>
                    <button
                      class="btn btn-outline-danger btn-sm"
                      :disabled="app_for === 'demo'"
                      @click="deleteProduct(category, product)"
                    >
                      <i class="bx bx-trash"></i>
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
