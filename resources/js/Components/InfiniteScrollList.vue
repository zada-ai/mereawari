<script>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

export default {
  props: {
    hasMore: {
      type: Boolean,
      default: false,
    },
    loading: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['load-more'],
  setup(props, { emit }) {
    const sentinel = ref(null);
    let observer = null;

    const observe = () => {
      if (!sentinel.value) {
        return;
      }

      observer?.disconnect();
      observer = new IntersectionObserver((entries) => {
        if (entries[0]?.isIntersecting && props.hasMore && !props.loading) {
          emit('load-more');
        }
      }, { rootMargin: '200px' });

      observer.observe(sentinel.value);
    };

    onMounted(observe);
    onBeforeUnmount(() => observer?.disconnect());
    watch(() => [props.hasMore, props.loading], observe);

    return { sentinel };
  },
};
</script>

<template>
  <div>
    <slot />
    <div ref="sentinel" class="storefront-infinite-scroll-sentinel">
      <span v-if="loading" class="storefront-infinite-scroll-sentinel__loading">
        <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
        Loading more…
      </span>
      <span v-else-if="!hasMore" class="storefront-infinite-scroll-sentinel__end">You've seen it all</span>
    </div>
  </div>
</template>

<style scoped>
.storefront-infinite-scroll-sentinel {
  min-height: 56px;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1.5rem 0;
}

.storefront-infinite-scroll-sentinel__loading {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.875rem;
  color: var(--storefront-text-muted, #6b7280);
}

.storefront-infinite-scroll-sentinel__end {
  font-size: 0.8rem;
  color: var(--storefront-text-muted, #6b7280);
}
</style>
