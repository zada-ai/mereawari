<script>
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../Components/store-ui/SpListPageTemplate.vue';
import SpAlert from '../../../Components/store-ui/SpAlert.vue';
import SpSpinner from '../../../Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../Components/store-ui/SpEmptyState.vue';
import SpButton from '../../../Components/store-ui/SpButton.vue';
import SpBadge from '../../../Components/store-ui/SpBadge.vue';
import SpCard from '../../../Components/store-ui/SpCard.vue';

export default {
  components: {
    StorePortalLayout, Head, Link, SpListPageTemplate, SpAlert, SpSpinner, SpEmptyState, SpButton, SpBadge, SpCard,
  },
  props: {
    store: Object,
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const categories = ref([]);
    const loading = ref(true);
    const basePath = '/food-delivery/store/menu';

    const foodTypeBadge = (type) => ({
      veg: { class: 'fd-store-food-badge--veg', label: 'Veg' },
      non_veg: { class: 'fd-store-food-badge--non_veg', label: 'Non-veg' },
      egg: { class: 'fd-store-food-badge--egg', label: 'Egg' },
    }[type] || { class: '', label: type });

    const itemImage = (item) => item.image_url || null;

    const fetchMenu = async () => {
      loading.value = true;
      try {
        const response = await axios.get(`${basePath}/list`);
        categories.value = response.data.categories;
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Unable to load menu.', 'error');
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

    const toggleItemField = async (item, field) => {
      const result = await Swal.fire({ title: 'Change item status?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.post(`${basePath}/items/update-status`, { id: item.id, field, status: !item[field] });
      item[field] = !item[field];
    };

    const deleteCategory = async (category) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Delete category?', text: 'All items will be deleted.', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath}/categories/delete/${category.id}`);
      categories.value = categories.value.filter((c) => c.id !== category.id);
    };

    const deleteItem = async (category, item) => {
      if (props.app_for === 'demo') return;
      const result = await Swal.fire({ title: 'Delete item?', icon: 'warning', showCancelButton: true });
      if (!result.isConfirmed) return;
      await axios.delete(`${basePath}/items/delete/${item.id}`);
      category.items = category.items.filter((i) => i.id !== item.id);
    };

    const onBranchChanged = () => {
      fetchMenu();
    };

    onMounted(() => {
      fetchMenu();
      window.addEventListener('food-store-branch-changed', onBranchChanged);
    });

    onUnmounted(() => {
      window.removeEventListener('food-store-branch-changed', onBranchChanged);
    });

    watch(
      () => props.storePortal?.currentStore?.id,
      (storeId, previousId) => {
        if (storeId && previousId && storeId !== previousId) {
          fetchMenu();
        }
      },
    );

    return {
      categories,
      loading,
      basePath,
      foodTypeBadge,
      itemImage,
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
  <StorePortalLayout :title="`Menu — ${store.name}`" :store-portal="storePortal" :app_for="app_for">
    <SpAlert v-if="!storePortal.canManageMenu" variant="warning" title="Menu unavailable">
      Menu management unlocks when this branch is approved and active.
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
        icon="ri-restaurant-line"
        title="No menu categories yet"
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
                  {{ category.items_count ?? category.items?.length ?? 0 }} items
                </span>
              </div>
              <div class="d-flex gap-1 flex-wrap">
                <SpButton variant="secondary" size="sm" :disabled="app_for === 'demo'" @click="toggleCategoryActive(category)">
                  {{ category.active ? 'Hide' : 'Show' }}
                </SpButton>
                <SpButton variant="secondary" size="sm" @click="router.get(`${basePath}/categories/edit/${category.id}`)">
                  <i class="ri-edit-line" />
                </SpButton>
                <SpButton variant="primary" size="sm" @click="router.get(`${basePath}/items/create?category_id=${category.id}`)">
                  <i class="ri-add-line me-1" /> Item
                </SpButton>
                <SpButton variant="danger" size="sm" :disabled="app_for === 'demo'" @click="deleteCategory(category)">
                  <i class="ri-delete-bin-line" />
                </SpButton>
              </div>
            </div>
          </template>

          <SpEmptyState
            v-if="!category.items?.length"
            title="No items in this category"
            description="Add your first item to this category."
            action-label="Add item"
            @action="router.get(`${basePath}/items/create?category_id=${category.id}`)"
          />

          <div v-else>
            <div v-for="item in category.items" :key="item.id" class="fd-store-menu-item">
              <img
                v-if="itemImage(item)"
                :src="itemImage(item)"
                :alt="item.name"
                class="fd-store-menu-item__thumb"
                loading="lazy"
              />
              <div v-else class="fd-store-menu-item__thumb fd-store-menu-item__thumb--placeholder">
                <i class="ri-image-line" />
              </div>

              <div class="fd-store-menu-item__info">
                <div class="fd-store-menu-item__name">{{ item.name }}</div>
                <div v-if="item.description" class="fd-store-menu-item__desc">{{ item.description }}</div>
                <div class="fd-store-menu-item__meta">
                  <span class="fd-store-food-badge" :class="foodTypeBadge(item.food_type).class">
                    {{ foodTypeBadge(item.food_type).label }}
                  </span>
                  <SpBadge v-if="item.has_variants" variant="neutral">Variants</SpBadge>
                  <SpBadge :variant="item.is_available ? 'success' : 'neutral'">
                    {{ item.is_available ? 'Available' : 'Unavailable' }}
                  </SpBadge>
                  <SpButton
                    variant="secondary"
                    size="sm"
                    class="ms-1"
                    @click="toggleItemField(item, 'is_available')"
                  >
                    {{ item.is_available ? '86' : 'Restock' }}
                  </SpButton>
                  <span v-if="item.variant_groups_count || item.addons_count" class="sp-caption">
                    <span v-if="item.variant_groups_count">{{ item.variant_groups_count }} group(s)</span>
                    <span v-if="item.variant_groups_count && item.addons_count"> · </span>
                    <span v-if="item.addons_count">{{ item.addons_count }} add-on(s)</span>
                  </span>
                </div>
              </div>

              <div class="fd-store-menu-item__price">₹{{ Number(item.base_price).toFixed(2) }}</div>

              <div class="fd-store-menu-item__actions">
                <SpButton variant="secondary" size="sm" title="Customize" @click="router.get(`${basePath}/items/${item.id}/customize`)">
                  <i class="ri-list-settings-line" />
                </SpButton>
                <SpButton variant="secondary" size="sm" title="Edit" @click="router.get(`${basePath}/items/edit/${item.id}`)">
                  <i class="ri-edit-line" />
                </SpButton>
                <SpButton variant="danger" size="sm" title="Delete" :disabled="app_for === 'demo'" @click="deleteItem(category, item)">
                  <i class="ri-delete-bin-line" />
                </SpButton>
              </div>
            </div>
          </div>
        </SpCard>
      </div>
    </SpListPageTemplate>
  </StorePortalLayout>
</template>
