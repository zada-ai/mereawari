<script>
import { Head, router } from '@inertiajs/vue3';
import StorePortalLayout from '../../../Components/StorePortalLayout.vue';
import { ref, computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpFormPageTemplate from '../../../Components/store-ui/SpFormPageTemplate.vue';
import SpFormSection from '../../../Components/store-ui/SpFormSection.vue';
import SpFormActions from '../../../Components/store-ui/SpFormActions.vue';
import SpButton from '../../../Components/store-ui/SpButton.vue';
import SpCard from '../../../Components/store-ui/SpCard.vue';

const mapGroupsFromProps = (item) => (item?.variant_groups || item?.variantGroups || []).map((group, gi) => ({
  name: group.name,
  is_required: group.is_required ?? true,
  sort_order: group.sort_order ?? gi,
  options: (group.options || []).map((opt, oi) => ({
    name: opt.name,
    price: opt.price,
    is_default: opt.is_default ?? false,
    active: opt.active ?? true,
    sort_order: opt.sort_order ?? oi,
  })),
}));

const mapAddonsFromProps = (item) => (item?.addons || []).map((addon, i) => ({
  name: addon.name,
  price: addon.price,
  food_type: addon.food_type ?? 'veg',
  max_quantity: addon.max_quantity ?? 1,
  sort_order: addon.sort_order ?? i,
  active: addon.active ?? true,
}));

export default {
  components: {
    StorePortalLayout, Head, SpFormPageTemplate, SpFormSection, SpFormActions, SpButton, SpCard,
  },
  props: {
    store: Object,
    item: Object,
    app_for: String,
    storePortal: Object,
  },
  setup(props) {
    const errors = ref({});
    const saving = ref(false);
    const basePath = computed(() => `/food-delivery/store/menu`);
    const customizePath = computed(() => `${basePath.value}/items/${props.item.id}/customize`);

    const variantGroups = ref(mapGroupsFromProps(props.item));
    const addons = ref(mapAddonsFromProps(props.item));

    const addVariantGroup = () => {
      variantGroups.value.push({
        name: '',
        is_required: true,
        sort_order: variantGroups.value.length,
        options: [{ name: '', price: 0, is_default: true, active: true, sort_order: 0 }],
      });
    };

    const removeVariantGroup = (index) => {
      variantGroups.value.splice(index, 1);
    };

    const addOption = (groupIndex) => {
      const group = variantGroups.value[groupIndex];
      group.options.push({
        name: '',
        price: 0,
        is_default: group.options.length === 0,
        active: true,
        sort_order: group.options.length,
      });
    };

    const removeOption = (groupIndex, optionIndex) => {
      const group = variantGroups.value[groupIndex];
      group.options.splice(optionIndex, 1);
      if (group.options.length && !group.options.some((o) => o.is_default)) {
        group.options[0].is_default = true;
      }
    };

    const setDefaultOption = (groupIndex, optionIndex) => {
      variantGroups.value[groupIndex].options.forEach((opt, i) => {
        opt.is_default = i === optionIndex;
      });
    };

    const addAddon = () => {
      addons.value.push({
        name: '',
        price: 0,
        food_type: 'veg',
        max_quantity: 1,
        sort_order: addons.value.length,
        active: true,
      });
    };

    const removeAddon = (index) => {
      addons.value.splice(index, 1);
    };

    const buildPayload = () => ({
      variant_groups: variantGroups.value
        .filter((g) => g.name?.trim())
        .map((group, gi) => ({
          name: group.name.trim(),
          is_required: group.is_required,
          sort_order: group.sort_order ?? gi,
          options: group.options
            .filter((o) => o.name?.trim())
            .map((opt, oi) => ({
              name: opt.name.trim(),
              price: opt.price,
              is_default: opt.is_default,
              active: opt.active,
              sort_order: opt.sort_order ?? oi,
            })),
        }))
        .filter((g) => g.options.length > 0),
      addons: addons.value
        .filter((a) => a.name?.trim())
        .map((addon, i) => ({
          name: addon.name.trim(),
          price: addon.price,
          food_type: addon.food_type,
          max_quantity: addon.max_quantity,
          sort_order: addon.sort_order ?? i,
          active: addon.active,
        })),
    });

    const handleSubmit = async () => {

      errors.value = {};
      saving.value = true;
      try {
        const response = await axios.post(`${customizePath.value}/sync`, buildPayload());
        Swal.fire('Saved', response.data.successMessage, 'success');
        router.get(basePath.value);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
          Swal.fire('Validation', 'Please check variant and add-on fields.', 'error');
        } else {
          Swal.fire('Error', error.response?.data?.alertMessage || 'Failed to save', 'error');
        }
      } finally {
        saving.value = false;
      }
    };

    return {
      variantGroups,
      addons,
      errors,
      saving,
      basePath,
      addVariantGroup,
      removeVariantGroup,
      addOption,
      removeOption,
      setDefaultOption,
      addAddon,
      removeAddon,
      handleSubmit,
      router,
    };
  },
};
</script>

