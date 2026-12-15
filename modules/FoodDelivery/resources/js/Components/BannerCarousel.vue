<script>
export default {
  props: {
    banners: {
      type: Array,
      default: () => [],
    },
  },
  emits: ['filterByCuisine', 'applyPromo'],
  data() {
    return {
      activeIndex: 0,
      timer: null,
    };
  },
  mounted() {
    if (this.banners.length > 1) {
      this.timer = setInterval(() => {
        this.activeIndex = (this.activeIndex + 1) % this.banners.length;
      }, 5000);
    }
  },
  beforeUnmount() {
    clearInterval(this.timer);
  },
  methods: {
    goTo(index) {
      this.activeIndex = index;
    },
    prev() {
      this.activeIndex = (this.activeIndex - 1 + this.banners.length) % this.banners.length;
    },
    next() {
      this.activeIndex = (this.activeIndex + 1) % this.banners.length;
    },
    handleBannerTap(banner) {
      if (!banner.link_type || banner.link_type === 'none') return;

      if (banner.link_type === 'restaurant' && banner.link_target) {
        window.location.href = `/food-delivery/open-restaurant/${banner.link_target}`;
      } else if (banner.link_type === 'cuisine' && banner.link_target) {
        window.location.href = `/food-delivery/restaurants?cuisine_id=${banner.link_target}`;
      } else if (banner.link_type === 'promo_code' && banner.link_target) {
        this.$emit('applyPromo', banner.link_target);
        window.location.href = `/food-delivery/cart?promo=${encodeURIComponent(banner.link_target)}`;
      }
    },
    isTappable(banner) {
      return banner.link_type && banner.link_type !== 'none' && banner.link_target;
    },
  },
};
</script>

<template>
  <div v-if="banners.length" class="food-banner-carousel">
    <div class="food-banner-carousel__track" :style="{ transform: `translateX(-${activeIndex * 100}%)` }">
      <div
        v-for="banner in banners"
        :key="banner.id"
        class="food-banner-carousel__slide"
        :class="{ 'has-image': banner.image_url, 'is-tappable': isTappable(banner) }"
        :style="banner.image_url ? { backgroundImage: `url(${banner.image_url})` } : {}"
        :role="isTappable(banner) ? 'button' : undefined"
        :tabindex="isTappable(banner) ? 0 : undefined"
        :aria-label="isTappable(banner) ? `Open ${banner.title}` : undefined"
        @click="handleBannerTap(banner)"
        @keydown.enter="handleBannerTap(banner)"
      >
        <div class="food-banner-carousel__content">
          <h2 class="food-banner-carousel__title">{{ banner.title }}</h2>
          <!-- promo badge -->
          <span
            v-if="banner.link_type === 'promo_code' && banner.link_target"
            class="food-banner-carousel__promo-badge"
          >
            {{ banner.link_target }}
          </span>
        </div>
      </div>
    </div>

    <template v-if="banners.length > 1">
      <button type="button" class="food-banner-carousel__nav food-banner-carousel__nav--prev" aria-label="Previous" @click="prev">
        <i class="ri-arrow-left-s-line"></i>
      </button>
      <button type="button" class="food-banner-carousel__nav food-banner-carousel__nav--next" aria-label="Next" @click="next">
        <i class="ri-arrow-right-s-line"></i>
      </button>
      <div class="food-banner-carousel__dots">
        <button
          v-for="(banner, index) in banners"
          :key="banner.id"
          type="button"
          class="food-banner-carousel__dot"
          :class="{ 'is-active': index === activeIndex }"
          :aria-label="`Go to slide ${index + 1}`"
          @click="goTo(index)"
        ></button>
      </div>
    </template>
  </div>
</template>

<style scoped>
.food-banner-carousel {
  position: relative;
  border-radius: var(--fd-radius-lg, 20px);
  overflow: hidden;
  box-shadow: var(--fd-shadow-md);
}

.food-banner-carousel__track {
  display: flex;
  transition: transform 0.45s cubic-bezier(0.4, 0, 0.2, 1);
}

.food-banner-carousel__slide {
  min-width: 100%;
  min-height: 200px;
  background: linear-gradient(135deg, #e23744 0%, #ff7a1a 60%, #ffb347 100%);
  background-size: cover;
  background-position: center;
  position: relative;
}

.food-banner-carousel__slide.has-image::before {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(90deg, rgba(0, 0, 0, 0.55) 0%, rgba(0, 0, 0, 0.15) 60%, transparent 100%);
}

.food-banner-carousel__content {
  position: relative;
  z-index: 1;
  padding: 2.5rem 2rem;
  min-height: 200px;
  display: flex;
  align-items: flex-end;
}

.food-banner-carousel__title {
  font-size: 1.5rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  margin: 0;
  color: #fff;
  text-shadow: 0 2px 8px rgba(0, 0, 0, 0.25);
  max-width: 480px;
}

.food-banner-carousel__nav {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  width: 36px;
  height: 36px;
  border-radius: 50%;
  border: none;
  background: rgba(255, 255, 255, 0.9);
  color: var(--fd-text, #1a1a2e);
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  font-size: 1.25rem;
  box-shadow: var(--fd-shadow-sm);
  transition: background 0.15s ease;
  z-index: 2;
}

.food-banner-carousel__nav:hover {
  background: #fff;
}

.food-banner-carousel__nav--prev {
  left: 12px;
}

.food-banner-carousel__nav--next {
  right: 12px;
}

.food-banner-carousel__dots {
  position: absolute;
  bottom: 14px;
  left: 0;
  right: 0;
  display: flex;
  justify-content: center;
  gap: 6px;
  z-index: 2;
}

.food-banner-carousel__dot {
  width: 8px;
  height: 8px;
  border-radius: var(--fd-radius-pill);
  border: 0;
  background: rgba(255, 255, 255, 0.45);
  cursor: pointer;
  padding: 0;
  transition: width 0.2s ease, background 0.2s ease;
}

.food-banner-carousel__dot.is-active {
  background: #fff;
  width: 22px;
}

.food-banner-carousel__slide.is-tappable {
  cursor: pointer;
}

.food-banner-carousel__slide.is-tappable:hover .food-banner-carousel__content {
  transform: translateY(-2px);
}

.food-banner-carousel__content {
  transition: transform 0.2s ease;
}

.food-banner-carousel__promo-badge {
  display: inline-block;
  margin-top: 10px;
  padding: 4px 12px;
  background: rgba(255, 255, 255, 0.92);
  color: #e23744;
  font-size: 0.82rem;
  font-weight: 800;
  letter-spacing: 0.06em;
  border-radius: 999px;
  text-transform: uppercase;
}
</style>
