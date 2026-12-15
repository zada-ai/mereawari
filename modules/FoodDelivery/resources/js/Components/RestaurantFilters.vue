<script>
export default {
  props: {
    cuisines: {
      type: Array,
      default: () => [],
    },
    filters: {
      type: Object,
      required: true,
    },
  },
  emits: ['update:filters'],
  data() {
    return {
      expanded: false,
    };
  },
  computed: {
    activeFilterCount() {
      let count = 0;
      if (this.filters.min_rating) count++;
      if (this.filters.max_distance_km) count++;
      if (this.filters.max_delivery_mins) count++;
      if (this.filters.has_offers) count++;
      if (this.filters.veg_only) count++;
      if (this.filters.cuisine_id?.length) count += this.filters.cuisine_id.length;
      return count;
    },
  },
  methods: {
    update(key, value) {
      this.$emit('update:filters', { ...this.filters, [key]: value });
    },
    toggleCuisine(id) {
      const current = [...(this.filters.cuisine_id || [])];
      const index = current.indexOf(id);
      if (index >= 0) {
        current.splice(index, 1);
      } else {
        current.push(id);
      }
      this.update('cuisine_id', current);
    },
    isCuisineActive(id) {
      return (this.filters.cuisine_id || []).includes(id);
    },
    clearFilters() {
      this.$emit('update:filters', {
        sort: this.filters.sort,
        min_rating: null,
        max_distance_km: null,
        max_delivery_mins: null,
        has_offers: false,
        veg_only: false,
        cuisine_id: [],
      });
    },
  },
};
</script>

<template>
  <div class="food-filters">
    <div class="food-filters__bar">
      <div class="food-filters__sort">
        <i class="ri-sort-desc"></i>
        <select :value="filters.sort" @change="update('sort', $event.target.value)">
          <option value="distance">Nearest</option>
          <option value="rating">Top rated</option>
          <option value="delivery_time">Fastest delivery</option>
          <option value="popular">Popular</option>
        </select>
      </div>

      <button
        type="button"
        class="food-filters__toggle"
        :class="{ 'is-active': expanded || activeFilterCount > 0 }"
        @click="expanded = !expanded"
      >
        <i class="ri-filter-3-line"></i>
        Filters
        <span v-if="activeFilterCount" class="food-filters__badge">{{ activeFilterCount }}</span>
      </button>

      <button
        type="button"
        class="food-filters__offer"
        :class="{ 'is-active': filters.has_offers }"
        @click="update('has_offers', !filters.has_offers)"
      >
        <i class="ri-price-tag-3-line"></i> Offers
      </button>

      <button
        type="button"
        class="food-filters__veg"
        :class="{ 'is-active': filters.veg_only }"
        @click="update('veg_only', !filters.veg_only)"
      >
        <span class="fd-veg-icon">🥦</span> Veg only
      </button>

      <button
        v-if="activeFilterCount"
        type="button"
        class="food-filters__clear"
        @click="clearFilters"
      >
        Clear all
      </button>
    </div>

    <div v-if="expanded" class="food-filters__panel">
      <div class="food-filters__grid">
        <div class="food-filters__field">
          <label>Min rating</label>
          <select :value="filters.min_rating || ''" @change="update('min_rating', $event.target.value || null)">
            <option value="">Any</option>
            <option value="3">3+ stars</option>
            <option value="4">4+ stars</option>
            <option value="4.5">4.5+ stars</option>
          </select>
        </div>
        <div class="food-filters__field">
          <label>Max distance (km)</label>
          <input
            type="number"
            min="1"
            step="0.5"
            :value="filters.max_distance_km || ''"
            placeholder="Any"
            @change="update('max_distance_km', $event.target.value || null)"
          />
        </div>
        <div class="food-filters__field">
          <label>Max delivery (mins)</label>
          <input
            type="number"
            min="10"
            step="5"
            :value="filters.max_delivery_mins || ''"
            placeholder="Any"
            @change="update('max_delivery_mins', $event.target.value || null)"
          />
        </div>
      </div>

      <div v-if="cuisines.length" class="food-filters__cuisines">
        <label>Cuisines</label>
        <div class="food-filters__cuisine-chips">
          <button
            v-for="cuisine in cuisines"
            :key="cuisine.id"
            type="button"
            class="food-filters__cuisine-chip"
            :class="{ 'is-active': isCuisineActive(cuisine.id) }"
            @click="toggleCuisine(cuisine.id)"
          >
            {{ cuisine.name }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.food-filters {
  margin-bottom: 1.5rem;
}

.food-filters__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.food-filters__sort {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.5rem 1rem;
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-pill);
  box-shadow: var(--fd-shadow-sm);
  font-size: 0.875rem;
}

