<script setup>
import { ref } from 'vue';

defineProps({
  section: { type: Object, required: true },
});

const open = ref(0);
const toggle = (index) => {
  open.value = open.value === index ? null : index;
};
</script>

<template>
  <section v-if="section.items.length" class="landing-faq">
    <div class="container">
      <div v-if="section.title || section.subtitle" class="text-center mb-5">
        <h2 v-if="section.title" class="lp-title fw-bolder text-black">{{ section.title }}</h2>
        <p v-if="section.subtitle" class="landing-faq__subtitle mx-auto">{{ section.subtitle }}</p>
      </div>

      <div class="landing-faq__list mx-auto">
        <div v-for="(item, index) in section.items" :key="item.id" class="landing-faq__item" :class="{ 'is-open': open === index }">
          <button
            type="button"
            class="landing-faq__question"
            :aria-expanded="open === index"
            :aria-controls="`faq-answer-${item.id}`"
            @click="toggle(index)"
          >
            <span>{{ item.title }}</span>
            <i class="ri-add-line landing-faq__icon"></i>
          </button>
          <div v-show="open === index" :id="`faq-answer-${item.id}`" class="landing-faq__answer">{{ item.text }}</div>
        </div>
      </div>
    </div>
  </section>
</template>

<style scoped>
.landing-faq {
  padding: 80px 0;
  background: var(--lp-primary-soft, #f0fdfa);
  --accent: var(--lp-primary-dark, #0f766e);
}

.landing-faq__subtitle {
  max-width: 620px;
  color: #5b6475;
}

.landing-faq__list {
  max-width: 820px;
}

.landing-faq__item {
  margin-bottom: 12px;
  border: 1px solid rgba(15, 23, 42, 0.06);
  border-radius: 18px;
  background: #fff;
  box-shadow: var(--lp-shadow, none);
  overflow: hidden;
}

.landing-faq__question {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  padding: 18px 22px;
  border: 0;
  background: transparent;
  color: #0f172a;
  font-weight: 600;
  font-size: 1.02rem;
  text-align: start;
  cursor: pointer;
}

.landing-faq__icon {
  flex-shrink: 0;
  font-size: 1.4rem;
  color: var(--accent);
  transition: transform 0.2s ease;
}

.is-open .landing-faq__icon {
  transform: rotate(45deg);
}

.landing-faq__answer {
  padding: 0 22px 20px;
  color: #5b6475;
  line-height: 1.7;
  white-space: pre-line;
}
</style>
