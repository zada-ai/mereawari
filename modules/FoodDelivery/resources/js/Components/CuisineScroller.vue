<script>
import { Link } from '@inertiajs/vue3';

export default {
  components: { Link },
  props: {
    cuisines: {
      type: Array,
      default: () => [],
    },
  },
};
</script>

<template>
  <div class="fd-cuisine-scroller">
    <Link
      v-for="cuisine in cuisines"
      :key="cuisine.id"
      :href="`/food-delivery/restaurants?cuisine_id=${cuisine.id}`"
      class="fd-cuisine-scroller__item"
    >
      <div class="fd-cuisine-scroller__thumb">
        <img v-if="cuisine.image_url" :src="cuisine.image_url" :alt="cuisine.name" />
        <i v-else class="ri-restaurant-line"></i>
      </div>
      <span class="fd-cuisine-scroller__name">{{ cuisine.name }}</span>
      <span v-if="cuisine.stores_count" class="fd-cuisine-scroller__count">{{ cuisine.stores_count }}</span>
    </Link>
  </div>
</template>

<style scoped>
.fd-cuisine-scroller {
  display: flex;
  gap: 1rem;
  overflow-x: auto;
  padding: 0.25rem 0 0.75rem;
  margin: 0 -0.25rem;
  scroll-snap-type: x mandatory;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none;
}

.fd-cuisine-scroller::-webkit-scrollbar {
  display: none;
}

.fd-cuisine-scroller__item {
  flex: 0 0 auto;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.5rem;
  width: 88px;
  text-decoration: none;
  color: var(--fd-text, #1a1a2e);
  scroll-snap-align: start;
  transition: transform 0.15s ease;
}

.fd-cuisine-scroller__item:hover {
  transform: translateY(-2px);
}

.fd-cuisine-scroller__thumb {
  width: 72px;
  height: 72px;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(145deg, #fff5f5, #fff);
  border: 2px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  box-shadow: var(--fd-shadow-sm, 0 1px 3px rgba(15, 23, 42, 0.06));
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.5rem;
  color: var(--fd-primary, #e23744);
}

.fd-cuisine-scroller__thumb img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.fd-cuisine-scroller__name {
  font-size: 0.8rem;
  font-weight: 600;
  text-align: center;
  line-height: 1.2;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fd-cuisine-scroller__count {
  font-size: 0.7rem;
  color: var(--fd-text-muted, #6b7280);
  margin-top: -0.25rem;
}
</style>
