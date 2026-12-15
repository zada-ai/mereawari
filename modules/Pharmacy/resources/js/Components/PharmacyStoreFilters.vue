<script>
export default {
  props: {
    filters: {
      type: Object,
      required: true,
    },
    tags: {
      type: Array,
      default: () => [],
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
      if (this.filters.tag_id?.length) count += this.filters.tag_id.length;
      return count;
    },
  },
  methods: {
    update(key, value) {
      this.$emit('update:filters', { ...this.filters, [key]: value });
    },
    toggleTag(id) {
      const current = [...(this.filters.tag_id || [])];
      const index = current.indexOf(id);
      if (index >= 0) {
        current.splice(index, 1);
      } else {
        current.push(id);
      }
      this.update('tag_id', current);
    },
    isTagActive(id) {
      return (this.filters.tag_id || []).includes(id);
    },
    clearFilters() {
      this.$emit('update:filters', { sort: this.filters.sort, min_rating: null, max_distance_km: null, tag_id: [] });
      this.expanded = false;
    },
  },
};
</script>

<template>
  <div class="ph-filters">
    <div class="ph-filters__bar">
      <div class="ph-filters__sort">
        <i class="ri-sort-desc"></i>
        <select :value="filters.sort" @change="update('sort', $event.target.value)">
          <option value="distance">Nearest</option>
          <option value="rating">Top rated</option>
          <option value="popular">Popular</option>
        </select>
      </div>

      <button
        type="button"
        class="ph-filters__toggle"
        :class="{ 'is-active': expanded || activeFilterCount > 0 }"
        @click="expanded = !expanded"
      >
        <i class="ri-filter-3-line"></i>
        Filters
        <span v-if="activeFilterCount" class="ph-filters__badge">{{ activeFilterCount }}</span>
      </button>

      <button v-if="activeFilterCount" type="button" class="ph-filters__clear" @click="clearFilters">
        Clear all
      </button>
    </div>

    <div v-if="expanded" class="ph-filters__panel">
      <div class="ph-filters__field">
        <label>Min rating</label>
        <select :value="filters.min_rating || ''" @change="update('min_rating', $event.target.value || null)">
          <option value="">Any</option>
          <option value="3">3+ stars</option>
          <option value="4">4+ stars</option>
          <option value="4.5">4.5+ stars</option>
        </select>
      </div>
      <div class="ph-filters__field">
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

      <div v-if="tags.length" class="ph-filters__tags">
        <label>Tags</label>
        <div class="ph-filters__tag-chips">
          <button
            v-for="tag in tags"
            :key="tag.id"
            type="button"
            class="ph-filters__tag-chip"
            :class="{ 'is-active': isTagActive(tag.id) }"
            @click="toggleTag(tag.id)"
          >
            {{ tag.name }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.ph-filters {
  margin-bottom: 1.25rem;
}

.ph-filters__bar {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  flex-wrap: wrap;
}

.ph-filters__sort {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  color: var(--ph-text-muted);
}

.ph-filters__sort select {
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-pill);
  padding: 0.4rem 0.85rem;
  font-size: 0.85rem;
  font-weight: 600;
  background: var(--ph-surface);
  color: var(--ph-text);
}

.ph-filters__toggle,
.ph-filters__clear {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.4rem 0.85rem;
  border-radius: var(--ph-radius-pill);
  border: 1px solid var(--ph-border);
  background: var(--ph-surface);
  color: var(--ph-text);
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.ph-filters__toggle:hover {
  border-color: var(--ph-primary-soft);
}

.ph-filters__toggle.is-active {
  background: var(--ph-primary-soft);
  border-color: var(--ph-primary);
  color: var(--ph-primary);
}

.ph-filters__badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 18px;
  height: 18px;
  border-radius: 50%;
  background: var(--ph-primary);
  color: #fff;
  font-size: 0.7rem;
  font-weight: 700;
}

.ph-filters__clear {
  border-color: transparent;
  background: none;
  color: var(--ph-primary);
}

.ph-filters__panel {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
  margin-top: 0.85rem;
  padding: 1rem;
  background: var(--ph-bg);
  border-radius: var(--ph-radius-md);
}

.ph-filters__field {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  min-width: 160px;
}

.ph-filters__field label {
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: var(--ph-text-muted);
}

.ph-filters__field select,
.ph-filters__field input {
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-sm);
  padding: 0.5rem 0.75rem;
  font-size: 0.875rem;
  background: var(--ph-surface);
  color: var(--ph-text);
}

.ph-filters__tags {
  flex-basis: 100%;
}

.ph-filters__tags label {
  display: block;
  font-size: 0.75rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.03em;
  color: var(--ph-text-muted);
  margin-bottom: 0.6rem;
}

.ph-filters__tag-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.ph-filters__tag-chip {
  padding: 0.4rem 0.9rem;
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-pill);
  background: var(--ph-surface);
  color: var(--ph-text);
  font-size: 0.8rem;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.15s ease;
}

.ph-filters__tag-chip.is-active {
  background: var(--ph-primary);
  border-color: var(--ph-primary);
  color: #fff;
}
</style>
