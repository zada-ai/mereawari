<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ title: String, href: { type: String, default: null }, actionLabel: { type: String, default: 'View all' } });
</script>

<template>
  <div class="ec-sh">
    <h2 class="ec-sh__title"><slot name="title">{{ title }}</slot></h2>
    <slot name="extra" />
    <Link v-if="href" :href="href" class="ec-sh__link">{{ actionLabel }} <i class="ri-arrow-right-s-line"></i></Link>
  </div>
</template>

<style scoped>
.ec-sh { display: flex; align-items: center; gap: 0.75rem; margin: 0 0 0.75rem; }
.ec-sh__title { font-size: 1.15rem; font-weight: 800; margin: 0; flex: 1; }
.ec-sh__link { font-weight: 700; font-size: 0.88rem; text-decoration: none; white-space: nowrap; }
</style>
