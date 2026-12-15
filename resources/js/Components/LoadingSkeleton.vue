<script>
export default {
  props: {
    type: {
      type: String,
      default: 'cards',
      validator: (v) => ['cards', 'banner', 'list'].includes(v),
    },
    count: {
      type: Number,
      default: 3,
    },
  },
};
</script>

<template>
  <div v-if="type === 'banner'" class="storefront-skeleton storefront-skeleton-banner"></div>

  <div v-else-if="type === 'list'" class="d-flex flex-column gap-3">
    <div v-for="n in count" :key="n" class="storefront-skeleton storefront-skeleton-list-item"></div>
  </div>

  <div v-else class="row g-3">
    <div v-for="n in count" :key="n" class="col-md-6 col-lg-4">
      <div class="storefront-skeleton-card">
        <div class="storefront-skeleton storefront-skeleton-card__banner"></div>
        <div class="storefront-skeleton-card__body">
          <div class="storefront-skeleton storefront-skeleton-card__title"></div>
          <div class="storefront-skeleton storefront-skeleton-card__subtitle"></div>
          <div class="storefront-skeleton storefront-skeleton-card__meta"></div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
@keyframes storefront-shimmer {
  0% { background-position: -200% 0; }
  100% { background-position: 200% 0; }
}

.storefront-skeleton {
  background: linear-gradient(90deg, #eef1f6 25%, #f8f9fc 50%, #eef1f6 75%);
  background-size: 200% 100%;
  animation: storefront-shimmer 1.4s ease-in-out infinite;
  border-radius: var(--storefront-radius-sm, 10px);
}

.storefront-skeleton-banner {
  height: 200px;
  border-radius: var(--storefront-radius-lg, 20px);
}

.storefront-skeleton-list-item {
  height: 72px;
  border-radius: var(--storefront-radius-md, 14px);
}

.storefront-skeleton-card {
  background: var(--storefront-surface, #fff);
  border-radius: var(--storefront-radius-lg, 20px);
  overflow: hidden;
  box-shadow: var(--storefront-shadow-sm);
}

.storefront-skeleton-card__banner {
  height: 160px;
}

.storefront-skeleton-card__body {
  padding: 1rem 1.25rem 1.25rem;
}

.storefront-skeleton-card__title {
  height: 18px;
  width: 70%;
  margin-bottom: 0.5rem;
}

.storefront-skeleton-card__subtitle {
  height: 14px;
  width: 50%;
  margin-bottom: 0.75rem;
}

.storefront-skeleton-card__meta {
  height: 12px;
  width: 40%;
}
</style>
