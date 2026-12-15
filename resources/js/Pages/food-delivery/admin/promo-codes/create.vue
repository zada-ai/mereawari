<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed, watch } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    promo:        { type: Object, default: null },
    stores:       { type: Array,  default: () => [] },
    initial_menu: { type: Object, default: null },
  },
  setup(props) {
    const isEdit = computed(() => !!props.promo);

    const form = ref({
      code:                props.promo?.code ?? '',
      type:                props.promo?.type ?? 'percentage',
      value:               props.promo?.value ?? '',
      min_order_value:     props.promo?.min_order_value ?? '',
      max_discount_amount: props.promo?.max_discount_amount ?? '',
      total_uses_limit:    props.promo?.total_uses_limit ?? '',
      per_user_limit:      props.promo?.per_user_limit ?? 1,
      store_id:            props.promo?.store_id ?? '',
      discount_target:     props.promo?.discount_target ?? 'order',
      menu_item_ids:       props.promo?.menu_item_ids ?? [],
      category_ids:        props.promo?.category_ids ?? [],
      starts_at:           props.promo?.starts_at ? props.promo.starts_at.replace(' ', 'T').slice(0, 16) : '',
      ends_at:             props.promo?.ends_at   ? props.promo.ends_at.replace(' ', 'T').slice(0, 16)   : '',
      active:              props.promo?.active ?? true,
    });

    const errors         = ref({});
    const successMessage = ref('');
    const loading        = ref(false);

    // ── Item/category picker state ─────────────────────────────────────────────
    const browseStoreId   = ref(props.promo?.browse_store_id ?? props.promo?.store_id ?? '');
    const menuCategories  = ref(props.initial_menu?.categories ?? []);
    const menuItems       = ref(props.initial_menu?.items ?? []);
    const menuLoading     = ref(false);
    const itemSearch      = ref('');
    const categorySearch  = ref('');

    const filteredItems = computed(() => {
      const q = itemSearch.value.toLowerCase();
      return q ? menuItems.value.filter(i => i.name.toLowerCase().includes(q)) : menuItems.value;
    });

    const filteredCategories = computed(() => {
      const q = categorySearch.value.toLowerCase();
      return q ? menuCategories.value.filter(c => c.name.toLowerCase().includes(q)) : menuCategories.value;
    });

    // Items grouped by category for display.
    const itemsByCategory = computed(() => {
      const map = {};
      for (const item of filteredItems.value) {
        const catId = item.food_menu_category_id;
        if (!map[catId]) {
          const cat = menuCategories.value.find(c => c.id === catId);
          map[catId] = { id: catId, name: cat?.name ?? 'Uncategorised', items: [] };
        }
        map[catId].items.push(item);
      }
      return Object.values(map);
    });

    const hasItemRestrictions = computed(() =>
      form.value.menu_item_ids.length > 0 || form.value.category_ids.length > 0
    );

    // Load store menu on browse-store change.
    watch(browseStoreId, async (id) => {
      if (!id) {
        menuItems.value     = [];
        menuCategories.value = [];
        return;
      }
      menuLoading.value = true;
      try {
        const { data } = await axios.get(`/food-delivery/admin/promo-codes/store-menu/${id}`);
        menuItems.value      = data.items      ?? [];
        menuCategories.value = data.categories ?? [];
      } catch (_) {
        menuItems.value      = [];
        menuCategories.value = [];
      } finally {
        menuLoading.value = false;
      }
    });

    const toggleItem = (id) => {
      const idx = form.value.menu_item_ids.indexOf(id);
      if (idx === -1) form.value.menu_item_ids.push(id);
      else            form.value.menu_item_ids.splice(idx, 1);
    };

    const toggleCategory = (id) => {
      const idx = form.value.category_ids.indexOf(id);
      if (idx === -1) form.value.category_ids.push(id);
      else            form.value.category_ids.splice(idx, 1);
    };

    const clearRestrictions = () => {
      form.value.menu_item_ids = [];
      form.value.category_ids  = [];
    };

    // ── Submit ─────────────────────────────────────────────────────────────────
    const submit = async () => {
      loading.value = true;
      errors.value  = {};

      const url = isEdit.value
        ? `/food-delivery/admin/promo-codes/update/${props.promo.id}`
        : '/food-delivery/admin/promo-codes/store';

      try {
        const payload = {
          ...form.value,
          code:                form.value.code.toUpperCase().trim(),
          active:              form.value.active ? 1 : 0,
          min_order_value:     form.value.min_order_value     || 0,
          max_discount_amount: form.value.max_discount_amount || null,
          total_uses_limit:    form.value.total_uses_limit    || null,
          store_id:            form.value.store_id            || null,
          starts_at:           form.value.starts_at           || null,
          ends_at:             form.value.ends_at             || null,
          // Only send pivot data when there are restrictions.
          menu_item_ids: hasItemRestrictions.value ? form.value.menu_item_ids : [],
          category_ids:  hasItemRestrictions.value ? form.value.category_ids  : [],
        };

        const response = await axios.post(url, payload);
        successMessage.value = response.data.successMessage;
        setTimeout(() => router.get('/food-delivery/admin/promo-codes'), 1200);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        }
      } finally {
        loading.value = false;
      }
    };

    return {
      form, errors, successMessage, loading, isEdit, submit,
      browseStoreId, menuCategories, menuItems, menuLoading,
      itemSearch, categorySearch, filteredItems, filteredCategories, itemsByCategory,
      hasItemRestrictions, toggleItem, toggleCategory, clearRestrictions,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="isEdit ? 'Edit Promo Code' : 'Add Promo Code'" />
    <PageHeader :title="isEdit ? 'Edit Promo Code' : 'Add Promo Code'" pageTitle="Food Delivery" />

    <BRow class="justify-content-center">
      <BCol lg="9">
        <div v-if="successMessage" class="alert alert-success alert-border-left" role="alert">
          <i class="ri-check-line me-2"></i>{{ successMessage }}
        </div>

        <BCard>
          <BCardHeader>
            <h5 class="card-title mb-0">
              {{ isEdit ? 'Edit Promo Code' : 'New Promo Code' }}
            </h5>
          </BCardHeader>

          <BCardBody>
            <form @submit.prevent="submit">

              <!-- ── Code ─────────────────────────────────────────────────── -->
              <div class="mb-3">
                <label class="form-label">Code <span class="text-danger">*</span></label>
                <input
                  v-model="form.code"
                  type="text"
                  class="form-control text-uppercase"
                  placeholder="e.g. SAVE20"
                  style="text-transform: uppercase"
                />
                <div v-if="errors.code" class="invalid-feedback d-block">{{ errors.code[0] }}</div>
              </div>

              <!-- ── Type + Value ─────────────────────────────────────────── -->
              <BRow class="mb-3">
                <BCol md="6">
                  <label class="form-label">Discount Type <span class="text-danger">*</span></label>
                  <select v-model="form.type" class="form-select">
                    <option value="percentage">Percentage (%)</option>
                    <option value="flat">Flat amount</option>
                  </select>
                  <div v-if="errors.type" class="invalid-feedback d-block">{{ errors.type[0] }}</div>
                </BCol>
                <BCol md="6">
                  <label class="form-label">
                    {{ form.type === 'percentage' ? 'Percentage (%)' : 'Flat Amount' }}
                    <span class="text-danger">*</span>
                  </label>
                  <input
                    v-model="form.value"
                    type="number"
                    step="0.01"
                    min="0"
                    class="form-control"
                    placeholder="e.g. 20"
                  />
                  <div v-if="errors.value" class="invalid-feedback d-block">{{ errors.value[0] }}</div>
                </BCol>
              </BRow>

              <!-- ── Min order + Max discount ────────────────────────────── -->
              <BRow class="mb-3">
                <BCol md="6">
                  <label class="form-label">Minimum Order Value</label>
                  <input v-model="form.min_order_value" type="number" step="0.01" min="0" class="form-control" placeholder="0" />
                  <div class="form-text">Leave blank or 0 for no minimum.</div>
                </BCol>
                <BCol md="6">
                  <label class="form-label">Max Discount Amount</label>
                  <input
                    v-model="form.max_discount_amount"
                    type="number"
                    step="0.01"
                    min="0"
                    class="form-control"
                    placeholder="e.g. 100"
                    :disabled="form.type === 'flat'"
                  />
                  <div class="form-text">Caps the discount for percentage codes. Ignored for flat.</div>
                </BCol>
              </BRow>

              <!-- ── Usage limits ────────────────────────────────────────── -->
              <BRow class="mb-3">
                <BCol md="6">
                  <label class="form-label">Total Uses Limit</label>
                  <input v-model="form.total_uses_limit" type="number" min="1" class="form-control" placeholder="Unlimited" />
                  <div class="form-text">Leave blank for unlimited.</div>
                </BCol>
                <BCol md="6">
                  <label class="form-label">Uses Per User</label>
                  <input v-model="form.per_user_limit" type="number" min="1" class="form-control" placeholder="1" />
                  <div v-if="errors.per_user_limit" class="invalid-feedback d-block">{{ errors.per_user_limit[0] }}</div>
                </BCol>
              </BRow>

              <!-- ── Restaurant scope ────────────────────────────────────── -->
              <div class="mb-3">
                <label class="form-label">Restaurant (leave blank for global)</label>
                <select v-model="form.store_id" class="form-select">
                  <option value="">— Global (all restaurants) —</option>
                  <option v-for="store in stores" :key="store.id" :value="store.id">
                    {{ store.name }}
                  </option>
                </select>
                <div class="form-text">If a restaurant is selected, the code is only valid at that restaurant.</div>
              </div>

              <!-- ══════════════════════════════════════════════════════════ -->
              <!-- ── Item Restrictions section ──────────────────────────── -->
              <!-- ══════════════════════════════════════════════════════════ -->
              <div class="card border mb-3">
                <div class="card-header bg-light py-2 d-flex align-items-center justify-content-between">
                  <h6 class="mb-0 fw-semibold">
                    <i class="ri-price-tag-3-line me-1 text-primary"></i>
                    Item Restrictions
                    <span class="badge bg-secondary ms-2" v-if="hasItemRestrictions">
                      {{ form.menu_item_ids.length }} item{{ form.menu_item_ids.length !== 1 ? 's' : '' }},
                      {{ form.category_ids.length }} categor{{ form.category_ids.length !== 1 ? 'ies' : 'y' }}
                    </span>
                    <span class="badge bg-success ms-2" v-else>All items</span>
                  </h6>
                  <button
                    v-if="hasItemRestrictions"
                    type="button"
                    class="btn btn-sm btn-outline-danger"
                    @click="clearRestrictions"
                  >
                    <i class="ri-close-line me-1"></i>Clear
                  </button>
                </div>

                <div class="card-body">
                  <p class="text-muted small mb-3">
                    Leave blank to apply the discount to <strong>all items</strong>.
                    Select specific items or categories to restrict the code to those only.
                  </p>

                  <!-- Discount target radio -->
                  <div class="mb-3">
                    <label class="form-label fw-semibold">Discount applies to</label>
                    <div class="d-flex gap-3">
                      <div class="form-check">
                        <input
                          class="form-check-input"
                          type="radio"
                          id="targetOrder"
                          value="order"
                          v-model="form.discount_target"
                        />
                        <label class="form-check-label" for="targetOrder">
                          Whole order
                          <small class="text-muted d-block">Discount the full order subtotal (if matching items are present).</small>
                        </label>
                      </div>
                      <div class="form-check">
                        <input
                          class="form-check-input"
                          type="radio"
                          id="targetItems"
                          value="items"
                          v-model="form.discount_target"
                        />
                        <label class="form-check-label" for="targetItems">
                          Matched items only
                          <small class="text-muted d-block">Discount only the price of the matching items.</small>
                        </label>
                      </div>
                    </div>
                    <div v-if="errors.discount_target" class="invalid-feedback d-block">{{ errors.discount_target[0] }}</div>
                  </div>

                  <!-- Store selector for browsing items -->
                  <div class="mb-3">
                    <label class="form-label fw-semibold">
                      Browse items from restaurant
                    </label>
                    <select v-model="browseStoreId" class="form-select">
                      <option value="">— Select a restaurant to browse items —</option>
                      <option v-for="store in stores" :key="store.id" :value="store.id">
                        {{ store.name }}
                      </option>
                    </select>
                    <div class="form-text">Selecting a restaurant loads its menu items and categories below.</div>
                  </div>

                  <!-- Loading spinner -->
                  <div v-if="menuLoading" class="text-center py-3">
                    <span class="spinner-border spinner-border-sm text-primary me-1"></span>
                    Loading menu…
                  </div>

                  <!-- Item + Category pickers (side by side) -->
                  <div v-if="!menuLoading && browseStoreId && (menuItems.length || menuCategories.length)">
                    <BRow>

                      <!-- ── Categories ── -->
                      <BCol md="4">
                        <div class="border rounded p-2 h-100">
                          <div class="d-flex align-items-center justify-content-between mb-2">
                            <small class="fw-semibold text-muted text-uppercase">Categories</small>
                            <small class="text-primary" v-if="form.category_ids.length">
                              {{ form.category_ids.length }} selected
                            </small>
                          </div>
                          <input
                            v-model="categorySearch"
                            type="text"
                            class="form-control form-control-sm mb-2"
                            placeholder="Search…"
                          />
                          <div style="max-height: 280px; overflow-y: auto;">
                            <div
                              v-for="cat in filteredCategories"
                              :key="cat.id"
                              class="form-check py-1 px-2 rounded"
                              :class="{ 'bg-primary bg-opacity-10': form.category_ids.includes(cat.id) }"
                            >
                              <input
                                class="form-check-input"
                                type="checkbox"
                                :id="`cat-${cat.id}`"
                                :value="cat.id"
                                :checked="form.category_ids.includes(cat.id)"
                                @change="toggleCategory(cat.id)"
                              />
                              <label class="form-check-label w-100 cursor-pointer small" :for="`cat-${cat.id}`">
                                {{ cat.name }}
                              </label>
                            </div>
                            <div v-if="!filteredCategories.length" class="text-muted small py-2 text-center">
                              No categories found.
                            </div>
                          </div>
                        </div>
                      </BCol>

                      <!-- ── Menu items (grouped by category) ── -->
                      <BCol md="8">
                        <div class="border rounded p-2 h-100">
                          <div class="d-flex align-items-center justify-content-between mb-2">
                            <small class="fw-semibold text-muted text-uppercase">Menu Items</small>
                            <small class="text-primary" v-if="form.menu_item_ids.length">
                              {{ form.menu_item_ids.length }} selected
                            </small>
                          </div>
                          <input
                            v-model="itemSearch"
                            type="text"
                            class="form-control form-control-sm mb-2"
                            placeholder="Search items…"
                          />
                          <div style="max-height: 280px; overflow-y: auto;">
                            <template v-for="group in itemsByCategory" :key="group.id">
                              <div class="text-muted small fw-semibold px-1 mt-2 mb-1">
                                {{ group.name }}
                              </div>
                              <div
                                v-for="item in group.items"
                                :key="item.id"
                                class="form-check py-1 px-2 rounded"
                                :class="{ 'bg-primary bg-opacity-10': form.menu_item_ids.includes(item.id) }"
                              >
                                <input
                                  class="form-check-input"
                                  type="checkbox"
                                  :id="`item-${item.id}`"
                                  :value="item.id"
                                  :checked="form.menu_item_ids.includes(item.id)"
                                  @change="toggleItem(item.id)"
                                />
                                <label class="form-check-label w-100 cursor-pointer small" :for="`item-${item.id}`">
                                  {{ item.name }}
                                </label>
                              </div>
                            </template>
                            <div v-if="!itemsByCategory.length" class="text-muted small py-2 text-center">
                              No items found.
                            </div>
                          </div>
                        </div>
                      </BCol>

                    </BRow>
                  </div>

                  <!-- Prompt when no store selected -->
                  <div
                    v-if="!menuLoading && !browseStoreId"
                    class="text-muted text-center py-3 border rounded"
                  >
                    <i class="ri-store-line fs-3 d-block mb-1 opacity-50"></i>
                    Select a restaurant above to browse and pick items or categories.
                  </div>

                  <!-- Errors -->
                  <div v-if="errors.menu_item_ids" class="invalid-feedback d-block mt-2">{{ errors.menu_item_ids[0] }}</div>
                  <div v-if="errors.category_ids"  class="invalid-feedback d-block mt-2">{{ errors.category_ids[0] }}</div>
                </div>
              </div>
              <!-- ══════════════════════════════════════════════════════════ -->

              <!-- ── Schedule ────────────────────────────────────────────── -->
              <BRow class="mb-3">
                <BCol md="6">
                  <label class="form-label">Valid From</label>
                  <input v-model="form.starts_at" type="datetime-local" class="form-control" />
                </BCol>
                <BCol md="6">
                  <label class="form-label">Valid Until</label>
                  <input v-model="form.ends_at" type="datetime-local" class="form-control" />
                </BCol>
              </BRow>

              <!-- ── Active toggle ───────────────────────────────────────── -->
              <div class="mb-4">
                <div class="form-check form-switch form-switch-lg">
                  <input
                    v-model="form.active"
                    class="form-check-input"
                    type="checkbox"
                    role="switch"
                    id="promoActive"
                  />
                  <label class="form-check-label" for="promoActive">Active</label>
                </div>
              </div>

              <!-- ── Buttons ─────────────────────────────────────────────── -->
              <div class="d-flex gap-2">
                <BButton type="submit" variant="primary" :disabled="loading">
                  <span v-if="loading" class="spinner-border spinner-border-sm me-1"></span>
                  {{ isEdit ? 'Update' : 'Create' }} Promo Code
                </BButton>
                <Link href="/food-delivery/admin/promo-codes">
                  <BButton variant="light">Cancel</BButton>
                </Link>
              </div>

            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
