<script setup>
import { Head } from '@inertiajs/vue3';
import LandingHeader from "@/Components/singlelandingheader.vue";
import LandingFooter from "@/Components/singlelandingfooter.vue";

defineProps({
  pageTitle: String,
  pageBody: String,
});
</script>

<template>
  <div style="overflow: hidden;">
    <Head :title="pageTitle" />
    <section class="legal-hero">
      <LandingHeader />
      <div class="container text-center">
        <h1 class="text-white fw-bolder mb-0">{{ pageTitle }}</h1>
      </div>
    </section>

    <section class="legal-body">
      <div class="container">
        <div class="legal-card" v-html="pageBody"></div>
      </div>
    </section>

    <LandingFooter />
  </div>
</template>

<style scoped>
.legal-hero {
  background: var(--lp-hero-bg, var(--lp-primary-dark, #0f766e));
  padding: 150px 0 70px;
}

.legal-body {
  background: #f6f7fb;
  padding: 50px 0 70px;
}

.legal-card {
  max-width: 920px;
  margin: 0 auto;
  padding: 40px;
  border-radius: 16px;
  background: #fff;
  line-height: 1.7;
  overflow-wrap: anywhere;
}

.legal-card :deep(*) {
  color: #1f2937;
}

.legal-card :deep(a) {
  color: var(--lp-primary-dark, #0f766e);
  text-decoration: underline;
}

.legal-card :deep(img),
.legal-card :deep(table) {
  max-width: 100%;
}

@media (max-width: 575px) {
  .legal-card {
    padding: 24px 18px;
  }
}
</style>
