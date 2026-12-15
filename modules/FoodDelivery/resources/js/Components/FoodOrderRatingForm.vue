<script>
import { useFoodOrderRating } from '../composables/useFoodOrderRating.js';

export default {
  name: 'FoodOrderRatingForm',
  props: {
    orderId: { type: String, required: true },
  },
  emits: ['submitted', 'skipped'],
  setup() {
    const { fetchRatingForm, submitRating, skipRating } = useFoodOrderRating();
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
    variationLabel(item) {
      if (!item?.variations?.length) return '';
      return item.variations.map((v) => v.value || v.option || v).join(', ');
    },
  },
};
</script>

<template>
  <section class="fo-rating">
    <div v-if="loading" class="fo-rating__loading">
      <div class="spinner-border text-primary" role="status"></div>
      <p class="text-muted mt-2 mb-0">Loading rating form…</p>
    </div>

    <template v-else-if="form">
      <div v-if="error" class="fo-alert fo-alert--danger mb-3">
        <i class="ri-error-warning-fill"></i> {{ error }}
      </div>

      <div class="fo-rating__intro">
        <h2 class="fo-rating__title">Rate your order</h2>
        <p class="fo-rating__subtitle">All sections are optional — share feedback only where you want.</p>
      </div>

      <!-- Store -->
      <div class="fo-card fo-rating__section">
        <div class="fo-card__title"><i class="ri-store-2-line"></i> Restaurant</div>
        <div class="fo-rating__entity">
          <img
            v-if="form.store?.logo_url"
            :src="form.store.logo_url"
            :alt="form.store?.name"
            class="fo-rating__avatar"
          />
          <div v-else class="fo-rating__avatar fo-rating__avatar--empty">
            <i class="ri-store-2-line"></i>
          </div>
          <div>
            <div class="fo-rating__name">{{ form.store?.name }}</div>
            <div class="fo-rating__stars">
              <button
                v-for="star in 5"
                :key="`store-${star}`"
                type="button"
                class="fo-rating__star"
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
          class="fo-rating__comment"
          rows="2"
          placeholder="Optional comment about the restaurant"
          :disabled="isReadOnly"
        ></textarea>
      </div>

      <!-- Driver -->
      <div v-if="hasDriver" class="fo-card fo-rating__section mt-3">
        <div class="fo-card__title"><i class="ri-user-star-line"></i> Delivery partner</div>
        <div class="fo-rating__entity">
          <img
            v-if="form.driver?.image"
            :src="form.driver.image"
            :alt="form.driver?.name"
            class="fo-rating__avatar fo-rating__avatar--round"
          />
          <div v-else class="fo-rating__avatar fo-rating__avatar--round fo-rating__avatar--empty">
            <i class="ri-user-line"></i>
          </div>
          <div>
            <div class="fo-rating__name">{{ form.driver?.name }}</div>
            <div class="fo-rating__stars">
              <button
                v-for="star in 5"
                :key="`driver-${star}`"
                type="button"
                class="fo-rating__star"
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
          class="fo-rating__comment"
          rows="2"
          placeholder="Optional comment about delivery"
          :disabled="isReadOnly"
        ></textarea>
      </div>

      <!-- Items -->
      <div class="fo-card fo-rating__section mt-3">
        <div class="fo-card__title"><i class="ri-restaurant-line"></i> Your dishes</div>
        <div v-for="item in form.items" :key="item.order_item_id" class="fo-rating__item">
          <div class="fo-rating__item-head">
            <img
              v-if="item.image_url"
              :src="item.image_url"
              :alt="item.name"
              class="fo-rating__item-img"
            />
            <div>
              <div class="fo-rating__item-name">{{ item.name }}</div>
              <div v-if="variationLabel(item)" class="fo-rating__item-meta">{{ variationLabel(item) }}</div>
              <div class="fo-rating__item-meta">Qty × {{ item.quantity }}</div>
            </div>
          </div>
          <div class="fo-rating__stars">
            <button
              v-for="star in 5"
              :key="`${item.order_item_id}-${star}`"
              type="button"
              class="fo-rating__star"
              :class="{ 'is-active': star <= (itemRatings[item.order_item_id] || 0) }"
              :disabled="isReadOnly"
              @click="setItemRating(item.order_item_id, star)"
            >
              <i :class="star <= (itemRatings[item.order_item_id] || 0) ? 'ri-star-fill' : 'ri-star-line'"></i>
            </button>
          </div>
          <textarea
            v-model="itemComments[item.order_item_id]"
            class="fo-rating__comment"
            rows="2"
            placeholder="Optional comment for this dish"
            :disabled="isReadOnly"
          ></textarea>
        </div>
      </div>

      <div v-if="!isReadOnly" class="fo-rating__footer">
        <div class="fo-rating__actions">
          <button
            type="button"
            class="fo-rating__btn fo-rating__btn--skip"
            :disabled="submitting || skipping"
            @click="onSkip"
          >
            <span v-if="skipping" class="spinner-border spinner-border-sm" role="status"></span>
            <template v-else>
              <i class="ri-time-line"></i>
              Skip for now
            </template>
          </button>
          <button
            type="button"
            class="fo-rating__btn fo-rating__btn--submit"
            :disabled="submitting || skipping"
            @click="onSubmit"
          >
            <span v-if="submitting" class="spinner-border spinner-border-sm" role="status"></span>
            <template v-else>
              <i class="ri-send-plane-fill"></i>
              Submit feedback
            </template>
          </button>
        </div>
      </div>

      <div v-else class="fo-rating__done">
        <i class="ri-checkbox-circle-fill"></i>
        <span>Thanks — your feedback has been recorded.</span>
      </div>
    </template>
  </section>
