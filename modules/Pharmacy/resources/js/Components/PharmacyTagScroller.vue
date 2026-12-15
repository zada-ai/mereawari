<script>
import { Link } from '@inertiajs/vue3';

export default {
  components: { Link },
  props: {
    tags: {
      type: Array,
      default: () => [],
    },
  },
};
</script>

<template>
  <div class="ph-tag-scroller">
    <Link
      v-for="tag in tags"
      :key="tag.id"
      :href="`/pharmacy-delivery/stores?tag_id=${tag.id}`"
      class="ph-tag-scroller__item"
    >
      <div class="ph-tag-scroller__thumb">
        <img v-if="tag.image_url" :src="tag.image_url" :alt="tag.name" />
        <i v-else class="ri-price-tag-3-line"></i>
      </div>
      <span class="ph-tag-scroller__name">{{ tag.name }}</span>
    </Link>
  </div>
</template>

<style scoped>
.ph-tag-scroller {
  display: flex;
  gap: 1rem;
  overflow-x: auto;
  padding: 0.25rem 0 0.75rem;
  margin: 0 -0.25rem;
  scroll-snap-type: x mandatory;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none;
}

.ph-tag-scroller::-webkit-scrollbar {
  display: none;
}

.ph-tag-scroller__item {
  flex: 0 0 auto;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  width: 88px;
  text-decoration: none;
  color: var(--ph-text);
  scroll-snap-align: start;
  transition: transform 0.15s ease;
}

.ph-tag-scroller__item:hover {
  transform: translateY(-2px);
}

.ph-tag-scroller__thumb {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  overflow: hidden;
  background: var(--ph-primary-soft);
  border: 2px solid var(--ph-border);
  box-shadow: var(--ph-shadow-sm);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.5rem;
  color: var(--ph-primary);
}

.ph-tag-scroller__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.ph-tag-scroller__name {
  font-size: 0.8rem;
  font-weight: 600;
  text-align: center;
  line-height: 1.2;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
