<script>
import { onUnmounted, ref } from 'vue';
import { codSettlementHelpContent } from './codSettlementHelpContent.js';

function cleanupModalArtifacts() {
  document.body.classList.remove('modal-open');
  document.body.style.removeProperty('overflow');
  document.body.style.removeProperty('padding-right');
  document.querySelectorAll('.modal-backdrop').forEach((el) => el.remove());
}

export default {
  setup() {
    const showHelp = ref(false);
    const content = codSettlementHelpContent;

    const openHelp = () => {
      showHelp.value = true;
    };

    const closeHelp = () => {
      showHelp.value = false;
      cleanupModalArtifacts();
    };

    onUnmounted(() => {
      cleanupModalArtifacts();
    });

    return { showHelp, content, openHelp, closeHelp };
  },
};
</script>

<template>
  <div class="mb-3">
    <div class="alert alert-info py-3 mb-0">
      <div class="d-flex align-items-start gap-2">
        <i class="ri-information-line fs-18 mt-1 flex-shrink-0"></i>
        <div class="flex-grow-1">
          <div class="fw-semibold mb-1">How COD cash settlement works</div>
          <div class="small text-body">{{ content.summary }}</div>
          <ul class="mb-0 mt-2 ps-3 small">
            <li v-for="(bullet, index) in content.bullets" :key="index">{{ bullet }}</li>
          </ul>
          <button
            type="button"
            class="btn btn-link text-success small fw-semibold p-0 mt-2"
            @click="openHelp"
          >
            Full how-it-works guide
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
      <div class="modal-dialog modal-dialog-scrollable modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ content.title }}</h5>
            <button type="button" class="btn-close" aria-label="Close" @click="closeHelp"></button>
          </div>
          <div class="modal-body">
            <div
              v-for="(step, index) in content.steps"
              :key="index"
              class="mb-3 pb-3"
              :class="{ 'border-bottom': index < content.steps.length - 1 }"
            >
              <div class="fw-semibold mb-1">{{ step.heading }}</div>
              <p class="text-muted mb-0 small" style="line-height: 1.5;">{{ step.body }}</p>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-soft-secondary" @click="closeHelp">Close</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
