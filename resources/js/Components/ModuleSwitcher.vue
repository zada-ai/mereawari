<script setup>
import { computed, onMounted, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

const page = usePage();

const modules = computed(() => page.props.adminModules ?? []);

const selectedModuleId = computed(() => {
  const path = page.url.split('?')[0];

  if (path.startsWith('/food-delivery')) {
    return 'food';
  }

  if (path.startsWith('/grocery-delivery')) {
    return 'grocery';
  }

  if (path.startsWith('/pharmacy-delivery')) {
    return 'pharmacy';
  }

  if (path.startsWith('/ecommerce/admin')) {
    return 'ecommerce';
  }

  if (path.startsWith('/courier/admin')) {
    return 'courier';
  }

  return 'taxi';
});

const selectedModule = computed(() => {
  return modules.value.find((module) => module.id === selectedModuleId.value) ?? modules.value[0] ?? null;
});

const syncStoredModule = () => {
  const id = selectedModuleId.value;
  localStorage.setItem('selectedAdminModule', id);

  if (localStorage.getItem('selectedAdminModule') === 'delivery') {
    localStorage.setItem('selectedAdminModule', 'taxi');
  }
};

const selectModule = (module) => {
  localStorage.setItem('selectedAdminModule', module.id);

  if (module.dashboard && page.url.split('?')[0] !== module.dashboard) {
    router.visit(module.dashboard);
  }
};

onMounted(() => {
  syncStoredModule();
});

watch(() => page.url, () => {
  syncStoredModule();
});
</script>

<template>
  <BDropdown
    v-if="modules.length > 1"
    class="module-dropdown"
    variant="link"
    boundary="viewport"
    toggle-class="nav-link nav-menu module-switcher-toggle"
    menu-class="dropdown-menu-start module-switcher-menu"
  >
    <template #button-content>
      <i :class="[selectedModule?.icon ?? 'ri-apps-2-line']"></i>
      <span class="ms-2 module-label">{{ selectedModule?.label ?? 'Module' }}</span>
      <i class="ri-arrow-down-s-line ms-1 module-caret"></i>
    </template>

    <BLink
      v-for="module in modules"
      :key="module.id"
      href="javascript:void(0);"
      class="dropdown-item notify-item py-2 d-flex align-items-center"
      :title="module.label"
      :class="{ 'bg-primary-subtle text-dark': selectedModuleId === module.id }"
      @click="selectModule(module)"
    >
      <i :class="[module.icon, 'me-2 fs-18 text-primary']"></i>
      <span class="align-middle flex-grow-1">{{ module.label }}</span>
      <i
        v-if="selectedModuleId === module.id"
        class="bx bx-check text-primary fs-20"
      ></i>
    </BLink>
  </BDropdown>
</template>

<style scoped>
.module-dropdown {
  display: inline-flex;
  flex-shrink: 0;
  align-items: center;
}

.module-switcher-toggle::after {
  display: none !important;
}

.module-switcher-toggle {
  display: inline-flex !important;
  align-items: center;
  gap: 0.35rem;
  height: 36px !important;
  width: auto !important;
  min-height: 36px !important;
  min-width: unset !important;
  max-width: 200px;
  padding: 0 0.85rem !important;
  margin: 0;
  white-space: nowrap;
  border-radius: 12px !important;
  border: 1px solid rgba(15, 23, 42, 0.08) !important;
  background: #fff !important;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05) !important;
  text-decoration: none;
  font-size: 0.8125rem;
  font-weight: 500;
  color: #0f172a !important;
  transition: border-color 150ms ease, background-color 150ms ease,
    box-shadow 150ms ease;
}

.module-switcher-toggle:hover {
  border-color: rgba(15, 23, 42, 0.14) !important;
  background: #f8fafc !important;
}

.module-label {
  display: inline-block;
  max-width: 120px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  vertical-align: middle;
}

.module-caret {
  font-size: 16px;
  vertical-align: middle;
  flex-shrink: 0;
  opacity: 0.65;
}

.module-switcher-menu {
  min-width: 220px;
  border-radius: 12px !important;
  border: 1px solid rgba(15, 23, 42, 0.08) !important;
  box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08) !important;
  padding: 0.35rem !important;
}

.module-switcher-menu :deep(.dropdown-item) {
  border-radius: 8px;
  font-size: 0.8125rem;
  font-weight: 500;
  padding: 0.55rem 0.75rem;
  transition: background-color 150ms ease;
}

.module-switcher-menu :deep(.dropdown-item.bg-primary-subtle) {
  background-color: rgba(59, 75, 122, 0.1) !important;
  color: #3b4b7a !important;
}

@media screen and (max-width: 769px) and (min-width: 426px) {
  .module-label,
  .module-caret {
    display: none;
  }

  .module-switcher-toggle {
    max-width: none;
    padding: 0 0.65rem !important;
  }
}

@media screen and (max-width: 426px) {
  .module-label,
  .module-caret {
    display: none;
  }

  .module-switcher-toggle {
    max-width: none;
    padding: 0 0.65rem !important;
  }
}
</style>
