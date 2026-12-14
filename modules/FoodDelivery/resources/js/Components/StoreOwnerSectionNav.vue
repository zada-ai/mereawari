<script>
import { Link } from '@inertiajs/vue3';

const tabs = [
  {
    key: 'pending',
    href: '/food-delivery/admin/pending-store-owners',
    label: 'Pending',
    icon: 'ri-time-line',
    description: 'Awaiting approval',
  },
  {
    key: 'approved',
    href: '/food-delivery/admin/approved-store-owners',
    label: 'Approved',
    icon: 'ri-checkbox-circle-line',
    description: 'Live store owners',
  },
  {
    key: 'all',
    href: '/food-delivery/admin/store-owners',
    label: 'All owners',
    icon: 'ri-list-check-2',
    description: 'Full directory',
  },
];

export default {
  components: { Link },
  props: {
    active: {
      type: String,
      required: true,
      validator: (value) => ['pending', 'approved', 'all'].includes(value),
    },
  },
  setup() {
    return { tabs };
  },
};
</script>

<template>
  <BCard no-body class="mb-3 fd-owner-section-nav">
    <BCardBody class="py-3">
      <ul class="nav nav-pills nav-custom-outline nav-primary flex-wrap gap-2 mb-0" role="tablist">
        <li v-for="tab in tabs" :key="tab.key" class="nav-item">
          <Link
            :href="tab.href"
            class="nav-link d-flex align-items-center gap-2"
            :class="{ active: active === tab.key }"
          >
            <i :class="tab.icon"></i>
            <span>
              <span class="d-block fw-semibold lh-sm">{{ tab.label }}</span>
              <small class="d-none d-md-block text-muted fw-normal">{{ tab.description }}</small>
            </span>
          </Link>
        </li>
      </ul>
    </BCardBody>
  </BCard>
</template>

<style scoped>
.fd-owner-section-nav .nav-link {
  padding: 0.55rem 1rem;
  border-radius: 0.5rem;
}

.fd-owner-section-nav .nav-link:not(.active) small {
  opacity: 0.85;
}

.fd-owner-section-nav .nav-link.active small {
  color: inherit;
  opacity: 0.9;
}
</style>
