<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
  // [{ url, alt }]
  screens: { type: Array, default: () => [] },
  // Shown when there are no screens: an icon class and a label.
  fallbackIcon: { type: String, default: 'ri-smartphone-line' },
  fallbackLabel: { type: String, default: '' },
  // Milliseconds per screen; 0 keeps the first screen.
  interval: { type: Number, default: 0 },
  // false: the images already include a device, so they are shown as they are.
  framed: { type: Boolean, default: true },
});

const current = ref(0);
let timer = null;

const stop = () => {
  if (timer) clearInterval(timer);
  timer = null;
};

const start = () => {
  stop();
  current.value = 0;

  if (props.interval > 0 && props.screens.length > 1) {
    timer = setInterval(() => {
      current.value = (current.value + 1) % props.screens.length;
    }, props.interval);
  }
};

onMounted(start);
onBeforeUnmount(stop);
watch(() => props.screens, start);
</script>

<template>
  <div class="phone-mockup" :class="{ 'phone-mockup--bare': !framed }">
    <div class="phone-mockup__glow"></div>

    <div v-if="!framed && screens.length" class="phone-mockup__bare">
      <Transition name="phone-fade" mode="out-in">
        <img :key="current" :src="screens[current]?.url" :alt="screens[current]?.alt || ''" class="phone-mockup__bare-img" />
      </Transition>
    </div>

    <div v-else class="phone-mockup__frame">
      <span class="phone-mockup__notch"></span>
      <div class="phone-mockup__screen">
        <template v-if="screens.length">
          <img
            v-for="(screen, index) in screens"
            :key="screen.url"
            :src="screen.url"
            :alt="screen.alt || ''"
            class="phone-mockup__img"
            :class="{ 'is-active': index === current }"
            loading="lazy"
          />
        </template>
        <div v-else class="phone-mockup__fallback" aria-hidden="true">
          <!-- A stylised app screen shown until a real screenshot is uploaded. -->
          <div class="skel-bar"><span class="skel-dot"><i :class="fallbackIcon"></i></span><span class="skel-line skel-line--title"></span></div>
          <div class="skel-search"><span class="skel-line"></span></div>
          <div class="skel-hero"><i :class="fallbackIcon"></i><span v-if="fallbackLabel">{{ fallbackLabel }}</span></div>
          <div class="skel-grid"><span></span><span></span><span></span><span></span></div>
          <div class="skel-row"><span class="skel-thumb"></span><span class="skel-lines"><span class="skel-line"></span><span class="skel-line skel-line--short"></span></span></div>
          <div class="skel-row"><span class="skel-thumb"></span><span class="skel-lines"><span class="skel-line"></span><span class="skel-line skel-line--short"></span></span></div>
        </div>
      </div>
    </div>

    <div v-if="screens.length > 1 && interval > 0" class="phone-mockup__dots">
      <button
        v-for="(screen, index) in screens"
        :key="index"
        type="button"
        class="phone-mockup__dot"
        :class="{ 'is-active': index === current }"
        :aria-label="`Screen ${index + 1}`"
        @click="current = index"
      ></button>
    </div>
  </div>
</template>

<style scoped>
.phone-mockup__bare {
  position: relative;
  aspect-ratio: 9 / 19;
}

.phone-mockup__bare-img {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: contain;
  filter: drop-shadow(0 28px 40px rgba(0, 0, 0, 0.35));
}

.phone-fade-enter-active,
.phone-fade-leave-active {
  transition: opacity 0.35s ease, transform 0.35s ease;
}

.phone-fade-enter-from {
  opacity: 0;
  transform: translateY(10px);
}

.phone-fade-leave-to {
  opacity: 0;
  transform: translateY(-10px);
}

.phone-mockup {
  position: relative;
  display: inline-block;
  width: min(100%, 290px);
}

.phone-mockup__glow {
  position: absolute;
  inset: 12% -18%;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgba(255, 255, 255, 0.22), transparent);
  filter: blur(20px);
  pointer-events: none;
}

.phone-mockup__frame {
  position: relative;
  aspect-ratio: 9 / 19;
  padding: 9px;
  border-radius: 38px;
  background: #0b0b16;
  box-shadow: 0 30px 60px rgba(0, 0, 0, 0.35), inset 0 0 0 2px rgba(255, 255, 255, 0.14);
}

.phone-mockup__notch {
  position: absolute;
  top: 14px;
  left: 50%;
  z-index: 2;
  width: 84px;
  height: 20px;
  transform: translateX(-50%);
  border-radius: 12px;
  background: #0b0b16;
}

.phone-mockup__screen {
  position: relative;
  width: 100%;
  height: 100%;
  overflow: hidden;
  border-radius: 30px;
  background: #fff;
}

.phone-mockup__img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: top;
  opacity: 0;
  transition: opacity 0.6s ease;
}

.phone-mockup__img.is-active {
  opacity: 1;
}

.phone-mockup__fallback {
  width: 100%;
  height: 100%;
  display: flex;
  flex-direction: column;
  gap: 12px;
  padding: 42px 14px 16px;
  color: #fff;
  background: linear-gradient(170deg, var(--lp-primary, #0d9488), var(--lp-primary-deep, #064e47));
}

.skel-bar {
  display: flex;
  align-items: center;
  gap: 10px;
}

.skel-dot {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 30px;
  height: 30px;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.2);
  font-size: 1rem;
}

.skel-line {
  display: block;
  height: 8px;
  border-radius: 6px;
  background: rgba(255, 255, 255, 0.28);
}

.skel-line--title {
  width: 42%;
  height: 10px;
}

.skel-line--short {
  width: 60%;
  margin-top: 6px;
}

.skel-search {
  padding: 11px 14px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.14);
}

.skel-search .skel-line {
  width: 55%;
}

.skel-hero {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 24%;
  border-radius: 18px;
  background: rgba(255, 255, 255, 0.16);
  font-weight: 700;
  font-size: 0.85rem;
  text-align: center;
}

.skel-hero i {
  font-size: 2.4rem;
}

.skel-grid {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 8px;
}

.skel-grid span {
  aspect-ratio: 1;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.16);
}

.skel-row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.12);
}

.skel-thumb {
  flex-shrink: 0;
  width: 42px;
  height: 42px;
  border-radius: 12px;
  background: rgba(255, 255, 255, 0.22);
}

.skel-lines {
  flex: 1;
}

.phone-mockup__dots {
  display: flex;
  justify-content: center;
  gap: 8px;
  margin-top: 18px;
}

.phone-mockup__dot {
  width: 8px;
  height: 8px;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: rgba(255, 255, 255, 0.35);
  cursor: pointer;
  transition: width 0.2s ease, background 0.2s ease;
}

.phone-mockup__dot.is-active {
  width: 22px;
  border-radius: 6px;
  background: #fff;
}
</style>
