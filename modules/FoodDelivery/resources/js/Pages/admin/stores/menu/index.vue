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
    const basePath = computed(() => `/food-delivery/admin/stores/${props.store.id}/menu`);

    const foodTypeBadge = (type) => ({
      veg: { class: 'bg-success', label: 'Veg' },
      non_veg: { class: 'bg-danger', label: 'Non-veg' },
      egg: { class: 'bg-warning text-dark', label: 'Egg' },
    }[type] || { class: 'bg-secondary', label: type });

    const fetchMenu = async () => {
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

    const toggleItemField = async (item, field) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Change item status?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post(`${basePath.value}/items/update-status`, {
        id: item.id,
        field,
        status: !item[field],
      });
      item[field] = !item[field];
      Swal.fire('Updated', 'Item status updated', 'success');
    };

    const deleteCategory = async (category) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({
        title: 'Delete category?',
        text: 'All items in this category will also be deleted.',
        icon: 'warning',
        showCancelButton: true,
      });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath.value}/categories/delete/${category.id}`);
      categories.value = categories.value.filter((c) => c.id !== category.id);
      Swal.fire('Deleted', 'Category deleted', 'success');
    };

    const deleteItem = async (category, item) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Delete item?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath.value}/items/delete/${item.id}`);
      category.items = category.items.filter((i) => i.id !== item.id);
      Swal.fire('Deleted', 'Item deleted', 'success');
    };

    onMounted(fetchMenu);

    return {
      categories,
      loading,
      basePath,
      foodTypeBadge,
      fetchMenu,
      toggleCategoryActive,
      toggleItemField,
      deleteCategory,
      deleteItem,
      router,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="`Menu — ${store.name}`" />
    <PageHeader :title="`Menu — ${store.name}`" pageTitle="Food Delivery" />

    <BCard class="mb-3">
      <BCardBody class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div>
          <div class="fw-semibold">{{ store.name }}</div>
          <small class="text-muted">{{ store.owner_name }} · {{ store.address }}</small>
        </div>
        <div class="d-flex gap-2">
          <Link href="/food-delivery/admin/stores" class="btn btn-soft-secondary btn-sm">
            <i class="ri-arrow-left-line me-1"></i> Back to branches
          </Link>
          <Link :href="`${basePath}/import`" class="btn btn-outline-primary btn-sm">
            <i class="ri-upload-2-line me-1"></i> Bulk upload
          </Link>
          <Link :href="`${basePath}/categories/create`" class="btn btn-primary btn-sm">
            <i class="ri-add-line me-1"></i> Add category
          </Link>
        </div>
      </BCardBody>
    </BCard>

    <div v-if="loading" class="text-center text-muted py-5">Loading menu…</div>

    <div v-else-if="!categories.length" class="text-center text-muted py-5">
      <p>No menu categories yet.</p>
      <Link :href="`${basePath}/categories/create`" class="btn btn-primary btn-sm">Add first category</Link>
    </div>

    <div v-else class="vstack gap-3">
      <BCard v-for="category in categories" :key="category.id" no-body>
        <BCardHeader class="d-flex flex-wrap align-items-center justify-content-between gap-2">
          <div class="d-flex align-items-center gap-2">
            <span class="fw-semibold">{{ category.name }}</span>
            <span class="badge" :class="category.active ? 'bg-success' : 'bg-secondary'">
              {{ category.active ? 'Active' : 'Hidden' }}
            </span>
            <small class="text-muted">({{ category.items_count ?? category.items?.length ?? 0 }} items)</small>
          </div>
          <div class="d-flex gap-1">
            <BButton
              class="btn btn-soft-success btn-sm"
              :disabled="app_for === 'demo'"
              @click="toggleCategoryActive(category)"
            >
              {{ category.active ? 'Hide' : 'Show' }}
            </BButton>
            <BButton
              class="btn btn-soft-warning btn-sm"
              @click="router.get(`${basePath}/categories/edit/${category.id}`)"
            >
              <i class="bx bxs-edit-alt"></i>
            </BButton>
            <BButton
              class="btn btn-soft-primary btn-sm"
              @click="router.get(`${basePath}/items/create?category_id=${category.id}`)"
            >
              <i class="ri-add-line"></i> Item
            </BButton>
            <BButton
              class="btn btn-soft-danger btn-sm"
              :disabled="app_for === 'demo'"
              @click="deleteCategory(category)"
            >
              <i class="bx bx-trash"></i>
            </BButton>
          </div>
        </BCardHeader>
        <BCardBody class="p-0">
          <div v-if="!category.items?.length" class="text-center text-muted py-3">
            No items in this category.
            <a href="#" class="ms-1" @click.prevent="router.get(`${basePath}/items/create?category_id=${category.id}`)">Add item</a>
          </div>
          <div v-else class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Item</th>
                  <th>Type</th>
                  <th>Price</th>
                  <th>Available</th>
                  <th>Active</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in category.items" :key="item.id">
                  <td>
                    <div class="d-flex align-items-center gap-2">
                      <img
                        v-if="item.image_url"
                        :src="item.image_url"
                        alt=""
                        class="rounded"
                        style="width:32px;height:32px;object-fit:cover;"
                      />
                      <div>
                        <div>{{ item.name }}</div>
                        <small v-if="item.description" class="text-muted text-truncate d-block" style="max-width:240px;">
                          {{ item.description }}
                        </small>
                      </div>
                    </div>
                  </td>
                  <td>
                    <span class="badge" :class="foodTypeBadge(item.food_type).class">
                      {{ foodTypeBadge(item.food_type).label }}
                    </span>
                  </td>
                  <td>
                    <div v-if="item.has_variants" class="text-muted small">Variants</div>
                    <div>₹{{ Number(item.base_price).toFixed(2) }}</div>
                    <small v-if="item.variant_groups_count || item.addons_count" class="text-muted">
                      <span v-if="item.variant_groups_count">{{ item.variant_groups_count }} group(s)</span>
                      <span v-if="item.variant_groups_count && item.addons_count"> · </span>
                      <span v-if="item.addons_count">{{ item.addons_count }} add-on(s)</span>
                    </small>
                  </td>
                  <td>
                    <div class="form-check form-switch form-switch-sm">
                      <input
                        class="form-check-input"
                        type="checkbox"
                        :checked="item.is_available"
                        :disabled="app_for === 'demo'"
                        @click.prevent="toggleItemField(item, 'is_available')"
                      />
                    </div>
                  </td>
                  <td>
                    <div class="form-check form-switch form-switch-sm">
                      <input
                        class="form-check-input"
                        type="checkbox"
                        :checked="item.active"
                        :disabled="app_for === 'demo'"
                        @click.prevent="toggleItemField(item, 'active')"
                      />
                    </div>
                  </td>
                  <td class="text-nowrap">
                    <BButton
                      class="btn btn-soft-info btn-sm"
                      title="Variants & add-ons"
                      @click="router.get(`${basePath}/items/${item.id}/customize`)"
                    >
                      <i class="ri-list-settings-line"></i>
                    </BButton>
                    <BButton
                      class="btn btn-soft-warning btn-sm"
                      @click="router.get(`${basePath}/items/edit/${item.id}`)"
                    >
                      <i class="bx bxs-edit-alt"></i>
                    </BButton>
                    <BButton
                      class="btn btn-soft-danger btn-sm"
                      :disabled="app_for === 'demo'"
                      @click="deleteItem(category, item)"
                    >
                      <i class="bx bx-trash"></i>
                    </BButton>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </BCardBody>
      </BCard>
    </div>
  </Layout>
</template>
