<script>
import { usePharmacyOrderRating } from '../composables/usePharmacyOrderRating.js';

export default {
  name: 'PharmacyOrderRatingForm',
  props: {
    orderId: { type: String, required: true },
  },
  emits: ['submitted', 'skipped'],
  setup() {
    const { fetchRatingForm, submitRating, skipRating } = usePharmacyOrderRating();
    return { fetchRatingForm, submitRating, skipRating };
  },
  data() {
    return {
      loading: true,
      submitting: false,
      skipping: false,
      error: '',
      form: null,
      storeRating: 0,
      storeComment: '',
      driverRating: 0,
      driverComment: '',
      itemRatings: {},
      itemComments: {},
    };
  },
  computed: {
    hasDriver() {
      return Boolean(this.form?.driver?.id);
    },
    isReadOnly() {
      return Boolean(this.form?.user_rated);
    },
  },
  async mounted() {
    await this.loadForm();
  },
  methods: {
    async loadForm() {
      this.loading = true;
      this.error = '';
      try {
        this.form = await this.fetchRatingForm(this.orderId);
        this.hydrateFromExisting();
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to load rating form.';
      } finally {
        this.loading = false;
      }
    },
    hydrateFromExisting() {
      if (!this.form) return;

      const existing = this.form.existing_review;
      if (existing && !existing.skipped) {
        this.storeRating = existing.store_rating || 0;
        this.storeComment = existing.store_comment || '';
        (existing.items || []).forEach((item) => {
          this.itemRatings[item.order_item_id] = item.rating || 0;
          this.itemComments[item.order_item_id] = item.comment || '';
        });
      }

      (this.form.items || []).forEach((item) => {
        if (!this.itemRatings[item.order_item_id]) {
          this.itemRatings[item.order_item_id] = 0;
        }
        if (!this.itemComments[item.order_item_id]) {
          this.itemComments[item.order_item_id] = '';
        }
      });
    },
    setStoreRating(value) {
      if (this.isReadOnly) return;
      this.storeRating = value;
    },
    setDriverRating(value) {
      if (this.isReadOnly) return;
      this.driverRating = value;
    },
    setItemRating(orderItemId, value) {
      if (this.isReadOnly) return;
      this.itemRatings[orderItemId] = value;
    },
    buildPayload() {
      const items = (this.form?.items || [])
        .map((item) => ({
          order_item_id: Number(item.order_item_id),
          rating: this.itemRatings[item.order_item_id] || null,
          comment: (this.itemComments[item.order_item_id] || '').trim() || null,
        }))
        .filter((item) => item.rating);

      const payload = {
        skip: false,
        store_rating: this.storeRating || null,
        store_comment: (this.storeComment || '').trim() || null,
        driver_rating: this.driverRating || null,
        driver_comment: (this.driverComment || '').trim() || null,
        items,
      };

      if (!payload.store_rating) {
        delete payload.store_rating;
        delete payload.store_comment;
      }
      if (!payload.driver_rating) {
        delete payload.driver_rating;
        delete payload.driver_comment;
      }
      if (!items.length) {
        delete payload.items;
      }

      return payload;
    },
    async onSubmit() {
      if (this.isReadOnly) return;
      this.submitting = true;
      this.error = '';
      try {
        const result = await this.submitRating(this.orderId, this.buildPayload());
        this.form = result?.rating_form || this.form;
        this.$emit('submitted', result?.order || null);
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to submit rating.';
      } finally {
        this.submitting = false;
      }
    },
    async onSkip() {
      if (this.isReadOnly) return;
      this.skipping = true;
      this.error = '';
      try {
        const result = await this.skipRating(this.orderId);
        this.form = result?.rating_form || this.form;
        this.$emit('skipped', result?.order || null);
      } catch (e) {
        this.error = e.response?.data?.message || 'Unable to skip rating.';
      } finally {
        this.skipping = false;
      }
    },
  },
};
</script>

