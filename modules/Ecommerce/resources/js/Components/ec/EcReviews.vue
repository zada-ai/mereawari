<script setup>
import { computed, onMounted, ref } from 'vue';
import EcRating from './EcRating.vue';
import { ecommerceApi } from '../../lib/ecommerceApi.js';
import { useEcommerceShell } from '../../composables/useEcommerceShell.js';

const props = defineProps({ productId: { type: Number, required: true } });
const { isAuthenticated, requestLogin, notify } = useEcommerceShell();

const reviews = ref([]);
const summary = ref(null);
const page = ref(1);
const hasMore = ref(false);
const loading = ref(true);
const questions = ref([]);
const qHasMore = ref(false);
const qPage = ref(1);
const asking = ref(false);
const draft = ref('');
const tab = ref('reviews');

const bars = computed(() => [5, 4, 3, 2, 1].map((n) => ({ n, count: summary.value?.distribution?.[n] || 0, pct: summary.value?.count ? Math.round(((summary.value.distribution?.[n] || 0) / summary.value.count) * 100) : 0 })));

async function loadReviews(more = false) {
  try {
    const { data, meta } = await ecommerceApi.get(`/products/${props.productId}/reviews`, { page: page.value });
    reviews.value = more ? [...reviews.value, ...data] : data;
    summary.value = meta.summary || null;
    hasMore.value = Boolean(meta.has_more);
  } catch {
    // The reviews are secondary: a failure leaves the section empty rather than breaking the page.
  } finally {
    loading.value = false;
  }
}

async function loadQuestions(more = false) {
  try {
    const { data, meta } = await ecommerceApi.get(`/products/${props.productId}/questions`, { page: qPage.value });
    questions.value = more ? [...questions.value, ...data] : data;
    qHasMore.value = Boolean(meta.has_more);
  } catch {
    questions.value = [];
  }
}

async function ask() {
  if (!isAuthenticated.value) return requestLogin();
  const text = draft.value.trim();
  if (text.length < 5) return notify('Write your question in a few words.', 'error');
  asking.value = true;
  try {
    await ecommerceApi.post(`/products/${props.productId}/questions`, { question: text });
    draft.value = '';
    notify('Question sent. It shows here once the seller answers.', 'success');
  } catch (e) {
    notify(e.message, 'error');
  } finally {
    asking.value = false;
  }
}