.food-filters__sort i {
  color: var(--fd-text-muted, #6b7280);
}

.food-filters__sort select {
  border: none;
  outline: none;
  background: transparent;
  font-weight: 600;
  color: var(--fd-text, #1a1a2e);
  cursor: pointer;
}

.food-filters__toggle,
.food-filters__offer {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.5rem 1rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-pill);
  background: var(--fd-surface, #fff);
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--fd-text, #1a1a2e);
  cursor: pointer;
  box-shadow: var(--fd-shadow-sm);
  transition: all 0.15s ease;
}

.food-filters__toggle:hover,
.food-filters__offer:hover {
  border-color: rgba(226, 55, 68, 0.25);
}

.food-filters__toggle.is-active,
.food-filters__offer.is-active {
  background: var(--fd-primary-soft, rgba(226, 55, 68, 0.1));
  border-color: var(--fd-primary, #e23744);
  color: var(--fd-primary, #e23744);
}

.food-filters__badge {
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: var(--fd-radius-pill);
  background: var(--fd-primary, #e23744);
  color: #fff;
  font-size: 0.7rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
}

.food-filters__veg {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  padding: 0.5rem 1rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-pill);
  background: var(--fd-surface, #fff);
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--fd-text, #1a1a2e);
  cursor: pointer;
  box-shadow: var(--fd-shadow-sm);
  transition: all 0.15s ease;
}

.food-filters__veg:hover {
  border-color: rgba(34, 197, 94, 0.35);
}

.food-filters__veg.is-active {
  background: rgba(34, 197, 94, 0.1);
  border-color: #16a34a;
  color: #16a34a;
}

.food-filters__clear {
  border: none;
  background: none;
  font-size: 0.8rem;
  font-weight: 600;
  color: var(--fd-primary, #e23744);
  cursor: pointer;
  padding: 0.5rem;
}

.food-filters__panel {
  margin-top: 0.75rem;
  padding: 1.25rem;
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-md, 14px);
  box-shadow: var(--fd-shadow-sm);
}

.food-filters__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 1rem;
  margin-bottom: 1rem;
}

.food-filters__field label {
  display: block;
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--fd-text-muted, #6b7280);
  margin-bottom: 0.4rem;
}

.food-filters__field select,
.food-filters__field input {
  width: 100%;
  padding: 0.55rem 0.75rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-sm, 10px);
  font-size: 0.875rem;
  background: var(--fd-bg, #f8f9fc);
  outline: none;
}

.food-filters__field select:focus,
.food-filters__field input:focus {
  border-color: rgba(226, 55, 68, 0.35);
}

.food-filters__cuisines label {
  display: block;
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--fd-text-muted, #6b7280);
  margin-bottom: 0.6rem;
}

.food-filters__cuisine-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.food-filters__cuisine-chip {
  padding: 0.4rem 0.9rem;
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-pill);
  background: var(--fd-bg, #f8f9fc);
  font-size: 0.8rem;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.15s ease;
}

.food-filters__cuisine-chip.is-active {
  background: var(--fd-primary, #e23744);
  border-color: var(--fd-primary, #e23744);
  color: #fff;
}
</style>
