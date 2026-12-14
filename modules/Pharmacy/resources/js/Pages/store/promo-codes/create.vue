<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';
import SpFormPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormField.vue';
import SpFormActions from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormActions.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpSwitch from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';
import SpSpinner from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';

export default {
  components: {
    PharmacyStorePortalLayout, Head, Link,
    SpFormPageTemplate, SpFormField, SpFormActions,
    SpButton, SpSwitch, SpCard, SpBadge, SpAlert, SpSpinner, SpEmptyState,
  },
  props: {
    promo:            { type: Object, default: null },
    initial_catalog:  { type: Object, default: null },
    storePortal:      Object,
    app_for:          String,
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
      discount_target:     props.promo?.discount_target ?? 'order',
      product_ids:         props.promo?.product_ids ?? [],
      category_ids:        props.promo?.category_ids ?? [],
      starts_at:           props.promo?.starts_at ? props.promo.starts_at.replace(' ', 'T').slice(0, 16) : '',
      ends_at:             props.promo?.ends_at   ? props.promo.ends_at.replace(' ', 'T').slice(0, 16)   : '',
      active:              props.promo?.active ?? true,
    });

    const errors         = ref({});
    const successMessage = ref('');
    const loading        = ref(false);

    // ── Item/category picker state ─────────────────────────────────────────────
    // Store portal: catalog always belongs to the current branch — no store picker.
    const catalogCategories = ref(props.initial_catalog?.categories ?? []);
    const catalogItems      = ref(props.initial_catalog?.items ?? []);
    const catalogLoading    = ref(false);
    const itemSearch     = ref('');
    const categorySearch = ref('');

    const filteredItems = computed(() => {
      const q = itemSearch.value.toLowerCase();
      return q ? catalogItems.value.filter(i => i.name.toLowerCase().includes(q)) : catalogItems.value;
    });

    const filteredCategories = computed(() => {
      const q = categorySearch.value.toLowerCase();
      return q ? catalogCategories.value.filter(c => c.name.toLowerCase().includes(q)) : catalogCategories.value;
    });

    const itemsByCategory = computed(() => {
      const map = {};
      for (const item of filteredItems.value) {
        const catId = item.pharmacy_category_id;
        if (!map[catId]) {
          const cat = catalogCategories.value.find(c => c.id === catId);
          map[catId] = { id: catId, name: cat?.name ?? 'Uncategorised', items: [] };
        }
        map[catId].items.push(item);
      }
      return Object.values(map);
    });

    const hasItemRestrictions = computed(() =>
      form.value.product_ids.length > 0 || form.value.category_ids.length > 0
    );

    // If initial_catalog was not server-sent (shouldn't happen, but as a fallback), load it.
    onMounted(async () => {
      if (!props.initial_catalog) {
        catalogLoading.value = true;
        try {
          const { data } = await axios.get('/pharmacy-delivery/store/promo-codes/store-catalog');
          catalogItems.value      = data.items      ?? [];
          catalogCategories.value = data.categories ?? [];
        } catch (_) {}
        catalogLoading.value = false;
      }
    });

    const toggleItem = (id) => {
      const idx = form.value.product_ids.indexOf(id);
      if (idx === -1) form.value.product_ids.push(id);
      else            form.value.product_ids.splice(idx, 1);
    };

    const toggleCategory = (id) => {
      const idx = form.value.category_ids.indexOf(id);
      if (idx === -1) form.value.category_ids.push(id);
      else            form.value.category_ids.splice(idx, 1);
    };

    const clearRestrictions = () => {
      form.value.product_ids = [];
      form.value.category_ids  = [];
    };

    // ── Submit ─────────────────────────────────────────────────────────────────
    const submit = async () => {
      loading.value = true;
      errors.value  = {};

      const url = isEdit.value
        ? `/pharmacy-delivery/store/promo-codes/update/${props.promo.id}`
        : '/pharmacy-delivery/store/promo-codes/store';

      try {
        const payload = {
          ...form.value,
          code:                form.value.code.toUpperCase().trim(),
          active:              form.value.active ? 1 : 0,
          min_order_value:     form.value.min_order_value     || 0,
          max_discount_amount: form.value.max_discount_amount || null,
          total_uses_limit:    form.value.total_uses_limit    || null,
          starts_at:           form.value.starts_at           || null,
          ends_at:             form.value.ends_at             || null,
          product_ids:  hasItemRestrictions.value ? form.value.product_ids  : [],
          category_ids: hasItemRestrictions.value ? form.value.category_ids : [],
        };

        const response = await axios.post(url, payload);
        successMessage.value = response.data.successMessage;
        setTimeout(() => router.get('/pharmacy-delivery/store/promo-codes'), 1200);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else if (error.response?.status === 403) {
          errors.value = { code: [error.response.data.alertMessage || 'Not authorised.'] };
        }
      } finally {
        loading.value = false;
      }
    };

    return {
      form, errors, successMessage, loading, isEdit, submit,
      catalogCategories, catalogItems, catalogLoading,
      itemSearch, categorySearch, filteredItems, filteredCategories, itemsByCategory,
      hasItemRestrictions, toggleItem, toggleCategory, clearRestrictions,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout
    :title="isEdit ? 'Edit Promo Code' : 'New Promo Code'"
    :storePortal="storePortal"
    :app_for="app_for"
  >
    <Head :title="isEdit ? 'Edit Promo Code' : 'New Promo Code'" />

    <SpFormPageTemplate :title="isEdit ? 'Edit Promo Code' : 'New Promo Code'" @submit="submit">
      <SpAlert v-if="successMessage" variant="success" :title="successMessage" class="mb-3" />

      <SpCard>

              <SpFormField label="Code" required :error="errors.code?.[0]">
                <input
                  v-model="form.code"
                  type="text"
                  class="sp-input text-uppercase"
                  placeholder="e.g. SAVE20"
                  style="text-transform: uppercase"
                />
              </SpFormField>

              <div class="row mb-3">
                <div class="col-md-6">
                  <SpFormField label="Discount Type" required :error="errors.type?.[0]">
                    <select v-model="form.type" class="sp-select">
                      <option value="percentage">Percentage (%)</option>
                      <option value="flat">Flat amount</option>
                    </select>
                  </SpFormField>
                </div>
                <div class="col-md-6">
                  <SpFormField :label="form.type === 'percentage' ? 'Percentage (%)' : 'Flat Amount'" required :error="errors.value?.[0]">
                    <input v-model="form.value" type="number" step="0.01" min="0" class="sp-input" placeholder="e.g. 20" />
                  </SpFormField>
                </div>
              </div>

              <div class="row mb-3">
                <div class="col-md-6">
                  <SpFormField label="Minimum Order Value" hint="Leave blank or 0 for no minimum.">
                    <input v-model="form.min_order_value" type="number" step="0.01" min="0" class="sp-input" placeholder="0" />
                  </SpFormField>
                </div>
                <div class="col-md-6">
                  <SpFormField label="Max Discount Amount" hint="Caps the discount for percentage codes.">
                    <input
                      v-model="form.max_discount_amount"
                      type="number"
                      step="0.01"
                      min="0"
                      class="sp-input"
                      placeholder="e.g. 100"
                      :disabled="form.type === 'flat'"
                    />
                  </SpFormField>
                </div>
              </div>

              <div class="row mb-3">
                <div class="col-md-6">
                  <SpFormField label="Total Uses Limit" hint="Leave blank for unlimited.">
                    <input v-model="form.total_uses_limit" type="number" min="1" class="sp-input" placeholder="Unlimited" />
                  </SpFormField>
                </div>
                <div class="col-md-6">
                  <SpFormField label="Uses Per User" :error="errors.per_user_limit?.[0]">
                    <input v-model="form.per_user_limit" type="number" min="1" class="sp-input" placeholder="1" />
                  </SpFormField>
                </div>
              </div>

              <SpCard class="mb-3">
                <template #header>
                  <div class="d-flex align-items-center justify-content-between">
                    <div class="d-flex align-items-center gap-2">
                      <span class="sp-section-title">
                        <i class="ri-price-tag-3-line me-1" /> Item Restrictions
                      </span>
                      <SpBadge v-if="hasItemRestrictions" variant="neutral">
                        {{ form.product_ids.length }} item{{ form.product_ids.length !== 1 ? 's' : '' }},
                        {{ form.category_ids.length }} categor{{ form.category_ids.length !== 1 ? 'ies' : 'y' }}
                      </SpBadge>
                      <SpBadge v-else variant="success">All items</SpBadge>
                    </div>
                    <SpButton v-if="hasItemRestrictions" type="button" variant="danger" size="sm" @click="clearRestrictions">
                      <i class="ri-close-line me-1" /> Clear
                    </SpButton>
                  </div>
                </template>

                <p class="sp-caption mb-3">
                  Leave blank to apply the discount to <strong>all items</strong>.
                  Select specific products or categories to restrict the code to those only.
                </p>

                  <!-- Discount target radio -->
                  <div class="mb-3">
                    <label class="form-label fw-semibold">Discount applies to</label>
                    <div class="d-flex gap-4">
                      <div class="form-check">
                        <input class="form-check-input" type="radio" id="targetOrder" value="order" v-model="form.discount_target" />
                        <label class="form-check-label" for="targetOrder">
                          Whole order
                          <small class="text-muted d-block">Discount the full order subtotal (if matching items are present).</small>
                        </label>
                      </div>
                      <div class="form-check">
                        <input class="form-check-input" type="radio" id="targetItems" value="items" v-model="form.discount_target" />
                        <label class="form-check-label" for="targetItems">
                          Matched items only
                          <small class="text-muted d-block">Discount only the price of the matching items.</small>
                        </label>
                      </div>
                    </div>
                  </div>

                  <SpSpinner v-if="catalogLoading" />

                  <!-- Item + Category pickers -->
                  <div v-if="!catalogLoading && (catalogItems.length || catalogCategories.length)">
                    <div class="row">

                      <!-- Categories -->
                      <div class="col-md-4">
                        <div class="border rounded p-2 h-100">
                          <div class="d-flex align-items-center justify-content-between mb-2">
                            <small class="fw-semibold text-muted text-uppercase">Categories</small>
                            <small class="text-primary" v-if="form.category_ids.length">{{ form.category_ids.length }} selected</small>
                          </div>
                          <input v-model="categorySearch" type="text" class="sp-input sp-input--sm mb-2" placeholder="Search…" />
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
                                :checked="form.category_ids.includes(cat.id)"
                                @change="toggleCategory(cat.id)"
                              />
                              <label class="form-check-label w-100 small" :for="`cat-${cat.id}`" style="cursor:pointer">
                                {{ cat.name }}
                              </label>
                            </div>
                            <div v-if="!filteredCategories.length" class="text-muted small py-2 text-center">No categories found.</div>
                          </div>
                        </div>
                      </div>

                      <!-- Products grouped by category -->
                      <div class="col-md-8">
                        <div class="border rounded p-2 h-100">
                          <div class="d-flex align-items-center justify-content-between mb-2">
                            <small class="fw-semibold text-muted text-uppercase">Products</small>
                            <small class="text-primary" v-if="form.product_ids.length">{{ form.product_ids.length }} selected</small>
                          </div>
                          <input v-model="itemSearch" type="text" class="sp-input sp-input--sm mb-2" placeholder="Search products…" />
                          <div style="max-height: 280px; overflow-y: auto;">
                            <template v-for="group in itemsByCategory" :key="group.id">
                              <div class="text-muted small fw-semibold px-1 mt-2 mb-1">{{ group.name }}</div>
                              <div
                                v-for="item in group.items"
                                :key="item.id"
                                class="form-check py-1 px-2 rounded"
                                :class="{ 'bg-primary bg-opacity-10': form.product_ids.includes(item.id) }"
                              >
                                <input
                                  class="form-check-input"
                                  type="checkbox"
                                  :id="`item-${item.id}`"
                                  :checked="form.product_ids.includes(item.id)"
                                  @change="toggleItem(item.id)"
                                />
                                <label class="form-check-label w-100 small" :for="`item-${item.id}`" style="cursor:pointer">
                                  {{ item.name }}
                                </label>
                              </div>
                            </template>
                            <div v-if="!itemsByCategory.length" class="text-muted small py-2 text-center">No products found.</div>
                          </div>
                        </div>
                      </div>

                    </div>
                  </div>

                  <SpEmptyState
                    v-if="!catalogLoading && !catalogItems.length && !catalogCategories.length"
                    icon="ri-shopping-basket-line"
                    title="No products found"
                    description="Add products to your catalog first."
                  />

                  <p v-if="errors.product_ids" class="sp-form-field__error mt-2">{{ errors.product_ids[0] }}</p>
                  <p v-if="errors.category_ids" class="sp-form-field__error mt-2">{{ errors.category_ids[0] }}</p>
              </SpCard>

              <div class="row mb-3">
                <div class="col-md-6">
                  <SpFormField label="Valid From">
                    <input v-model="form.starts_at" type="datetime-local" class="sp-input" />
                  </SpFormField>
                </div>
                <div class="col-md-6">
                  <SpFormField label="Valid Until">
                    <input v-model="form.ends_at" type="datetime-local" class="sp-input" />
                  </SpFormField>
                </div>
              </div>

              <div class="mb-4">
                <SpSwitch v-model="form.active" label="Active" />
              </div>
      </SpCard>

      <SpFormActions>
        <SpButton type="submit" variant="primary" size="sm" :disabled="loading">
          {{ loading ? 'Saving…' : (isEdit ? 'Update' : 'Create') }} Promo Code
        </SpButton>
        <Link href="/pharmacy-delivery/store/promo-codes" class="sp-btn sp-btn--secondary sp-btn--sm">
          Cancel
        </Link>
      </SpFormActions>
    </SpFormPageTemplate>
  </PharmacyStorePortalLayout>
</template>