const more = () => { page.value += 1; return loadReviews(true); };
const moreQ = () => { qPage.value += 1; return loadQuestions(true); };
const when = (iso) => (iso ? new Date(iso).toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' }) : '');

onMounted(() => { loadReviews(); loadQuestions(); });
</script>

<template>
  <section class="ec-card ec-rev" aria-labelledby="ec-rev-h">
    <div class="ec-rev__tabs" role="tablist">
      <button id="ec-rev-h" type="button" role="tab" :aria-selected="tab === 'reviews'" :class="{ 'is-on': tab === 'reviews' }" @click="tab = 'reviews'">Ratings &amp; reviews</button>
      <button type="button" role="tab" :aria-selected="tab === 'qa'" :class="{ 'is-on': tab === 'qa' }" @click="tab = 'qa'">Questions &amp; answers</button>
    </div>

    <template v-if="tab === 'reviews'">
      <div v-if="loading" class="text-muted small">Loading reviews…</div>
      <p v-else-if="!summary || !summary.count" class="text-muted mb-0">No reviews yet. Buy it, then tell others what you think.</p>
      <template v-else>
        <div class="ec-rev__sum">
          <div class="ec-rev__avg"><strong>{{ Number(summary.average).toFixed(1) }}</strong><EcRating :rating="Number(summary.average)" :count="summary.count" /></div>
          <div class="ec-rev__bars">
            <div v-for="b in bars" :key="b.n" class="ec-rev__bar"><span>{{ b.n }}★</span><div class="ec-rev__track"><div :style="{ width: `${b.pct}%` }"></div></div><span class="ec-rev__n">{{ b.count }}</span></div>
          </div>
        </div>
        <article v-for="r in reviews" :key="r.id" class="ec-rev__item">
          <div class="ec-rev__top"><EcRating :rating="r.rating" :count="1" compact /><strong v-if="r.title">{{ r.title }}</strong></div>
          <p v-if="r.body" class="ec-rev__body">{{ r.body }}</p>
          <div v-if="r.photos?.length" class="ec-rev__photos"><img v-for="p in r.photos" :key="p" :src="p" alt="Customer photo" loading="lazy" /></div>
          <div class="ec-rev__meta">{{ r.author }}<span v-if="r.variant"> · {{ r.variant }}</span> · {{ when(r.created_at) }}<span v-if="r.edited"> · edited</span></div>
          <div v-if="r.reply" class="ec-rev__reply"><strong>Seller reply</strong><p class="mb-0">{{ r.reply.body }}</p></div>
        </article>
        <button v-if="hasMore" type="button" class="btn btn-outline-primary btn-sm rounded-pill" @click="more">Show more reviews</button>
      </template>
    </template>

    <template v-else>
      <p v-if="!questions.length" class="text-muted">No answered questions yet.</p>
      <article v-for="q in questions" :key="q.id" class="ec-rev__item"><div><strong>Q:</strong> {{ q.question }}</div><div class="ec-rev__reply"><strong>A:</strong> {{ q.answer }}<div class="ec-rev__meta">{{ q.author }}</div></div></article>
      <button v-if="qHasMore" type="button" class="btn btn-outline-primary btn-sm rounded-pill mb-3" @click="moreQ">Show more</button>
      <form class="ec-rev__ask" @submit.prevent="ask">
        <label for="ec-ask" class="form-label fw-bold">Ask the seller</label>
        <textarea id="ec-ask" v-model="draft" class="form-control" rows="2" maxlength="300" placeholder="Is it available in other sizes?"></textarea>
        <button type="submit" class="btn btn-primary btn-sm mt-2" :disabled="asking">{{ isAuthenticated ? 'Send question' : 'Sign in to ask' }}</button>
      </form>
    </template>
  </section>
</template>

<style scoped>
.ec-rev__tabs { display: flex; gap: 1.25rem; border-bottom: 1px solid var(--ec-border); margin-bottom: 1rem; }
.ec-rev__tabs button { border: 0; background: none; padding: 0.5rem 0; font-weight: 700; color: var(--ec-text-muted); border-bottom: 3px solid transparent; cursor: pointer; }
.ec-rev__tabs button.is-on { color: var(--ec-primary); border-bottom-color: var(--ec-primary); }
.ec-rev__sum { display: flex; gap: 1.5rem; align-items: center; flex-wrap: wrap; margin-bottom: 1rem; }
.ec-rev__avg { display: grid; justify-items: start; gap: 0.25rem; }
.ec-rev__avg strong { font-size: 2.2rem; line-height: 1; }
.ec-rev__bars { flex: 1; min-width: 200px; display: grid; gap: 0.25rem; }
.ec-rev__bar { display: grid; grid-template-columns: 2rem 1fr 2.5rem; gap: 0.5rem; align-items: center; font-size: 0.8rem; }
.ec-rev__track { height: 7px; border-radius: 99px; background: #eceef3; overflow: hidden; }
.ec-rev__track div { height: 100%; background: var(--ec-star); }
.ec-rev__n { color: var(--ec-text-muted); text-align: end; }
.ec-rev__item { padding: 0.9rem 0; border-top: 1px solid var(--ec-border); }
.ec-rev__top { display: flex; gap: 0.6rem; align-items: center; }
.ec-rev__body { margin: 0.4rem 0; }
.ec-rev__photos { display: flex; gap: 0.4rem; margin: 0.4rem 0; }
.ec-rev__photos img { width: 64px; height: 64px; object-fit: cover; border-radius: 10px; }
.ec-rev__meta { color: var(--ec-text-muted); font-size: 0.78rem; }
.ec-rev__reply { background: var(--ec-bg); border-radius: 10px; padding: 0.6rem 0.8rem; margin-top: 0.5rem; font-size: 0.9rem; }
.ec-rev__ask { margin-top: 1rem; }
</style>