</template>

<style scoped>
.fo-rating__loading {
  text-align: center;
  padding: 2rem 0;
}

.fo-rating__intro {
  margin-bottom: 1rem;
}

.fo-rating__title {
  font-size: 1.25rem;
  font-weight: 700;
  margin: 0 0 0.25rem;
}

.fo-rating__subtitle {
  color: #6b7280;
  margin: 0;
  font-size: 0.9rem;
}

.fo-rating__section {
  margin-top: 0;
}

.fo-rating__entity {
  display: flex;
  align-items: center;
  gap: 0.875rem;
  margin-bottom: 0.75rem;
}

.fo-rating__avatar {
  width: 52px;
  height: 52px;
  border-radius: 12px;
  object-fit: cover;
  background: #f3f4f6;
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}

.fo-rating__avatar--round {
  border-radius: 50%;
}

.fo-rating__avatar--empty {
  color: #9ca3af;
  font-size: 1.25rem;
}

.fo-rating__name {
  font-weight: 600;
  margin-bottom: 0.25rem;
}

.fo-rating__stars {
  display: flex;
  gap: 0.25rem;
}

.fo-rating__star {
  border: none;
  background: transparent;
  padding: 0;
  color: #d1d5db;
  font-size: 1.35rem;
  line-height: 1;
  cursor: pointer;
}

.fo-rating__star.is-active {
  color: #f59e0b;
}

.fo-rating__star:disabled {
  cursor: default;
}

.fo-rating__comment {
  width: 100%;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  padding: 0.625rem 0.75rem;
  font-size: 0.9rem;
  resize: vertical;
}

.fo-rating__item {
  padding: 0.875rem 0;
  border-top: 1px solid #f3f4f6;
}

.fo-rating__item:first-of-type {
  border-top: none;
  padding-top: 0;
}

.fo-rating__item-head {
  display: flex;
  gap: 0.75rem;
  margin-bottom: 0.5rem;
}

.fo-rating__item-img {
  width: 44px;
  height: 44px;
  border-radius: 8px;
  object-fit: cover;
}

.fo-rating__item-name {
  font-weight: 600;
}

.fo-rating__item-meta {
  font-size: 0.8rem;
  color: #6b7280;
}

.fo-rating__footer {
  position: sticky;
  bottom: 0;
  z-index: 2;
  margin: 1.5rem -0.25rem 0;
  padding: 1rem 0.25rem 0.25rem;
  background: linear-gradient(
    to top,
    var(--fd-page-bg, #f8fafc) 70%,
    transparent
  );
}

.fo-rating__actions {
  display: grid;
  grid-template-columns: 1fr 1.4fr;
  gap: 0.75rem;
  padding: 0.875rem;
  border-radius: 16px;
  background: var(--fd-surface, #fff);
  border: 1px solid var(--fd-border, rgba(15, 23, 42, 0.08));
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
}

.fo-rating__btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  min-height: 48px;
  padding: 0.75rem 1rem;
  border-radius: 12px;
  font-size: 0.9rem;
  font-weight: 700;
  line-height: 1.2;
  cursor: pointer;
  border: none;
  transition: transform 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}

.fo-rating__btn:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.fo-rating__btn:not(:disabled):active {
  transform: scale(0.98);
}

.fo-rating__btn--skip {
  background: var(--fd-bg, #f8fafc);
  color: var(--fd-text-muted, #4b5563);
  border: 1.5px solid var(--fd-border, rgba(15, 23, 42, 0.12));
}

.fo-rating__btn--skip:not(:disabled):hover {
  background: #f1f5f9;
  border-color: rgba(15, 23, 42, 0.18);
}

.fo-rating__btn--submit {
  background: linear-gradient(135deg, var(--fd-primary, #e23744) 0%, #c81d2b 100%);
  color: #fff;
  box-shadow: 0 4px 14px rgba(226, 55, 68, 0.35);
}

.fo-rating__btn--submit:not(:disabled):hover {
  box-shadow: 0 6px 18px rgba(226, 55, 68, 0.45);
}

.fo-rating__btn i {
  font-size: 1.05rem;
}

@media (max-width: 575px) {
  .fo-rating__actions {
    grid-template-columns: 1fr;
  }

  .fo-rating__btn--submit {
    order: -1;
  }
}

.fo-rating__done {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-top: 1rem;
  padding: 0.875rem 1rem;
  border-radius: 12px;
  background: #ecfdf5;
  color: #047857;
  font-weight: 500;
}
</style>
