<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import { useSellerList } from '../../composables/useSellerList.js';
import { onMounted, onUnmounted, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpSpinner from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';
import SpBadge from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

export default {
  components: { EcommerceStorePortalLayout, SpListPageTemplate, SpSpinner, SpEmptyState, SpBadge, SpCard },
  props: { storePortal: Object, app_for: String },
  setup() {
    // Reviews and questions are two lists on one page: reviews use the shared list, questions load beside it.
    const reviews = useSellerList('/ecommerce/store/data/reviews', 'new');
    const questions = ref([]);
    const questionsLoading = ref(true);
    const section = ref('reviews');
    const qTab = ref('unanswered');
    const unansweredCount = ref(null);

    const loadQuestions = async () => {
      questionsLoading.value = true;
      try {
        const { data } = await axios.get('/ecommerce/store/data/questions', { params: { tab: qTab.value } });
        questions.value = data.data;
        unansweredCount.value = data.meta?.counts?.unanswered ?? null;
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to load questions.', 'error');
      } finally {
        questionsLoading.value = false;
      }
    };
    const onBranch = () => loadQuestions();
    onMounted(() => {
      loadQuestions();
      window.addEventListener('ecommerce-store-branch-changed', onBranch);
    });
    onUnmounted(() => window.removeEventListener('ecommerce-store-branch-changed', onBranch));

    const setQTab = (t) => {
      qTab.value = t;
      loadQuestions();
    };

    const answer = async (q) => {
      const result = await Swal.fire({ title: 'Your answer', input: 'textarea', inputValidator: (v) => ((v || '').trim().length < 2 ? 'Write an answer.' : undefined), showCancelButton: true });
      if (!result.isConfirmed) return;
      try {
        await axios.post(`/ecommerce/store/data/questions/${q.id}/answer`, { answer: result.value.trim() });
      } catch (error) {
        await Swal.fire('Not possible', error.response?.data?.message || 'Could not send the answer.', 'warning');
      }
      loadQuestions();
    };

    return {
      ...reviews,
      questions,
      questionsLoading,
      section,
      qTab,
      unansweredCount,
      setQTab,
      answer,
      reply: (r) => reviews.actWithText(r.id, `/ecommerce/store/data/reviews/${r.id}/reply`, 'body', 'Your public reply', 2),
      report: (r) => reviews.actWithText(r.id, `/ecommerce/store/data/reviews/${r.id}/report`, 'reason', 'Why is this review wrong or abusive?', 3),
      stars: (n) => '★'.repeat(n) + '☆'.repeat(5 - n),
    };
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Reviews" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Reviews and questions" :subtitle="meta.rating ? `Store rating ${meta.rating} from ${meta.rating_count} reviews` : 'What customers say about your products'">
      <div class="d-flex gap-2 mb-3">
        <button type="button" class="sp-btn sp-btn--sm" :class="section === 'reviews' ? 'sp-btn--primary' : 'sp-btn--secondary'" data-section="reviews" @click="section = 'reviews'">Reviews</button>
        <button type="button" class="sp-btn sp-btn--sm" :class="section === 'questions' ? 'sp-btn--primary' : 'sp-btn--secondary'" data-section="questions" @click="section = 'questions'">Questions <span v-if="unansweredCount">({{ unansweredCount }})</span></button>
      </div>

      <template v-if="section === 'reviews'">
        <div class="d-flex gap-2 mb-3">
          <button type="button" class="sp-btn sp-btn--sm" :class="tab === 'new' ? 'sp-btn--primary' : 'sp-btn--secondary'" @click="setTab('new')">To reply <span v-if="meta.counts && meta.counts.new !== undefined">({{ meta.counts.new }})</span></button>
          <button type="button" class="sp-btn sp-btn--sm" :class="tab === 'all' ? 'sp-btn--primary' : 'sp-btn--secondary'" @click="setTab('all')">All</button>
        </div>
        <SpSpinner v-if="loading" large />
        <SpEmptyState v-else-if="!items.length" icon="ri-star-line" title="No reviews here" description="Reviews of your products show up here." />
        <div v-else class="vstack gap-2">
          <SpCard v-for="r in items" :key="r.id">
            <div class="d-flex justify-content-between flex-wrap gap-2">
              <div>
                <div class="sp-section-title">{{ r.product_name }}<span v-if="r.variant" class="sp-caption"> · {{ r.variant }}</span></div>
                <div class="sp-caption">{{ stars(r.rating) }} · {{ r.author }} · {{ new Date(r.created_at).toLocaleDateString() }}</div>
              </div>
              <SpBadge v-if="r.status !== 'published'" variant="warning">{{ r.status }}</SpBadge>
            </div>
            <div v-if="r.title" class="fw-semibold mt-2">{{ r.title }}</div>
            <div v-if="r.body">{{ r.body }}</div>
            <div v-if="r.photos && r.photos.length" class="d-flex gap-2 my-2">
              <a v-for="p in r.photos" :key="p" :href="p" target="_blank" rel="noopener"><img :src="p" alt="" style="width: 56px; height: 56px; object-fit: cover; border-radius: 8px" /></a>
            </div>
            <div v-if="r.reply" class="p-2 mt-2 rounded bg-light"><div class="sp-caption">Your reply</div>{{ r.reply.body }}</div>
            <div class="d-flex gap-2 mt-2">
              <button v-if="r.can_reply" type="button" class="sp-btn sp-btn--primary sp-btn--sm" :disabled="busyId === r.id" data-action="reply" @click="reply(r)">{{ r.reply ? 'Edit reply' : 'Reply' }}</button>
              <button type="button" class="sp-btn sp-btn--secondary sp-btn--sm" :disabled="busyId === r.id" data-action="report" @click="report(r)">Report</button>
            </div>
          </SpCard>
        </div>
      </template>

      <template v-else>
        <div class="d-flex gap-2 mb-3">
          <button type="button" class="sp-btn sp-btn--sm" :class="qTab === 'unanswered' ? 'sp-btn--primary' : 'sp-btn--secondary'" data-qtab="unanswered" @click="setQTab('unanswered')">To answer <span v-if="unansweredCount !== null">({{ unansweredCount }})</span></button>
          <button type="button" class="sp-btn sp-btn--sm" :class="qTab === 'answered' ? 'sp-btn--primary' : 'sp-btn--secondary'" data-qtab="answered" @click="setQTab('answered')">Answered</button>
        </div>
        <SpSpinner v-if="questionsLoading" large />
        <SpEmptyState v-else-if="!questions.length" icon="ri-question-line" title="No questions" description="Questions about your products show up here." />
        <div v-else class="vstack gap-2">
          <SpCard v-for="q in questions" :key="q.id">
            <div class="sp-caption">{{ q.product_name }} · {{ q.author }}</div>
            <div class="fw-semibold">{{ q.question }}</div>
            <div v-if="q.answer" class="p-2 mt-2 rounded bg-light">{{ q.answer }}</div>
            <button v-if="q.can_answer" type="button" class="sp-btn sp-btn--primary sp-btn--sm mt-2" data-action="answer" @click="answer(q)">{{ q.answer ? 'Edit answer' : 'Answer' }}</button>
          </SpCard>
        </div>
      </template>
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
