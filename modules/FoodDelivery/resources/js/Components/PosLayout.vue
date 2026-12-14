<script>
import '../../css/pos-theme.css';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import StorePortalPreferences from './StorePortalPreferences.vue';
import SpButton from './store-ui/SpButton.vue';

export default {
  components: { Head, Link, StorePortalPreferences, SpButton },
  props: {
    store: Object,
    storePortal: Object,
    title: { type: String, default: 'POS' },
  },
  setup() {
    const posDark = ref(false);

    return { posDark };
  },
};
</script>

<template>
  <div class="fd-pos" :class="{ 'fd-store-portal--dark': posDark }">
    <Head :title="`${title} — ${store?.name || 'POS'}`" />
    <header class="fd-pos__header">
      <div>
        <div class="fd-pos__title">{{ store?.name || 'Restaurant POS' }}</div>
        <div class="fd-pos__subtitle">Point of sale · {{ title }}</div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <StorePortalPreferences @theme-change="posDark = $event" />
        <SpButton variant="secondary" size="sm" href="/food-delivery/store/dashboard">
          <i class="ri-arrow-left-line" /> Back to portal
        </SpButton>
      </div>
    </header>
    <slot />
  </div>
</template>
