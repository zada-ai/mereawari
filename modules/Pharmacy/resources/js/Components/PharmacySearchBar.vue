<script>
import { router } from '@inertiajs/vue3';
import { ref, watch, onBeforeUnmount } from 'vue';

function debounce(fn, delay) {
  let timer;
  const debounced = (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => fn(...args), delay);
  };
  debounced.cancel = () => clearTimeout(timer);
  return debounced;
}

export default {
  props: {
    modelValue: {
      type: String,
      default: '',
    },
    placeholder: {
      type: String,
      default: 'Search stores, medicines…',
    },
    autoNavigate: {
      type: Boolean,
      default: true,
    },
    compact: {
      type: Boolean,
      default: false,
    },
    loading: {
      type: Boolean,
      default: false,
    },
    debounceMs: {
      type: Number,
      default: 400,
    },
  },
  emits: ['update:modelValue', 'search'],
  setup(props, { emit }) {
    const query = ref(props.modelValue);

    watch(() => props.modelValue, (value) => {
      query.value = value;
    });

    const submit = () => {
      const value = query.value.trim();
      emit('update:modelValue', value);
      emit('search', value);

      if (props.autoNavigate && value) {
        router.visit(`/pharmacy-delivery/search?q=${encodeURIComponent(value)}`);
      }
    };

    const debouncedSubmit = debounce(submit, props.debounceMs);

    const onInput = (e) => {
      query.value = e.target.value;
      emit('update:modelValue', query.value);
      debouncedSubmit();
    };

    const clearQuery = () => {
      debouncedSubmit.cancel();
      query.value = '';
      emit('update:modelValue', '');
      emit('search', '');
    };

    onBeforeUnmount(() => {
      debouncedSubmit.cancel();
    });

    return { query, submit, onInput, clearQuery };
  },
};
</script>

<template>
  <form
    class="ph-search-bar"
    :class="{ 'ph-search-bar--compact': compact }"
    @submit.prevent="submit"
  >
    <span v-if="loading" class="ph-search-bar__icon ph-search-bar__icon--spinner">
      <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
    </span>
    <i v-else class="ri-search-line ph-search-bar__icon"></i>

    <input
      :value="query"
      type="search"
      class="ph-search-bar__input"
      :placeholder="placeholder"
      @input="onInput"
    />

    <button
      v-if="query"
      type="button"
      class="ph-search-bar__clear"
      aria-label="Clear search"
      @click="clearQuery"
    >
      <i class="ri-close-line"></i>
    </button>

    <button class="ph-search-bar__btn" type="submit" :disabled="loading">
      <i v-if="compact" class="ri-search-line"></i>
      <span v-else>Search</span>
    </button>
  </form>
</template>

<style scoped>
.ph-search-bar {
  display: flex;
  align-items: center;
  background: var(--ph-surface);
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-pill);
  box-shadow: var(--ph-shadow-sm);
  overflow: hidden;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.ph-search-bar:focus-within {
  border-color: var(--ph-primary);
  box-shadow: 0 0 0 3px var(--ph-primary-soft), var(--ph-shadow-sm);
}

.ph-search-bar__icon {
  padding-left: 1.1rem;
  color: var(--ph-text-muted);
  font-size: 1.1rem;
  flex-shrink: 0;
}

.ph-search-bar__input {
  flex: 1;
  border: none;
  outline: none;
  padding: 0.85rem 0.75rem;
  font-size: 0.95rem;
  background: transparent;
  color: var(--ph-text);
  min-width: 0;
}

.ph-search-bar__input::placeholder {
  color: var(--ph-text-muted);
}

.ph-search-bar__btn {
  margin: 4px;
  padding: 0.55rem 1.25rem;
  border: none;
  border-radius: var(--ph-radius-pill);
  background: var(--ph-primary);
  color: #fff;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease;
  flex-shrink: 0;
}

.ph-search-bar__btn:hover {
  background: var(--ph-primary-dark);
}

.ph-search-bar--compact .ph-search-bar__input {
  padding: 0.6rem 0.5rem;
  font-size: 0.875rem;
}

.ph-search-bar--compact .ph-search-bar__btn {
  padding: 0.45rem 0.85rem;
}

.ph-search-bar__icon--spinner {
  display: flex;
  align-items: center;
}

.ph-search-bar__clear {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border: none;
  background: var(--ph-border);
  border-radius: 50%;
  color: var(--ph-text-muted);
  font-size: 0.85rem;
  cursor: pointer;
  flex-shrink: 0;
  margin-right: 0.25rem;
  transition: background 0.12s ease, color 0.12s ease;
}

.ph-search-bar__clear:hover {
  background: var(--ph-primary-soft);
  color: var(--ph-primary);
}
</style>
