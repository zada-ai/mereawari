<script>
import { Link } from '@inertiajs/vue3';
import { mapGetters } from 'vuex';

export default {
  components: { Link },
  computed: {
    ...mapGetters(['permissions']),
  },
  mounted() {
    this.initActiveMenu();
  },
  methods: {
    // A page's menu entry shows only to roles that hold that page's permission.
    can(slug) {
      return (this.permissions || []).includes('super-admin') || (this.permissions || []).includes(slug);    },
    initActiveMenu() {
      const intervalId = setInterval(() => {
        const currentPath = window.location.pathname;
        const menuLinks = document.querySelectorAll('#navbar-nav .nav-link');
        if (!menuLinks.length) {
          return;
        }

        clearInterval(intervalId);
        menuLinks.forEach((link) => {
          const href = link.getAttribute('href');
          if (href && !href.startsWith('#') && currentPath.startsWith(href)) {
            link.classList.add('active');
          }
        });
      }, 100);
    },
  },
};
</script>

<template>
  <ul class="navbar-nav h-100" id="navbar-nav">
    <li class="menu-title">
      <span>Home</span>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-dashboard')" class="nav-item">
      <Link
        href="/courier/admin/dashboard"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/dashboard') }"
      >
        <i class="ri-dashboard-2-line"></i>
        <span>Dashboard</span>
      </Link>
    </li>
    <li v-if="!$page.props.courierDeliveryAddonEnabled" class="nav-item px-3 py-2">
      <div class="small text-muted">
        Courier is disabled. Enable it in Settings to unlock the rest of the menu.
      </div>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-orders')" class="nav-item">
      <Link
        href="/courier/admin/orders"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/orders') && !$page.url.startsWith('/courier/admin/orders/create') }"
      >
        <i class="ri-truck-line"></i>
        <span>Courier Jobs</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-orders')" class="nav-item">
      <Link
        href="/courier/admin/orders/create"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/orders/create') }"
      >
        <i class="ri-add-box-line"></i>
        <span>New Job</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-reports')" class="nav-item">
      <Link
        href="/courier/admin/reports"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/reports') }"
      >
        <i class="ri-bar-chart-2-line"></i>
        <span>Reports</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-disputes')" class="nav-item">
      <Link
        href="/courier/admin/disputes"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/disputes') }"
      >
        <i class="ri-customer-service-2-line"></i>
        <span>Problem Reports</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-failures')" class="nav-item">
      <Link
        href="/courier/admin/failures"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/failures') }"
      >
        <i class="ri-error-warning-line"></i>
        <span>Failed Jobs Review</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-pricing')" class="nav-item">
      <Link
        href="/courier/admin/pricing"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/pricing') }"
      >
        <i class="ri-price-tag-3-line"></i>
        <span>Pricing &amp; Sizes</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-reasons')" class="nav-item">
      <Link
        href="/courier/admin/cancellation-reasons"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/cancellation-reasons') }"
      >
        <i class="ri-close-circle-line"></i>
        <span>Cancellation Reasons</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-reasons')" class="nav-item">
      <Link
        href="/courier/admin/failure-reasons"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/failure-reasons') }"
      >
        <i class="ri-error-warning-line"></i>
        <span>Driver Failure Reasons</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-promos')" class="nav-item">
      <Link
        href="/courier/admin/promos"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/promos') }"
      >
        <i class="ri-coupon-3-line"></i>
        <span>Promo Codes</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-ratings')" class="nav-item">
      <Link
        href="/courier/admin/ratings"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/ratings') }"
      >
        <i class="ri-star-line"></i>
        <span>Ratings</span>
      </Link>
    </li>
    <li v-if="$page.props.courierDeliveryAddonEnabled && can('courier-categories')" class="nav-item">
      <Link
        href="/courier/admin/categories"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/categories') }"
      >
        <i class="ri-gift-line"></i>
        <span>Parcel Categories</span>
      </Link>
    </li>
    <li v-if="can('courier-settings')" class="nav-item">
      <Link
        href="/courier/admin/settings"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/courier/admin/settings') }"
      >
        <i class="ri-settings-3-line"></i>
        <span>Settings</span>
      </Link>
    </li>
  </ul>
</template>
