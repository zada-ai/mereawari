<script>
import { computed, onUnmounted, ref } from 'vue';

const helpByTab = {
  general: {
    title: 'General settings',
    summary: 'Turn the Food Delivery module on and control where customers and drivers see it.',
    bullets: [
      'Enable the base module before the customer website addon.',
      'Preparation time is the default for new store branches.',
    ],
  },
  delivery: {
    title: 'Delivery fees',
    summary: 'Default delivery pricing for new branches. Individual stores can override these.',
    bullets: [
      'Flat = fixed fee; Distance = per km; Both = flat plus distance beyond free km.',
      'Delivery radius limits how far a branch will deliver.',
    ],
  },
  drivers: {
    title: 'Driver dispatch',
    summary: 'Control when couriers are assigned and which delivery drivers can accept food trips.',
    bullets: [
      'Drivers must be approved delivery drivers with “Accept food delivery” enabled in the driver app.',
      'Leave vehicle types empty to allow any delivery vehicle in the store zone.',
      'Platform and driver delivery-fee shares should total 100%.',
    ],
  },
  orders: {
    title: 'Order rules',
    summary: 'Automatic order behaviour and store notifications.',
    bullets: [
      'Auto-cancel applies to orders the restaurant has not accepted in time.',
      'OTP can be required when handing off to the customer.',
    ],
  },
  finance: {
    title: 'Commissions & fees',
    summary: 'Platform earnings from stores, customers, and order-level fees.',
    bullets: [
      'Store commission is taken from the restaurant’s order value.',
      'Convenience fee is an optional checkout extra.',
      'Cancellation timers and stage fees are set in Cancellation Policies.',
    ],
  },
  approval: {
    title: 'Approvals',
    summary: 'Skip manual review for new store owners or branches when you trust onboarding.',
  },
  payout: {
    title: 'Store payouts',
    summary: 'How and when restaurants receive their earnings.',
    bullets: [
      'Manual schedule means an admin triggers payouts from the Payouts screen.',
    ],
  },
};

function cleanupModalArtifacts() {
  document.body.classList.remove('modal-open');
  document.body.style.removeProperty('overflow');
  document.body.style.removeProperty('padding-right');
  document.querySelectorAll('.modal-backdrop').forEach((el) => el.remove());
}

export default {
  props: {
    tab: {
      type: String,
      default: 'general',
    },
  },
  setup(props) {
    const showHelp = ref(false);
    const content = computed(() => helpByTab[props.tab] || helpByTab.general);

    const openHelp = () => {
      showHelp.value = true;
    };

    const closeHelp = () => {
      showHelp.value = false;
      cleanupModalArtifacts();
    };

    onUnmounted(cleanupModalArtifacts);

    return { showHelp, content, openHelp, closeHelp };
  },
};
</script>

<template>
  <div v-if="content.summary" class="settings-help mb-4">
    <div class="alert alert-info border-0 py-3 mb-0">
      <div class="d-flex align-items-start gap-3">
        <div class="settings-help-icon flex-shrink-0">
          <i class="ri-information-line"></i>
        </div>
        <div class="flex-grow-1">
          <div class="fw-semibold">{{ content.summary }}</div>
          <ul v-if="content.bullets?.length" class="mb-0 mt-2 ps-3 small text-muted">
            <li v-for="(bullet, index) in content.bullets" :key="index">{{ bullet }}</li>
          </ul>
          <button type="button" class="btn btn-link text-primary small fw-semibold p-0 mt-2" @click="openHelp">
            Learn more
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="showHelp"
      class="modal fade show d-block"
      tabindex="-1"
      style="background: rgba(0, 0, 0, 0.45); z-index: 1060;"
      @click.self="closeHelp"
    >
      <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ content.title }}</h5>
            <button type="button" class="btn-close" aria-label="Close" @click="closeHelp"></button>
          </div>
          <div class="modal-body">
            <p class="text-muted">{{ content.summary }}</p>
            <ul v-if="content.bullets?.length" class="text-muted">
              <li v-for="(bullet, index) in content.bullets" :key="index" class="mb-2">{{ bullet }}</li>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.settings-help-icon {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  background: rgba(var(--vz-info-rgb, 41, 156, 219), 0.15);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.25rem;
  color: var(--vz-info, #299cdb);
}
</style>
