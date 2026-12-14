<script>
import '../../../../FoodDelivery/resources/css/pos-theme.css';
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import StorePortalPreferences from '../../../../FoodDelivery/resources/js/Components/StorePortalPreferences.vue';
import SpButton from '../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';

export default {
  components: { Head, StorePortalPreferences, SpButton },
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
        <div class="fd-pos__title">{{ store?.name || 'Pharmacy POS' }}</div>
        <div class="fd-pos__subtitle">Point of sale · {{ title }}</div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <StorePortalPreferences @theme-change="posDark = $event" />
        <SpButton variant="secondary" size="sm" href="/pharmacy-delivery/store/dashboard">
          <i class="ri-arrow-left-line" /> Back to portal
        </SpButton>
      </div>
    </header>
    <slot />
  </div>
</template>