<template>
  <StorePortalLayout :title="`Customize — ${item.name}`" :store-portal="storePortal" :app_for="app_for">
    <Head :title="`Customize — ${item.name}`" />

    <SpFormPageTemplate :title="`Customize — ${item.name}`" :subtitle="`${store.name} · Base price ₹${Number(item.base_price).toFixed(2)}`" @submit="handleSubmit">
      <template #actions>
        <SpButton variant="secondary" size="sm" @click="router.get(`${basePath}/items/edit/${item.id}`)">
          Edit item details
        </SpButton>
      </template>

      <SpCard class="mb-3">
        <template #header>
          <div class="d-flex align-items-center justify-content-between">
            <span class="sp-section-title">Variant groups <small class="sp-caption">(pick one per group)</small></span>
            <SpButton type="button" variant="primary" size="sm" @click="addVariantGroup">
              <i class="ri-add-line" /> Add group
            </SpButton>
          </div>
        </template>

        <p v-if="!variantGroups.length" class="sp-caption mb-0">
          No variant groups. Item uses base price only.
        </p>

        <div v-for="(group, gi) in variantGroups" :key="gi" class="border rounded p-3 mb-3">
          <div class="row g-2 align-items-end mb-3">
            <div class="col-md-5">
              <label class="sp-form-field__label">Group name</label>
              <input v-model="group.name" type="text" class="sp-input" placeholder="e.g. Size" />
            </div>
            <div class="col-md-2">
              <label class="sp-form-field__label">Sort</label>
              <input v-model.number="group.sort_order" type="number" min="0" class="sp-input" />
            </div>
            <div class="col-md-3 d-flex align-items-end pb-1">
              <div class="form-check">
                <input :id="`req-${gi}`" v-model="group.is_required" class="form-check-input" type="checkbox" />
                <label class="form-check-label" :for="`req-${gi}`">Required</label>
              </div>
            </div>
            <div class="col-md-2 text-end">
              <SpButton type="button" variant="danger" size="sm" @click="removeVariantGroup(gi)">
                Remove group
              </SpButton>
            </div>
          </div>

          <div class="sp-table-wrap">
            <div class="sp-table-desktop table-responsive">
              <table class="sp-table">
                <thead>
                  <tr>
                    <th>Option</th>
                    <th style="width:140px">Extra price (₹)</th>
                    <th>Default</th>
                    <th>Active</th>
                    <th />
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(opt, oi) in group.options" :key="oi">
                    <td>
                      <input v-model="opt.name" type="text" class="sp-input sp-input--sm" placeholder="Half" />
                    </td>
                    <td>
                      <input v-model.number="opt.price" type="number" min="0" step="0.01" class="sp-input sp-input--sm" />
                    </td>
                    <td>
                      <input
                        class="form-check-input"
                        type="radio"
                        :name="`default-${gi}`"
                        :checked="opt.is_default"
                        @change="setDefaultOption(gi, oi)"
                      />
                    </td>
                    <td>
                      <input v-model="opt.active" class="form-check-input" type="checkbox" />
                    </td>
                    <td>
                      <SpButton
                        type="button"
                        variant="ghost"
                        size="sm"
                        :disabled="group.options.length <= 1"
                        @click="removeOption(gi, oi)"
                      >
                        <i class="ri-delete-bin-line" />
                      </SpButton>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
          <SpButton type="button" variant="secondary" size="sm" @click="addOption(gi)">
            <i class="ri-add-line" /> Add option
          </SpButton>
        </div>
      </SpCard>

      <SpCard class="mb-3">
        <template #header>
          <div class="d-flex align-items-center justify-content-between">
            <span class="sp-section-title">Add-ons / toppings <small class="sp-caption">(pick many)</small></span>
            <SpButton type="button" variant="primary" size="sm" @click="addAddon">
              <i class="ri-add-line" /> Add topping
            </SpButton>
          </div>
        </template>

        <p v-if="!addons.length" class="sp-caption mb-0">No add-ons configured.</p>

        <div v-else class="sp-table-wrap">
          <div class="sp-table-desktop table-responsive">
            <table class="sp-table">
              <thead>
                <tr>
                  <th>Name</th>
                  <th style="width:110px">Price (₹)</th>
                  <th style="width:110px">Type</th>
                  <th style="width:90px">Max qty</th>
                  <th style="width:70px">Sort</th>
                  <th>Active</th>
                  <th />
                </tr>
              </thead>
              <tbody>
                <tr v-for="(addon, ai) in addons" :key="ai">
                  <td>
                    <input v-model="addon.name" type="text" class="sp-input sp-input--sm" placeholder="Extra cheese" />
                  </td>
                  <td>
                    <input v-model.number="addon.price" type="number" min="0" step="0.01" class="sp-input sp-input--sm" />
                  </td>
                  <td>
                    <select v-model="addon.food_type" class="sp-select sp-select--sm">
                      <option value="veg">Veg</option>
                      <option value="non_veg">Non-veg</option>
                      <option value="egg">Egg</option>
                    </select>
                  </td>
                  <td>
                    <input v-model.number="addon.max_quantity" type="number" min="1" class="sp-input sp-input--sm" />
                  </td>
                  <td>
                    <input v-model.number="addon.sort_order" type="number" min="0" class="sp-input sp-input--sm" />
                  </td>
                  <td>
                    <input v-model="addon.active" class="form-check-input" type="checkbox" />
                  </td>
                  <td>
                    <SpButton type="button" variant="ghost" size="sm" @click="removeAddon(ai)">
                      <i class="ri-delete-bin-line" />
                    </SpButton>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </SpCard>

      <SpFormActions>
        <SpButton type="submit" variant="primary" :disabled="saving">
          {{ saving ? 'Saving…' : 'Save variants & add-ons' }}
        </SpButton>
        <SpButton type="button" variant="secondary" @click="router.get(basePath)">Cancel</SpButton>
      </SpFormActions>
    </SpFormPageTemplate>
  </StorePortalLayout>
</template>