<template>
  <section class="ph-rating">
    <div v-if="loading" class="ph-rating__loading">
      <div class="spinner-border text-primary" role="status"></div>
      <p class="text-muted mt-2 mb-0">Loading rating form…</p>
    </div>

    <template v-else-if="form">
      <div v-if="error" class="alert alert-danger rounded-3 border-0 shadow-sm mb-3">{{ error }}</div>

      <div class="ph-rating__intro">
        <h2 class="ph-rating__title">Rate your order</h2>
        <p class="ph-rating__subtitle">All sections are optional — share feedback only where you want.</p>
      </div>

      <!-- Store -->
      <div class="ph-cart-summary ph-rating__section">
        <div class="ph-rating__section-title"><i class="ri-capsule-line"></i> Store</div>
        <div class="ph-rating__entity">
          <img
            v-if="form.store?.logo_url"
            :src="form.store.logo_url"
            :alt="form.store?.name"
            class="ph-rating__avatar"
          />
          <div v-else class="ph-rating__avatar ph-rating__avatar--empty">
            <i class="ri-capsule-line"></i>
          </div>
          <div>
            <div class="ph-rating__name">{{ form.store?.name }}</div>
            <div class="ph-rating__stars">
              <button
                v-for="star in 5"
                :key="`store-${star}`"
                type="button"
                class="ph-rating__star"
                :class="{ 'is-active': star <= storeRating }"
                :disabled="isReadOnly"
                @click="setStoreRating(star)"
              >
                <i :class="star <= storeRating ? 'ri-star-fill' : 'ri-star-line'"></i>
              </button>
            </div>
          </div>
        </div>
        <textarea
          v-model="storeComment"
          class="ph-rating__comment"
          rows="2"
          placeholder="Optional comment about the store"
          :disabled="isReadOnly"
        ></textarea>
      </div>

      <!-- Driver -->
      <div v-if="hasDriver" class="ph-cart-summary ph-rating__section mt-3">
        <div class="ph-rating__section-title"><i class="ri-e-bike-line"></i> Delivery partner</div>
        <div class="ph-rating__entity">
          <img
            v-if="form.driver?.image"
            :src="form.driver.image"
            :alt="form.driver?.name"
            class="ph-rating__avatar ph-rating__avatar--round"
          />
          <div v-else class="ph-rating__avatar ph-rating__avatar--round ph-rating__avatar--empty">
            <i class="ri-user-3-line"></i>
          </div>
          <div>
            <div class="ph-rating__name">{{ form.driver?.name }}</div>
            <div class="ph-rating__stars">
              <button
                v-for="star in 5"
                :key="`driver-${star}`"
                type="button"
                class="ph-rating__star"
                :class="{ 'is-active': star <= driverRating }"
                :disabled="isReadOnly"
                @click="setDriverRating(star)"
              >
                <i :class="star <= driverRating ? 'ri-star-fill' : 'ri-star-line'"></i>
              </button>
            </div>
          </div>
        </div>
        <textarea
          v-model="driverComment"
          class="ph-rating__comment"
          rows="2"
          placeholder="Optional comment about delivery"
          :disabled="isReadOnly"
        ></textarea>
      </div>

      <!-- Items -->
      <div class="ph-cart-summary ph-rating__section mt-3">
        <div class="ph-rating__section-title"><i class="ri-shopping-bag-3-line"></i> Your items</div>
        <div v-for="item in form.items" :key="item.order_item_id" class="ph-rating__item">
          <div class="ph-rating__item-head">
            <img
              v-if="item.image_url"
              :src="item.image_url"
              :alt="item.name"
              class="ph-rating__item-img"
            />
            <div>
              <div class="ph-rating__item-name">{{ item.name }}</div>
              <div class="ph-rating__item-meta">Qty × {{ item.quantity }}</div>
            </div>
          </div>
          <div class="ph-rating__stars">
            <button
              v-for="star in 5"
              :key="`${item.order_item_id}-${star}`"
              type="button"
              class="ph-rating__star"
              :class="{ 'is-active': star <= (itemRatings[item.order_item_id] || 0) }"
              :disabled="isReadOnly"
              @click="setItemRating(item.order_item_id, star)"
            >
              <i :class="star <= (itemRatings[item.order_item_id] || 0) ? 'ri-star-fill' : 'ri-star-line'"></i>
            </button>
          </div>
          <textarea
            v-model="itemComments[item.order_item_id]"
            class="ph-rating__comment"
            rows="2"
            placeholder="Optional comment for this item"
            :disabled="isReadOnly"
          ></textarea>
        </div>
      </div>

      <div v-if="!isReadOnly" class="ph-rating__actions">
        <button
          type="button"
          class="btn btn-outline-secondary flex-fill"
          :disabled="submitting || skipping"
          @click="onSkip"
        >
          <span v-if="skipping" class="spinner-border spinner-border-sm" role="status"></span>
          <template v-else>Skip for now</template>
        </button>
        <button
          type="button"
          class="btn btn-primary flex-fill"
          :disabled="submitting || skipping"
          @click="onSubmit"
        >
          <span v-if="submitting" class="spinner-border spinner-border-sm" role="status"></span>
          <template v-else>Submit feedback</template>
        </button>
      </div>

      <div v-else class="ph-rating__done">
        <i class="ri-checkbox-circle-fill"></i>
        <span>Thanks — your feedback has been recorded.</span>
      </div>
    </template>
  </section>
