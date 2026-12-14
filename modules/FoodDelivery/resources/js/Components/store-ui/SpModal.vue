<script setup>
import { computed, onMounted, onUnmounted, watch } from 'vue';
import SpIconButton from './SpIconButton.vue';

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  title: { type: String, default: '' },
  size: { type: String, default: 'md' },
});

const emit = defineEmits(['update:modelValue']);

const close = () => emit('update:modelValue', false);

const isPortalDark = computed(
  () => typeof document !== 'undefined'
    && Boolean(document.querySelector('.fd-store-portal--dark')),
);

const onKeydown = (e) => {
  if (e.key === 'Escape' && props.modelValue) {
    close();
  }
};

onMounted(() => document.addEventListener('keydown', onKeydown));
onUnmounted(() => {
  document.removeEventListener('keydown', onKeydown);
  document.body.style.overflow = '';
});

watch(
  () => props.modelValue,
  (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
  },
);
</script>

<template>
  <Teleport to="body">
    <div
      v-if="modelValue"
      class="sp-modal-backdrop"
      :class="{ 'sp-modal-backdrop--dark': isPortalDark }"
      role="dialog"
      aria-modal="true"
      :aria-label="title || 'Dialog'"
      @click.self="close"
    >
      <div
        class="sp-modal"
        :class="[`sp-modal--${size}`, { 'sp-modal--dark': isPortalDark }]"
        @click.stop
      >
        <div v-if="title || $slots.header" class="sp-modal__header">
          <slot name="header">
            <h2 class="sp-modal__title">{{ title }}</h2>
          </slot>
          <SpIconButton label="Close" @click="close">
            <i class="ri-close-line" />
          </SpIconButton>
        </div>
        <div class="sp-modal__body">
          <slot />
        </div>
        <div v-if="$slots.footer" class="sp-modal__footer">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>

<!--
  Self-contained modal styles (unscoped): Teleport mounts on body, and
  --sp-* tokens used to live only under .fd-store-portal, which made the
  dialog transparent when those vars were missing.
-->
<style>
.sp-modal-backdrop {
  position: fixed !important;
  inset: 0 !important;
  background: rgba(15, 23, 42, 0.55) !important;
  z-index: 11050 !important;
  display: flex !important;
  align-items: flex-start !important;
  justify-content: center !important;
  padding: 16px !important;
  padding-top: max(24px, 5vh) !important;
  overflow-y: auto !important;
  box-sizing: border-box !important;
}

.sp-modal-backdrop--dark {
  background: rgba(0, 0, 0, 0.7) !important;
}

.sp-modal {
  background: #ffffff !important;
  color: #0f172a !important;
  border-radius: 16px !important;
  box-shadow: 0 20px 50px rgba(15, 23, 42, 0.18) !important;
  width: 100% !important;
  max-height: min(90vh, 900px) !important;
  overflow: hidden !important;
  display: flex !important;
  flex-direction: column !important;
  margin: auto 0 !important;
  box-sizing: border-box !important;
}

.sp-modal--sm { max-width: 400px !important; }
.sp-modal--md { max-width: 560px !important; }
.sp-modal--lg { max-width: 720px !important; }
.sp-modal--full { max-width: 95vw !important; }

.sp-modal__header {
  padding: 20px 24px !important;
  border-bottom: 1px solid rgba(15, 23, 42, 0.08) !important;
  display: flex !important;
  align-items: center !important;
  justify-content: space-between !important;
  gap: 16px !important;
  background: #ffffff !important;
  flex-shrink: 0 !important;
}

.sp-modal__title {
  font-size: 1.125rem !important;
  font-weight: 600 !important;
  margin: 0 !important;
  color: #0f172a !important;
}

.sp-modal__body {
  padding: 24px !important;
  overflow-y: auto !important;
  flex: 1 1 auto !important;
  background: #ffffff !important;
  min-height: 0 !important;
}

.sp-modal__footer {
  padding: 16px 24px !important;
  border-top: 1px solid rgba(15, 23, 42, 0.08) !important;
  display: flex !important;
  justify-content: flex-end !important;
  gap: 12px !important;
  background: #ffffff !important;
  flex-shrink: 0 !important;
}

.sp-modal--dark,
.sp-modal--dark .sp-modal__header,
.sp-modal--dark .sp-modal__body,
.sp-modal--dark .sp-modal__footer {
  background: #1e293b !important;
  color: #f8fafc !important;
}

.sp-modal--dark .sp-modal__title {
  color: #f8fafc !important;
}

.sp-modal--dark .sp-modal__header,
.sp-modal--dark .sp-modal__footer {
  border-color: rgba(255, 255, 255, 0.1) !important;
}
</style>
