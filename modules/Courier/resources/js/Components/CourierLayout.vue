<script>
import AdminLayout from '@/Layouts/main.vue';

// Addon layouts may be removed from client distributions. A glob only imports
// files that exist at build time, so a missing addon can use the admin layout.
const dispatcherProLayouts = import.meta.glob(
  '/resources/js/Layouts/DispatcherPro/dispatchPromain.vue',
  { eager: true, import: 'default' },
);
const DispatcherProLayout =
  dispatcherProLayouts['/resources/js/Layouts/DispatcherPro/dispatchPromain.vue'] || AdminLayout;

/**
 * Courier order screens are shared by the admin panel and Dispatcher Pro. Each portal has its
 * own layout (menu, header), so pages wrap themselves in this and pass the `portal` prop the
 * controller sent.
 */
export default {
  components: { AdminLayout, DispatcherProLayout },
  props: { portal: { type: String, default: 'admin' } },
};
</script>

<template>
  <DispatcherProLayout v-if="portal === 'dispatcher-pro'"><slot /></DispatcherProLayout>
  <AdminLayout v-else><slot /></AdminLayout>
</template>