</template>

<style scoped>
.ph-rating__loading {
  text-align: center;
  padding: 2rem 0;
}

.ph-rating__intro {
  margin-bottom: 1rem;
}

.ph-rating__title {
  font-size: 1.25rem;
  font-weight: 700;
  margin: 0 0 0.25rem;
}

.ph-rating__subtitle {
  color: var(--ph-text-muted);
  margin: 0;
  font-size: 0.9rem;
}

.ph-rating__section-title {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-weight: 700;
  margin-bottom: 0.9rem;
}

.ph-rating__entity {
  display: flex;
  align-items: center;
  gap: 0.875rem;
  margin-bottom: 0.75rem;
}

.ph-rating__avatar {
  width: 52px;
  height: 52px;
  border-radius: var(--ph-radius-sm);
  object-fit: cover;
  background: var(--ph-bg);
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  color: var(--ph-primary);
}

.ph-rating__avatar--round {
  border-radius: 50%;
}

.ph-rating__avatar--empty {
  color: var(--ph-text-muted);
  font-size: 1.25rem;
}

.ph-rating__name {
  font-weight: 600;
  margin-bottom: 0.25rem;
}

.ph-rating__stars {
  display: flex;
  gap: 0.25rem;
}

.ph-rating__star {
  border: none;
  background: transparent;
  padding: 0;
  color: var(--ph-border);
  font-size: 1.35rem;
  line-height: 1;
  cursor: pointer;
}

.ph-rating__star.is-active {
  color: #f59e0b;
}

.ph-rating__star:disabled {
  cursor: default;
}

.ph-rating__comment {
  width: 100%;
  border: 1px solid var(--ph-border);
  border-radius: var(--ph-radius-sm);
  padding: 0.625rem 0.75rem;
  font-size: 0.9rem;
  resize: vertical;
}

.ph-rating__item {
  padding: 0.875rem 0;
  border-top: 1px solid var(--ph-border);
}

.ph-rating__item:first-of-type {
  border-top: none;
  padding-top: 0;
}

.ph-rating__item-head {
  display: flex;
  gap: 0.75rem;
  margin-bottom: 0.5rem;
}

.ph-rating__item-img {
  width: 44px;
  height: 44px;
  border-radius: var(--ph-radius-sm);
  object-fit: cover;
}

.ph-rating__item-name {
  font-weight: 600;
}

.ph-rating__item-meta {
  font-size: 0.8rem;
  color: var(--ph-text-muted);
}

.ph-rating__actions {
  display: flex;
  gap: 0.75rem;
  margin-top: 1.5rem;
}

.ph-rating__done {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-top: 1rem;
  padding: 0.875rem 1rem;
  border-radius: var(--ph-radius-sm);
  background: rgba(46, 125, 50, 0.08);
  color: var(--ph-primary-dark);
  font-weight: 500;
}

@media (max-width: 575px) {
  .ph-rating__actions {
    flex-direction: column-reverse;
  }
}
</style>
