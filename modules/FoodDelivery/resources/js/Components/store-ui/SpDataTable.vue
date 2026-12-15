<script setup>
import { computed, useSlots } from 'vue';
import SpEmptyState from './SpEmptyState.vue';
import SpSpinner from './SpSpinner.vue';
import SpButton from './SpButton.vue';

const props = defineProps({
  columns: { type: Array, required: true },
  rows: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  search: { type: [String, null], default: null },
  pagination: { type: Object, default: null },
  emptyTitle: { type: String, default: 'No records found' },
  emptyDescription: { type: String, default: '' },
  emptyActionLabel: { type: String, default: '' },
});

const emit = defineEmits(['update:search', 'page-change', 'empty-action']);
const slots = useSlots();

const showSearch = computed(() => typeof props.search === 'string');
const showToolbar = computed(() => Boolean(slots.toolbar) || showSearch.value);

const totalPages = computed(() => {
  if (!props.pagination?.total || !props.pagination?.limit) {
    return 1;
  }
  return Math.max(1, Math.ceil(props.pagination.total / props.pagination.limit));
});

const pages = computed(() => {
  const current = props.pagination?.page || 1;
  const total = totalPages.value;
  const items = [];
  for (let i = 1; i <= total; i += 1) {
    if (i === 1 || i === total || Math.abs(i - current) <= 1) {
      items.push(i);
    }
  }
  return [...new Set(items)];
});
</script>

<template>
  <div class="sp-table-wrap">
    <div v-if="showToolbar" class="sp-table-toolbar">
      <slot name="toolbar" />
      <input
        v-if="showSearch"
        :value="search"
        type="search"
        class="sp-input"
        placeholder="Search..."
        style="max-width: 280px"
        @input="emit('update:search', $event.target.value)"
      />
    </div>

    <SpSpinner v-if="loading" large />

    <SpEmptyState
      v-else-if="!rows.length"
      :title="emptyTitle"
      :description="emptyDescription"
      :action-label="emptyActionLabel"
      @action="emit('empty-action')"
    />

    <template v-else>
      <div class="sp-table-desktop table-responsive">
        <table class="sp-table">
          <thead>
            <tr>
              <th v-for="col in columns" :key="col.key">{{ col.label }}</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(row, idx) in rows" :key="row.id || idx">
              <td v-for="col in columns" :key="col.key">
                <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                  {{ row[col.key] }}
                </slot>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="sp-table-cards">
        <div v-for="(row, idx) in rows" :key="row.id || `card-${idx}`" class="sp-table-card">
          <div v-for="col in columns" :key="col.key" class="sp-table-card__row">
            <span class="sp-table-card__label">{{ col.label }}</span>
            <span>
              <slot :name="`cell-${col.key}`" :row="row" :value="row[col.key]">
                {{ row[col.key] }}
              </slot>
            </span>
          </div>
          <slot name="card-actions" :row="row" />
        </div>
      </div>
    </template>

    <div v-if="pagination && totalPages > 1" class="sp-pagination">
      <SpButton
        variant="secondary"
        size="sm"
        :disabled="pagination.page <= 1"
        @click="emit('page-change', pagination.page - 1)"
      >
        Previous
      </SpButton>
      <SpButton
        v-for="p in pages"
        :key="p"
        :variant="p === pagination.page ? 'primary' : 'secondary'"
        size="sm"
        @click="emit('page-change', p)"
      >
        {{ p }}
      </SpButton>
      <SpButton
        variant="secondary"
        size="sm"
        :disabled="pagination.page >= totalPages"
        @click="emit('page-change', pagination.page + 1)"
      >
        Next
      </SpButton>
    </div>
  </div>
</template>
