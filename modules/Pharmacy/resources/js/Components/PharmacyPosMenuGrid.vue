<script>
export default {
  props: {
    categories: { type: Array, default: () => [] },
    search: { type: String, default: '' },
    activeCategoryId: { type: [Number, String, null], default: null },
  },
  emits: ['update:search', 'select-category', 'select-item'],
  computed: {
    filteredCategories() {
      const query = this.search.trim().toLowerCase();
      return this.categories
        .map((category) => ({
          ...category,
          products: (category.products || []).filter((product) => {
            if (!query) return true;
            return String(product.name || '').toLowerCase().includes(query);
          }),
        }))
        .filter((category) => (category.products || []).length > 0);
    },
    visibleProducts() {
      if (this.activeCategoryId) {
        const category = this.filteredCategories.find((entry) => entry.id === this.activeCategoryId);
        return category?.products || [];
      }

      return this.filteredCategories.flatMap((category) => category.products || []);
    },
    categoryTabs() {
      return this.filteredCategories.map((category) => ({
        id: category.id,
        name: category.name,
      }));
    },
  },
  methods: {
    productPrice(product) {
      return '₹' + Number(product.effective_price ?? product.price ?? 0).toFixed(2);
    },
    outOfStock(product) {
      return Number(product.stock_qty || 0) <= 0;
    },
  },
};
</script>

<template>
  <div class="fd-pos__catalog">
    <div class="fd-pos__search">
      <input
        :value="search"
        type="search"
        class="form-control"
        placeholder="Search products…"
        @input="$emit('update:search', $event.target.value)"
      />
    </div>

    <div class="fd-pos__categories">
      <button
        type="button"
        class="fd-pos__cat-btn"
        :class="{ active: !activeCategoryId }"
        @click="$emit('select-category', null)"
      >
        All
      </button>
      <button
        v-for="category in categoryTabs"
        :key="category.id"
        type="button"
        class="fd-pos__cat-btn"
        :class="{ active: activeCategoryId === category.id }"
        @click="$emit('select-category', category.id)"
      >
        {{ category.name }}
      </button>
    </div>

    <div class="fd-pos__grid-wrap">
      <div v-if="!visibleProducts.length" class="fd-pos__empty">No products found.</div>
      <div v-else class="fd-pos__grid">
        <button
          v-for="product in visibleProducts"
          :key="product.id"
          type="button"
          class="fd-pos__item-card"
          :disabled="outOfStock(product)"
          @click="$emit('select-item', product)"
        >
          <img v-if="product.image_url" :src="product.image_url" :alt="product.name" class="fd-pos__item-thumb" loading="lazy" />
          <div v-else class="fd-pos__item-thumb fd-pos__item-thumb--placeholder">
            <i class="ri-shopping-basket-2-line"></i>
          </div>
          <div class="fd-pos__item-body">
            <div class="fd-pos__item-name">{{ product.name }}</div>
            <div class="fd-pos__item-price">{{ productPrice(product) }}</div>
            <div v-if="outOfStock(product)" class="sp-caption text-danger">Out of stock</div>
          </div>
        </button>
      </div>
    </div>
  </div>
</template>
