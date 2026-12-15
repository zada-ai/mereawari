<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

defineProps({
  label: { type: String, default: '' },
});

// The bar appears once the hero (with its own button) has scrolled out of view.
const visible = ref(false);
let observer = null;

const openLauncher = () => {
  if (document.querySelector('.module-launcher__btn')) {
    window.dispatchEvent(new CustomEvent('module-launcher:open'));
    return;
  }

  document.getElementById('modules')?.scrollIntoView({ behavior: 'smooth' });
};

onMounted(() => {
  const hero = document.getElementById('home');

  if (!hero || !('IntersectionObserver' in window)) return;

  observer = new IntersectionObserver((entries) => {
    visible.value = !entries[0].isIntersecting;
  }, { threshold: 0.05 });

  observer.observe(hero);
});

onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
  <template v-if="label">
    <div class="sticky-cta d-md-none" :class="{ 'is-visible': visible }" :aria-hidden="!visible">
      <button type="button" class="sticky-cta__btn" :tabindex="visible ? 0 : -1" @click.stop="openLauncher">
        {{ label }}
        <i class="ri-arrow-right-line"></i>
      </button>
    </div>
    <!-- Keeps the last bit of the page (the footer) clear of the bar. -->
    <div class="sticky-cta-spacer d-md-none"></div>
  </template>
</template>

<style scoped>
.sticky-cta {
  position: fixed;
  right: 0;
  bottom: 0;
  left: 0;
  z-index: 1030;
  padding: 12px 16px calc(12px + env(safe-area-inset-bottom));
  background: rgba(255, 255, 255, 0.94);
  backdrop-filter: blur(8px);
  box-shadow: 0 -6px 24px rgba(15, 23, 42, 0.12);
  transform: translateY(110%);
  transition: transform 0.25s ease;
  pointer-events: none;
}

.sticky-cta.is-visible {
  transform: none;
  pointer-events: auto;
}

.sticky-cta__btn {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  padding: 14px 20px;
  border: 0;
  border-radius: 999px;
  background: var(--lp-primary-dark, #0f766e);
  color: #fff;
  font-weight: 700;
  font-size: 1rem;
}

.sticky-cta-spacer {
  height: calc(76px + env(safe-area-inset-bottom));
}
</style>
