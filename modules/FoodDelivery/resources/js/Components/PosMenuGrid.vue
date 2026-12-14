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
          items: (category.items || []).filter((item) => {
            if (!query) return true;
            return String(item.name || '').toLowerCase().includes(query);
          }),
        }))
        .filter((category) => (category.items || []).length > 0);
    },
    visibleItems() {
      if (this.activeCategoryId) {
        const category = this.filteredCategories.find((entry) => entry.id === this.activeCategoryId);
        return category?.items || [];
      }

      return this.filteredCategories.flatMap((category) => category.items || []);
    },
    categoryTabs() {
      return this.filteredCategories.map((category) => ({
        id: category.id,
        name: category.name,
      }));
    },
  },
  methods: {
    itemPrice(item) {
      if (item.has_variants) return 'From ₹' + Number(item.base_price || 0).toFixed(0);
      return '₹' + Number(item.base_price || 0).toFixed(2);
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
        placeholder="Search menu items…"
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
      <div v-if="!visibleItems.length" class="fd-pos__empty">No items found.</div>
      <div v-else class="fd-pos__grid">
        <button
          v-for="item in visibleItems"
          :key="item.id"
          type="button"
          class="fd-pos__item-card"
          @click="$emit('select-item', item)"
        >
          <img v-if="item.image_url" :src="item.image_url" :alt="item.name" class="fd-pos__item-thumb" loading="lazy" />
          <div v-else class="fd-pos__item-thumb fd-pos__item-thumb--placeholder">
            <i class="ri-restaurant-line"></i>
          </div>
          <div class="fd-pos__item-body">
            <div class="fd-pos__item-name">{{ item.name }}</div>
            <div class="fd-pos__item-price">{{ itemPrice(item) }}</div>
          </div>
        </button>
      </div>
    </div>
  </div>
</template>
