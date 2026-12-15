<script>
export default {
  props: {
    item: { type: Object, default: null },
  },
  emits: ['close', 'add'],
  data() {
    return {
      selectedVariants: {},
      addonQty: {},
      quantity: 1,
    };
  },
  watch: {
    item: {
      immediate: true,
      handler(value) {
        if (!value) return;
        this.quantity = 1;
        this.addonQty = {};
        this.selectedVariants = {};
        (value.variant_groups || []).forEach((group) => {
          const defaultOption = (group.options || []).find((option) => option.is_default) || group.options?.[0];
          if (defaultOption) {
            this.selectedVariants[group.id] = defaultOption.id;
          }
        });
      },
    },
  },
  computed: {
    unitPrice() {
      if (!this.item) return 0;

      // Variant option prices are extras on top of base_price (0 = same as base).
      let total = Number(this.item.base_price || 0);

      if (this.item.has_variants) {
        (this.item.variant_groups || []).forEach((group) => {
          const optionId = this.selectedVariants[group.id];
          const option = (group.options || []).find((entry) => entry.id === optionId);
          if (option) total += Number(option.price || 0);
        });
      }

      (this.item.addons || []).forEach((addon) => {
        const qty = Number(this.addonQty[addon.id] || 0);
        if (qty > 0) total += Number(addon.price || 0) * qty;
      });

      return total;
    },
    canAdd() {
      if (!this.item) return false;
      if (!this.item.has_variants) return true;

      return (this.item.variant_groups || []).every((group) => {
        if (!group.is_required) return true;
        return Boolean(this.selectedVariants[group.id]);
      });
    },
    variantLabels() {
      const labels = [];
      (this.item?.variant_groups || []).forEach((group) => {
        const option = (group.options || []).find((entry) => entry.id === this.selectedVariants[group.id]);
        if (option) labels.push(`${group.name}: ${option.name}`);
      });
      return labels;
    },
    addonLabels() {
      const labels = [];
      (this.item?.addons || []).forEach((addon) => {
        const qty = Number(this.addonQty[addon.id] || 0);
        if (qty > 0) labels.push(qty > 1 ? `${addon.name} x${qty}` : addon.name);
      });
      return labels;
    },
  },
  methods: {
    selectVariant(groupId, optionId) {
      this.selectedVariants[groupId] = optionId;
    },
    changeAddon(addonId, delta) {
      const addon = (this.item?.addons || []).find((entry) => entry.id === addonId);
      if (!addon) return;
      const next = Math.max(0, Math.min((this.addonQty[addonId] || 0) + delta, addon.max_quantity));
      this.addonQty[addonId] = next;
    },
    submit() {
      if (!this.canAdd) return;

      const addons = (this.item.addons || [])
        .filter((addon) => (this.addonQty[addon.id] || 0) > 0)
        .map((addon) => ({ id: addon.id, qty: this.addonQty[addon.id] }));

      this.$emit('add', {
        food_menu_item_id: this.item.id,
        name: this.item.name,
        image_url: this.item.image_url,
        food_type: this.item.food_type,
        quantity: this.quantity,
        variant_option_ids: Object.values(this.selectedVariants).map(Number).filter(Boolean),
        addons,
        variant_labels: this.variantLabels,
        addon_labels: this.addonLabels,
        unit_price: this.unitPrice,
      });
      this.$emit('close');
    },
  },
};
</script>

<template>
  <div v-if="item" class="fd-pos-modal">
    <div class="fd-pos-modal__backdrop" @click="$emit('close')"></div>
    <div class="fd-pos-modal__panel">
      <div class="fd-pos-modal__header">
        <div>
          <div class="fw-bold">{{ item.name }}</div>
          <div class="text-muted small">₹{{ unitPrice.toFixed(2) }} each</div>
        </div>
        <button type="button" class="btn btn-sm btn-light" @click="$emit('close')">
          <i class="ri-close-line"></i>
        </button>
      </div>

      <div class="fd-pos-modal__body">
        <div v-for="group in item.variant_groups || []" :key="group.id" class="mb-3">
          <div class="fw-semibold small mb-2">
            {{ group.name }}
            <span v-if="group.is_required" class="text-danger">*</span>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <button
              v-for="option in group.options || []"
              :key="option.id"
              type="button"
              class="btn btn-sm"
              :class="selectedVariants[group.id] === option.id ? 'btn-primary' : 'btn-outline-secondary'"
              @click="selectVariant(group.id, option.id)"
            >
              {{ option.name }} (+₹{{ Number(option.price).toFixed(0) }})
            </button>
          </div>
        </div>

        <div v-if="item.addons?.length" class="mb-3">
          <div class="fw-semibold small mb-2">Add-ons</div>
          <div v-for="addon in item.addons" :key="addon.id" class="d-flex align-items-center justify-content-between mb-2">
            <div class="small">{{ addon.name }} (+₹{{ Number(addon.price).toFixed(0) }})</div>
            <div class="fd-pos__qty">
              <button type="button" @click="changeAddon(addon.id, -1)">−</button>
              <span>{{ addonQty[addon.id] || 0 }}</span>
              <button type="button" @click="changeAddon(addon.id, 1)">+</button>
            </div>
          </div>
        </div>

        <div class="d-flex align-items-center justify-content-between">
          <span class="fw-semibold">Quantity</span>
          <div class="fd-pos__qty">
            <button type="button" @click="quantity = Math.max(1, quantity - 1)">−</button>
            <span>{{ quantity }}</span>
            <button type="button" @click="quantity += 1">+</button>
          </div>
        </div>
      </div>

      <div class="fd-pos-modal__footer">
        <button type="button" class="btn btn-light flex-grow-1" @click="$emit('close')">Cancel</button>
        <button type="button" class="btn btn-primary flex-grow-1" :disabled="!canAdd" @click="submit">
          Add · ₹{{ (unitPrice * quantity).toFixed(2) }}
        </button>
      </div>
    </div>
  </div>
</template>
