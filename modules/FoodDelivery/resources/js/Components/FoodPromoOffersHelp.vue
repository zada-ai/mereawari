<script>
import { computed, onUnmounted, ref } from 'vue';
import { promoOffersHelpContent } from './promoOffersHelpContent.js';

function cleanupModalArtifacts() {
  document.body.classList.remove('modal-open');
  document.body.style.removeProperty('overflow');
  document.body.style.removeProperty('padding-right');
  document.querySelectorAll('.modal-backdrop').forEach((el) => el.remove());
}

export default {
  props: {
    context: {
      type: String,
      required: true,
      validator: (value) => Object.keys(promoOffersHelpContent).includes(value),
    },
  },
  setup(props) {
    const showHelp = ref(false);
    const content = computed(() => promoOffersHelpContent[props.context] || {});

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
  <div v-if="content.summary" class="mb-3">
    <div class="alert alert-info py-2 mb-0">
      <div class="d-flex align-items-start gap-2">
        <i class="ri-coupon-3-line fs-18 mt-1 flex-shrink-0"></i>
        <div class="flex-grow-1">
          <div class="fw-semibold">{{ content.summary }}</div>
          <ul v-if="content.bullets?.length" class="mb-0 mt-2 ps-3 small">
            <li v-for="(bullet, index) in content.bullets" :key="index">{{ bullet }}</li>
          </ul>
          <button
            type="button"
            class="btn btn-link text-success small fw-semibold p-0 mt-2"
            @click="openHelp"
          >
            How it works
          </button>
        </div>
      </div>
    </div>

    <!-- v-if required: theme sets .modal { display: block } so a hidden modal still blocks all clicks -->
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
            <ol class="mb-0 ps-3">
              <li
                v-for="(step, index) in content.steps || []"
                :key="index"
                class="text-muted mb-3"
              >
                <strong class="text-body">{{ step.heading }} — </strong>{{ step.body }}
              </li>
            </ol>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
