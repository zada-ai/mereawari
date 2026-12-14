<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const props = defineProps({
  // 'storefront' follows the storefront theme variables; 'dark' is for the dark landing navbar.
  variant: { type: String, default: 'storefront' },
});

const page = usePage();
const open = ref(false);
const root = ref(null);
const panel = ref(null);
const button = ref(null);
const panelStyle = ref({});

// Only modules that have a customer website to link to (ready, or coming soon).
const modules = computed(() => page.props.customerModules ?? []);

const currentKey = computed(() => {
  const path = page.url.split('?')[0];
  let best = null;

  modules.value.forEach((module) => {
    (module.paths?.length ? module.paths : [module.url]).forEach((prefix) => {
      if (prefix && (path === prefix || path.startsWith(prefix + '/')) && (!best || prefix.length > best.length)) {
        best = { key: module.key, length: prefix.length };
      }
    });
  });

  return best?.key ?? null;
});

const close = () => {
  open.value = false;
};

// The panel is teleported to <body> (a sticky header with a filter or transform would otherwise
// trap `position: fixed`), so desktop placement is worked out from the button.
const toggle = () => {
  if (open.value) {
    close();
    return;
  }

  if (window.innerWidth > 575 && button.value) {
    const rect = button.value.getBoundingClientRect();
    // Align the panel's edge with the button, but keep it fully on screen (the button sits on the
    // left in right-to-left pages).
    const width = Math.min(320, window.innerWidth - 24);
    const left = Math.min(Math.max(12, rect.right - width), window.innerWidth - width - 12);
    panelStyle.value = { top: `${rect.bottom + 10}px`, left: `${left}px`, width: `${width}px` };
  } else {
    panelStyle.value = {};
  }

  open.value = true;
};

const onDocumentClick = (event) => {
  if (!open.value) return;
  const target = event.target;
  if (root.value?.contains(target) || panel.value?.contains(target)) return;
  close();
};

const onKeydown = (event) => {
  if (event.key === 'Escape') close();
};

// Lets other buttons on the page (the landing hero) open the launcher.
const onOpenRequest = () => {
  // The landing header holds two launchers (desktop menu and phone bar); only the visible one answers.
  if (!open.value && button.value && button.value.offsetParent !== null) toggle();
};

onMounted(() => {
  window.addEventListener('module-launcher:open', onOpenRequest);
  document.addEventListener('click', onDocumentClick);
  document.addEventListener('keydown', onKeydown);
  window.addEventListener('resize', close);
});

onBeforeUnmount(() => {
  window.removeEventListener('module-launcher:open', onOpenRequest);
  document.removeEventListener('click', onDocumentClick);
  document.removeEventListener('keydown', onKeydown);
  window.removeEventListener('resize', close);
});

watch(() => page.url, close);
</script>

<template>
  <div v-if="modules.length > 1" ref="root" class="module-launcher" :class="`module-launcher--${variant}`">
    <button
      ref="button"
      type="button"
      class="module-launcher__btn"
      :aria-expanded="open"
      aria-haspopup="true"
      aria-label="Switch service"
      title="Services"
      @click.stop="toggle"
    >
      <i class="ri-apps-2-fill"></i>
    </button>

    <Teleport to="body">
    <div v-if="open" class="module-launcher__backdrop" @click="close"></div>

    <div v-if="open" ref="panel" class="module-launcher__panel" :class="`module-launcher--${variant}`" :style="panelStyle" role="menu">
      <div class="module-launcher__grid">
        <component
          :is="module.ready ? Link : 'span'"
          v-for="module in modules"
          :key="module.key"
          :href="module.ready ? module.url : undefined"
          class="module-launcher__item"
          :class="{ 'is-current': module.key === currentKey, 'is-disabled': !module.ready }"
          role="menuitem"
          :aria-current="module.key === currentKey ? 'page' : undefined"
          :aria-disabled="!module.ready"
        >
          <span class="module-launcher__icon">
            <img v-if="module.image_url" :src="module.image_url" :alt="module.name" />
            <i v-else :class="module.icon || 'ri-apps-2-line'"></i>
          </span>
          <span class="module-launcher__name">{{ module.name }}</span>
          <span v-if="!module.ready" class="module-launcher__soon">{{ module.coming_soon_label || 'Coming soon' }}</span>
        </component>
      </div>
    </div>
    </Teleport>
  </div>
</template>

<style scoped>
.module-launcher {
  position: relative;
  display: inline-block;
}

.module-launcher__btn {
  width: 42px;
  height: 42px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  font-size: 1.25rem;
  cursor: pointer;
  border: 1px solid var(--storefront-border, #e5e7eb);
  background: var(--storefront-surface, #fff);
  color: var(--storefront-text, #111827);
  transition: background 0.15s ease, border-color 0.15s ease;
}

.module-launcher__btn:hover {
  background: var(--storefront-primary-soft, #f3f4f6);
}

.module-launcher--dark .module-launcher__btn {
  border-color: rgba(255, 255, 255, 0.35);
  background: transparent;
  color: #fff;
}

.module-launcher--dark .module-launcher__btn:hover {
  background: rgba(255, 255, 255, 0.12);
}

/* Once the landing header turns white it gets the same filled look as the language button. */
:global(.navbar-landing.is-sticky .module-launcher--dark .module-launcher__btn) {
  border-color: #fff;
  background: var(--single_landing_header_bg, #0f766e);
  color: #fff;
}

:global(.navbar-landing.is-sticky .module-launcher--dark .module-launcher__btn:hover) {
  background: var(--lp-primary-deep, #064e47);
}

.module-launcher__panel {
  position: fixed;
  z-index: 1080;
  width: 320px;
  max-width: calc(100vw - 24px);
  padding: 14px;
  border-radius: 18px;
  background: #fff;
  box-shadow: 0 16px 40px rgba(15, 23, 42, 0.18);
}

.module-launcher__grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}

.module-launcher__item {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 12px 6px;
  border-radius: 14px;
  color: #0f172a;
  text-align: center;
  text-decoration: none;
  cursor: pointer;
}

.module-launcher__item:hover:not(.is-disabled) {
  background: #f1f5f9;
  color: #0f172a;
}

.module-launcher__item.is-current {
  background: #eef2ff;
}

.module-launcher__item.is-disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.module-launcher__icon {
  width: 46px;
  height: 46px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 14px;
  background: var(--lp-primary-dark, #0f766e);
  color: #fff;
  font-size: 1.4rem;
  overflow: hidden;
}

.module-launcher__icon img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}

.module-launcher__name {
  font-size: 0.78rem;
  font-weight: 600;
  line-height: 1.2;
}

.module-launcher__soon {
  font-size: 0.65rem;
  color: #64748b;
}

.module-launcher__backdrop {
  display: none;
}

/* Phones: the grid opens as a bottom sheet. */
@media (max-width: 575px) {
  .module-launcher__backdrop {
    display: block;
    position: fixed;
    inset: 0;
    z-index: 1070;
    background: rgba(15, 23, 42, 0.45);
  }

  .module-launcher__panel {
    top: auto !important;
    right: 0 !important;
    bottom: 0;
    left: 0 !important;
    width: auto !important;
    width: auto;
    max-width: none;
    padding: 20px 16px 28px;
    border-radius: 22px 22px 0 0;
  }
}
</style>
