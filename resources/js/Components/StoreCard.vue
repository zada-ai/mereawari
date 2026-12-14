<script>
import { Link } from '@inertiajs/vue3';

export default {
  components: { Link },
  props: {
    store: {
      type: Object,
      required: true,
    },
    href: {
      type: String,
      required: true,
    },
    placeholderIcon: {
      type: String,
      default: 'ri-store-2-line',
    },
  },
  computed: {
    subtitle() {
      if (this.store.cuisines?.length) {
        return this.store.cuisines.map((c) => c.name).join(' · ');
      }

      return this.store.subtitle || null;
    },
  },
};
</script>

<template>
  <Link :href="href" class="storefront-store-card">
    <div class="storefront-store-card__banner-wrap">
      <img
        v-if="store.banner_url"
        :src="store.banner_url"
        :alt="store.name"
        class="storefront-store-card__banner"
      />
      <div v-else class="storefront-store-card__banner storefront-store-card__banner--placeholder">
        <i :class="placeholderIcon"></i>
      </div>
      <div class="storefront-store-card__overlay"></div>
      <span v-if="store.has_active_offers" class="storefront-store-card__offer">
        <i class="ri-price-tag-3-fill"></i> Offer
      </span>
      <span v-if="store.is_open_now === false" class="storefront-store-card__closed">Closed</span>
      <img
        v-if="store.logo_url"
        :src="store.logo_url"
        :alt="store.name"
        class="storefront-store-card__logo"
      />
    </div>
    <div class="storefront-store-card__body">
      <h3 class="storefront-store-card__name">{{ store.name }}</h3>
      <p v-if="subtitle" class="storefront-store-card__subtitle">{{ subtitle }}</p>
      <div class="storefront-store-card__meta">
        <span class="storefront-chip storefront-chip--rating">
          <i class="ri-star-fill"></i>{{ Number(store.rating || 0).toFixed(1) }}
        </span>
        <span v-if="store.estimated_delivery_mins" class="storefront-chip storefront-chip--time">
          <i class="ri-time-line"></i>{{ store.estimated_delivery_mins }} min
        </span>
        <span v-if="store.distance_km != null" class="storefront-chip storefront-chip--distance">
          <i class="ri-map-pin-line"></i>{{ store.distance_km }} km
        </span>
      </div>
    </div>
  </Link>
</template>

<style scoped>
.storefront-store-card {
  display: block;
  text-decoration: none;
  color: var(--storefront-text, #1a1a2e);
  background: var(--storefront-surface, #fff);
  border-radius: var(--storefront-radius-lg, 20px);
  overflow: hidden;
  box-shadow: var(--storefront-shadow-sm);
  border: 1px solid var(--storefront-border, rgba(15, 23, 42, 0.08));
  transition: transform 0.2s ease, box-shadow 0.2s ease;
  height: 100%;
}

.storefront-store-card:hover {
  transform: translateY(-4px);
  box-shadow: var(--storefront-shadow-md);
  color: var(--storefront-text, #1a1a2e);
}

.storefront-store-card__banner-wrap {
  position: relative;
  height: 160px;
  overflow: hidden;
}

.storefront-store-card__banner {
  width: 100%;
  height: 100%;
  object-fit: cover;
  transition: transform 0.3s ease;
}

.storefront-store-card:hover .storefront-store-card__banner {
  transform: scale(1.04);
}

.storefront-store-card__banner--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--storefront-primary-soft, rgba(59, 75, 122, 0.08));
  color: var(--storefront-primary, #3b4b7a);
  font-size: 2.5rem;
}

.storefront-store-card__overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(to top, rgba(0, 0, 0, 0.35) 0%, transparent 50%);
  pointer-events: none;
}

.storefront-store-card__offer {
  position: absolute;
  top: 12px;
  left: 12px;
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.3rem 0.65rem;
  background: var(--storefront-primary, #3b4b7a);
  color: #fff;
  font-size: 0.7rem;
  font-weight: 700;
  border-radius: var(--storefront-radius-pill);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.storefront-store-card__closed {
  position: absolute;
  top: 12px;
  right: 12px;
  padding: 0.3rem 0.65rem;
  background: rgba(15, 23, 42, 0.75);
  color: #fff;
  font-size: 0.7rem;
  font-weight: 700;
  border-radius: var(--storefront-radius-pill);
  text-transform: uppercase;
  letter-spacing: 0.04em;
}

.storefront-store-card__logo {
  position: absolute;
  bottom: -24px;
  left: 16px;
  width: 56px;
  height: 56px;
  border-radius: 14px;
  object-fit: cover;
  border: 3px solid #fff;
  box-shadow: var(--storefront-shadow-sm);
  background: #fff;
}

.storefront-store-card__body {
  padding: 2rem 1.25rem 1.25rem;
}

.storefront-store-card__name {
  font-size: 1rem;
  font-weight: 700;
  margin: 0 0 0.25rem;
  letter-spacing: -0.01em;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.storefront-store-card__subtitle {
  font-size: 0.8rem;
  color: var(--storefront-text-muted, #6b7280);
  margin: 0 0 0.75rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.storefront-store-card__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}

.storefront-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.2rem 0.55rem;
  border-radius: var(--storefront-radius-pill);
  background: var(--storefront-bg, #f8f9fc);
  color: var(--storefront-text-muted, #6b7280);
  font-size: 0.75rem;
  font-weight: 600;
}

.storefront-chip--rating {
  background: var(--storefront-primary-soft, rgba(59, 75, 122, 0.1));
  color: var(--storefront-primary, #3b4b7a);
}
</style>
