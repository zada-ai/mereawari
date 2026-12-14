<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import EcImage from './EcImage.vue';
import EcPrice from './EcPrice.vue';
import EcRating from './EcRating.vue';
import EcWishlistHeart from './EcWishlistHeart.vue';
import { useEcommerceShell } from '../../composables/useEcommerceShell.js';
import { LOW_STOCK_THRESHOLD } from '../../lib/format.js';

const props = defineProps({ product: { type: Object, required: true } });
const { addToCart, notify, cartItemCount } = useEcommerceShell();
const adding = ref(false);

const lowStock = computed(() => props.product.in_stock && props.product.available_qty > 0 && props.product.available_qty <= LOW_STOCK_THRESHOLD ? props.product.available_qty : null);

// A product with one variant can go straight to the cart; anything with choices opens its page (as in the app).
async function quickAdd() {
  adding.value = true;
  const cart = await addToCart(props.product.default_variant_id, 1);
  adding.value = false;
  if (cart) notify('Added to cart', 'success', { href: '/ecommerce/cart', label: 'View cart' });
}
</script>

<template>
  <Link :href="`/ecommerce/p/${product.id}`" class="ec-pcard">
    <div class="ec-pcard__media">
      <EcImage :src="product.image_url" :alt="product.name" />
      <span v-if="product.discount_percent > 0" class="ec-pcard__badge">{{ product.discount_percent }}% OFF</span>
      <span class="ec-pcard__heart"><EcWishlistHeart :product-id="product.id" /></span>
      <span v-if="!product.in_stock" class="ec-pcard__sold">Sold out</span>
    </div>
    <div class="ec-pcard__body">
      <div v-if="product.brand" class="ec-pcard__brand">{{ product.brand }}</div>
      <div class="ec-pcard__name">{{ product.name }}</div>
      <EcRating :rating="product.rating" :count="product.rating_count" />
      <div class="ec-pcard__row">
        <EcPrice :price="product.price_min ?? 0" :max-price="product.price_max" :compare-at="product.compare_at_price" :show-discount="false" />
        <button v-if="product.default_variant_id && product.in_stock" type="button" class="ec-pcard__add" :disabled="adding" aria-label="Add to cart" @click.prevent.stop="quickAdd">
          <i class="ri-add-line"></i>
        </button>
      </div>
      <div v-if="lowStock" class="ec-pcard__low">Only {{ lowStock }} left</div>
    </div>
  </Link>
</template>

<style scoped>
.ec-pcard { display: flex; flex-direction: column; background: var(--ec-surface); border: 1px solid var(--ec-border); border-radius: var(--ec-radius-md); overflow: hidden; text-decoration: none; color: var(--ec-text); height: 100%; transition: box-shadow 0.15s; }
.ec-pcard:hover { box-shadow: var(--ec-shadow-md); }
.ec-pcard__media { position: relative; aspect-ratio: 1 / 1; background: var(--ec-bg); }
.ec-pcard__badge { position: absolute; inset-inline-start: 0.5rem; top: 0.5rem; background: var(--ec-sale); color: #fff; font-size: 0.68rem; font-weight: 800; padding: 0.15rem 0.45rem; border-radius: 999px; }
.ec-pcard__heart { position: absolute; inset-inline-end: 0.5rem; top: 0.5rem; }
.ec-pcard__sold { position: absolute; inset: auto 0 0 0; text-align: center; background: rgba(17, 24, 39, 0.72); color: #fff; font-size: 0.78rem; font-weight: 700; padding: 0.25rem; }
.ec-pcard__body { display: flex; flex-direction: column; gap: 0.25rem; padding: 0.7rem 0.75rem 0.8rem; flex: 1; }
.ec-pcard__brand { color: var(--ec-text-muted); font-size: 0.74rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; }
.ec-pcard__name { font-weight: 600; font-size: 0.9rem; line-height: 1.25; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.ec-pcard__row { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; margin-top: auto; padding-top: 0.25rem; }
.ec-pcard__add { width: 32px; height: 32px; border: 0; border-radius: 10px; background: var(--ec-primary); color: #fff; font-size: 1.15rem; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; flex: none; }
.ec-pcard__add:disabled { opacity: 0.6; }
.ec-pcard__low { color: var(--ec-warning); font-size: 0.75rem; font-weight: 700; }
</style>
