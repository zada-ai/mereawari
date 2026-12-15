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
      default: 'Search restaurants, dishes, cuisines…',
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
        router.visit(`/food-delivery/search?q=${encodeURIComponent(value)}`);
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
      // When autoNavigate is on (home/header), stay on the current page after clear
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
    class="food-search-bar"
    :class="{ 'food-search-bar--compact': compact }"
    @submit.prevent="submit"
  >
    <!-- Leading icon: spinner while loading, search icon otherwise -->
    <span v-if="loading" class="food-search-bar__icon food-search-bar__icon--spinner">
      <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
    </span>
    <i v-else class="ri-search-line food-search-bar__icon"></i>

    <input
      :value="query"
      type="search"
      class="food-search-bar__input"
      :placeholder="placeholder"
      @input="onInput"
    />

    <!-- Clear button: shown when there is text -->
    <button
      v-if="query"
      type="button"
      class="food-search-bar__clear"
      aria-label="Clear search"
      @click="clearQuery"
    >
      <i class="ri-close-line"></i>
    </button>

    <button class="food-search-bar__btn" type="submit" :disabled="loading">
      <i v-if="compact" class="ri-search-line"></i>
      <span v-else>Search</span>
    </button>
  </form>
</template>

<style scoped>
.food-search-bar {
  display: flex;
  align-items: center;
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  border-radius: var(--fd-radius-pill);
  box-shadow: var(--fd-shadow-sm);
  overflow: hidden;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.food-search-bar:focus-within {
  border-color: rgba(226, 55, 68, 0.35);
  box-shadow: 0 0 0 3px rgba(226, 55, 68, 0.1), var(--fd-shadow-sm);
}

.food-search-bar__icon {
  padding-left: 1.1rem;
  color: var(--fd-text-muted, #6b7280);
  font-size: 1.1rem;
  flex-shrink: 0;
}

.food-search-bar__input {
  flex: 1;
  border: none;
  outline: none;
  padding: 0.85rem 0.75rem;
  font-size: 0.95rem;
  background: transparent;
  color: var(--fd-text, #1a1a2e);
  min-width: 0;
}

.food-search-bar__input::placeholder {
  color: var(--fd-text-muted, #6b7280);
}

.food-search-bar__btn {
  margin: 4px;
  padding: 0.55rem 1.25rem;
  border: none;
  border-radius: var(--fd-radius-pill);
  background: var(--fd-primary, #e23744);
  color: #fff;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease;
  flex-shrink: 0;
}

.food-search-bar__btn:hover {
  background: var(--fd-primary-dark, #c62828);
}

.food-search-bar--compact .food-search-bar__input {
  padding: 0.6rem 0.5rem;
  font-size: 0.875rem;
}

.food-search-bar--compact .food-search-bar__btn {
  padding: 0.45rem 0.85rem;
}

.food-search-bar__icon--spinner {
  display: flex;
  align-items: center;
}

.food-search-bar__clear {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border: none;
  background: var(--fd-border, rgba(15, 23, 42, 0.1));
  border-radius: 50%;
  color: var(--fd-text-muted, #6b7280);
  font-size: 0.85rem;
  cursor: pointer;
  flex-shrink: 0;
  margin-right: 0.25rem;
  transition: background 0.12s ease, color 0.12s ease;
}

.food-search-bar__clear:hover {
  background: rgba(226, 55, 68, 0.12);
  color: var(--fd-primary, #e23744);
}
</style>
