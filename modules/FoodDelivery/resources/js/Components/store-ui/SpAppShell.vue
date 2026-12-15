<script setup>
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';

defineProps({
  userName: { type: String, default: '' },
  userInitials: { type: String, default: 'SO' },
  roleLabel: { type: String, default: '' },
  companyName: { type: String, default: 'Store management' },
  navItems: { type: Array, default: () => [] },
  mobileNavItems: { type: Array, default: () => [] },
  pageTitle: { type: String, default: '' },
  pageSubtitle: { type: String, default: '' },
  isActive: { type: Function, default: () => false },
  brandIcon: { type: String, default: 'ri-restaurant-2-line' },
  brandTitle: { type: String, default: 'Restaurant Portal' },
});

defineEmits(['logout']);

const sidebarOpen = ref(false);

const closeSidebar = () => {
  sidebarOpen.value = false;
};

const openSidebar = () => {
  sidebarOpen.value = true;
};
</script>

<template>
  <div class="sp-shell">
    <a href="#sp-main-content" class="sp-skip-link">Skip to main content</a>

    <div
      class="sp-shell__sidebar-overlay"
      :class="{ 'sp-shell__sidebar-overlay--open': sidebarOpen }"
      @click="closeSidebar"
    />

    <aside
      class="sp-shell__sidebar fd-store-portal__sidebar"
      :class="{ 'sp-shell__sidebar--open': sidebarOpen }"
    >
      <div class="fd-store-portal__brand">
        <div class="d-flex align-items-center gap-3">
          <div class="fd-store-portal__brand-mark">
            <i :class="brandIcon" />
          </div>
          <div>
            <div class="fd-store-portal__brand-title">{{ brandTitle }}</div>
            <div class="fd-store-portal__brand-sub">{{ companyName }}</div>
          </div>
        </div>
        <div class="fd-store-portal__user-chip">
          <div class="fd-store-portal__user-avatar">{{ userInitials }}</div>
          <div>
            <div class="fd-store-portal__user-name">{{ userName }}</div>
            <div class="fd-store-portal__user-role">{{ roleLabel }}</div>
          </div>
        </div>
      </div>

      <nav class="fd-store-portal__nav" @click="closeSidebar">
        <div class="fd-store-portal__nav-label">Operations</div>
        <Link
          v-for="item in navItems.filter((i) => i.enabled)"
          :key="item.href"
          :href="item.href"
          :class="{ active: isActive(item.href), disabled: !item.enabled }"
        >
          <i :class="item.icon" />
          <span>{{ item.label }}</span>
          <span v-if="item.badge > 0" class="fd-store-nav-badge">{{ item.badge }}</span>
        </Link>
      </nav>

      <div class="fd-store-portal__footer">
        <button type="button" class="fd-store-portal__logout" @click="$emit('logout')">
          <i class="ri-logout-box-r-line" />
          Sign out
        </button>
      </div>
    </aside>

    <div class="sp-shell__main">
      <header class="sp-shell__topbar">
        <div class="d-flex align-items-center gap-3">
          <button
            type="button"
            class="sp-icon-btn d-lg-none"
            aria-label="Open menu"
            @click="openSidebar"
          >
            <i class="ri-menu-line" />
          </button>
          <div>
            <h1 class="sp-page-title">{{ pageTitle }}</h1>
            <div v-if="pageSubtitle" class="sp-caption">{{ pageSubtitle }}</div>
          </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap justify-content-end">
          <slot name="topbar-actions" />
        </div>
      </header>

      <div v-if="$slots.alerts">
        <slot name="alerts" />
      </div>

      <main id="sp-main-content" class="sp-shell__content fd-store-portal__content">
        <slot />
      </main>
    </div>

    <nav v-if="mobileNavItems.length" class="sp-shell__mobile-nav d-lg-none" aria-label="Mobile navigation">
      <div class="sp-mobile-nav">
        <Link
          v-for="item in mobileNavItems"
          :key="item.href"
          :href="item.href"
          class="sp-mobile-nav__item"
          :class="{ 'sp-mobile-nav__item--active': isActive(item.href) }"
        >
          <i :class="item.icon" />
          <span>{{ item.label }}</span>
          <span v-if="item.badge > 0" class="sp-mobile-nav__badge">{{ item.badge }}</span>
        </Link>
      </div>
    </nav>
  </div>
</template>

<style scoped>
.d-lg-none {
  display: none;
}

@media (max-width: 991px) {
  .d-lg-none {
    display: inline-flex;
  }
}
</style>
