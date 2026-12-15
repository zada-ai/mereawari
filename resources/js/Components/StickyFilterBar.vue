<script>
// Keeps a page's filter/sort controls pinned beneath the sticky storefront header
// while the results scroll. It only wraps the existing filter component; it does not
// touch filter state. The shadow appears once the bar is actually stuck.
export default {
  data() {
    return { stuck: false };
  },
  mounted() {
    // Children mount before StorefrontLayout publishes the header height, so wait a frame
    // and rebuild whenever the header resizes (phones wrap it onto two rows).
    this.raf = requestAnimationFrame(() => this.observe());
    window.addEventListener('resize', this.observe);
  },
  beforeUnmount() {
    cancelAnimationFrame(this.raf);
    window.removeEventListener('resize', this.observe);
    this.observer?.disconnect();
  },
  methods: {
    observe() {
      if (typeof IntersectionObserver === 'undefined' || !this.$refs.sentinel) {
        return;
      }
      this.observer?.disconnect();
      // A zero-height sentinel just above the bar leaves the viewport (under the header)
      // exactly when the bar becomes stuck.
      this.observer = new IntersectionObserver(
        ([entry]) => {
          this.stuck = !entry.isIntersecting && entry.boundingClientRect.top < (entry.rootBounds?.top ?? 0);
        },
        { rootMargin: `-${this.headerHeight()}px 0px 0px 0px`, threshold: 0 }
      );
      this.observer.observe(this.$refs.sentinel);
    },
    headerHeight() {
      const value = parseFloat(
        getComputedStyle(this.$refs.sentinel).getPropertyValue('--sf-header-h')
      );
      return Number.isFinite(value) ? Math.round(value) : 68;
    },
  },
};
</script>

<template>
  <!-- display: contents keeps the bar a direct layout child of the page container, so
       position: sticky is bounded by the whole results area, not by this wrapper. -->
  <div class="sf-sticky-filters__wrap">
    <div ref="sentinel" class="sf-sticky-filters__sentinel" aria-hidden="true"></div>
    <div class="sf-sticky-filters" :class="{ 'is-stuck': stuck }">
      <slot />
    </div>
  </div>
</template>

<style scoped>
.sf-sticky-filters__wrap {
  display: contents;
}

.sf-sticky-filters__sentinel {
  height: 1px;
  margin-bottom: -1px;
}

.sf-sticky-filters {
  position: sticky;
  top: var(--sf-header-h, 62px);
  z-index: 1010;
  margin-bottom: 1rem;
  padding: 0.6rem 0 0.1rem;
}

/* Full-bleed backdrop behind the bar; the shadow only shows once the bar is stuck. */
.sf-sticky-filters::before {
  content: '';
  position: absolute;
  z-index: -1;
  top: 0;
  bottom: 0;
  left: calc(50% - 50vw);
  width: 100vw;
  background: var(--storefront-bg, #fff);
  box-shadow: none;
  transition: box-shadow 0.15s ease;
}

.sf-sticky-filters.is-stuck::before {
  box-shadow: 0 6px 14px -8px rgba(15, 23, 42, 0.3);
}

/* Filter components carry their own bottom margin; the bar owns the spacing instead. */
.sf-sticky-filters > :deep(*) {
  margin-bottom: 0.5rem !important;
}

/* Keep an opened filter panel usable on short screens. */
.sf-sticky-filters :deep([class$='__panel']) {
  max-height: calc(100vh - var(--sf-header-h, 62px) - 5rem);
  overflow-y: auto;
}

/* Phones: one compact, horizontally scrollable row instead of wrapping to many lines. */
@media (max-width: 767.98px) {
  .sf-sticky-filters :deep([class$='__bar']) {
    flex-wrap: nowrap !important;
    overflow-x: auto;
    scrollbar-width: none;
    padding-bottom: 2px;
  }

  .sf-sticky-filters :deep([class$='__bar']::-webkit-scrollbar) {
    display: none;
  }

  .sf-sticky-filters :deep([class$='__bar'] > *) {
    flex-shrink: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sf-sticky-filters {
    transition: none;
  }
}
</style>
