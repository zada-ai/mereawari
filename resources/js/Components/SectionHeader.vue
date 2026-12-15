<script>
import { Link } from '@inertiajs/vue3';

export default {
  components: { Link },
  props: {
    title: {
      type: String,
      required: true,
    },
    linkText: {
      type: String,
      default: '',
    },
    linkHref: {
      type: String,
      default: '',
    },
  },
};
</script>

<template>
  <div class="storefront-section-header">
    <h2 class="storefront-section-header__title">{{ title }}</h2>
    <Link v-if="linkText && linkHref" :href="linkHref" class="storefront-section-header__link">
      {{ linkText }} <i class="ri-arrow-right-s-line"></i>
    </Link>
  </div>
</template>

<style scoped>
.storefront-section-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1.25rem;
}

.storefront-section-header__title {
  font-size: 1.25rem;
  font-weight: 700;
  letter-spacing: -0.02em;
  margin: 0;
  color: var(--storefront-text, #1a1a2e);
}

.storefront-section-header__link {
  font-size: 0.875rem;
  font-weight: 600;
  color: var(--storefront-primary, #3b4b7a);
  text-decoration: none;
  white-space: nowrap;
  transition: opacity 0.15s ease;
}

.storefront-section-header__link:hover {
  opacity: 0.75;
}
</style>
