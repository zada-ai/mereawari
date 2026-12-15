<script>
import { Link } from '@inertiajs/vue3';

export default {
  components: {
    Link,
  },
  mounted() {
    this.initActiveMenu();
    this.initCollapseBehavior();
  },
  methods: {
    initCollapseBehavior() {
      if (!document.querySelectorAll('.navbar-nav .collapse').length) {
        return;
      }

      document.querySelectorAll('.navbar-nav .collapse').forEach((collapse) => {
        collapse.addEventListener('show.bs.collapse', (e) => {
          e.stopPropagation();
          const closestCollapse = collapse.parentElement?.closest('.collapse');
          if (!closestCollapse) {
            const siblings = [...collapse.parentElement.parentElement.children].filter(
              (el) => el !== collapse.parentElement,
            );
            siblings.forEach((item) => {
              if (item.childNodes.length > 2) {
                item.firstElementChild?.setAttribute('aria-expanded', 'false');
                item.firstElementChild?.classList.remove('active');
              }
              item.querySelectorAll('*[id].collapse.show').forEach((open) => {
                open.classList.remove('show');
                open.parentElement?.firstElementChild?.setAttribute('aria-expanded', 'false');
                open.parentElement?.firstElementChild?.classList.remove('active');
              });
            });
          }
        });
      });
    },

    initActiveMenu() {
      const intervalId = setInterval(() => {
        const currentPath = window.location.pathname;
        const menuLinks = document.querySelectorAll('#navbar-nav .nav-link');
        if (!menuLinks.length) {
          return;
        }

        clearInterval(intervalId);
        menuLinks.forEach((link) => {
          const linkHref = link.getAttribute('href');
          if (!linkHref || linkHref.startsWith('#') || !currentPath.startsWith(linkHref)) {
            return;
          }

          link.classList.add('active');
          let parentCollapse = link.closest('.collapse.menu-dropdown');
          while (parentCollapse) {
            parentCollapse.classList.add('show');
            const toggle = parentCollapse.previousElementSibling;
            if (toggle) {
              toggle.classList.add('active');
              toggle.setAttribute('aria-expanded', 'true');
            }
            parentCollapse = parentCollapse.parentElement?.closest('.collapse.menu-dropdown');
          }
        });
      }, 100);
    },

    isReportMenuActive() {
      return this.$page.url.startsWith('/food-delivery/admin/reports');
    },

    isConfigurationMenuActive() {
      const paths = [
        '/food-delivery/admin/settings',
        '/food-delivery/admin/cancellation-policies',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isPromotionMenuActive() {
      const paths = [
        '/food-delivery/admin/banners',
        '/food-delivery/admin/promo-codes',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isPaymentMenuActive() {
      const paths = [
        '/food-delivery/admin/refund-requests',
        '/food-delivery/admin/payout-methods',
        '/food-delivery/admin/payouts',
        '/food-delivery/admin/cod-settlements',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isDocumentMenuActive() {
      const paths = [
        '/food-delivery/admin/store-owner-needed-documents',
        '/food-delivery/admin/store-needed-documents',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isOwnerMenuActive() {
      const paths = [
        '/food-delivery/admin/pending-store-owners',
        '/food-delivery/admin/approved-store-owners',
        '/food-delivery/admin/store-owners',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isBranchMenuActive() {
      const paths = [
        '/food-delivery/admin/pending-stores',
        '/food-delivery/admin/approved-stores',
        '/food-delivery/admin/stores',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isMenuManagementActive() {
      return this.$page.url.startsWith('/food-delivery/admin/cuisines')
        || (this.$page.url.includes('/stores/') && this.$page.url.includes('/menu'));
    },
  },
};
</script>

<template>
  <ul class="navbar-nav h-100" id="navbar-nav">
    <li class="menu-title">
      <span>Home</span>
    </li>
    <li v-if="$page.props.foodDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/food-delivery/admin/dashboard"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/food-delivery/admin/dashboard') }"
      >
        <i class="ri-dashboard-2-line"></i>
        <span>Dashboard</span>
      </Link>
    </li>
    <li v-if="!$page.props.foodDeliveryAddonEnabled" class="nav-item px-3 py-2">
      <div class="small text-muted">
        Food Delivery is disabled. Enable it in Settings to unlock the rest of the menu.
      </div>
    </li>
    <li v-if="$page.props.foodDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/food-delivery/admin/orders"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/food-delivery/admin/orders') }"
      >
        <i class="ri-shopping-bag-3-line"></i>
        <span>Food Orders</span>
      </Link>
    </li>
    <li v-if="$page.props.foodDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodReports"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isReportMenuActive() ? 'true' : 'false'"
        aria-controls="foodReports"
        :class="{ active: isReportMenuActive() }"
      >
        <i class="ri-file-chart-line"></i>
        <span>Reports</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isReportMenuActive() }" id="foodReports">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/reports"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/reports') }"
            >
              Reports
            </Link>
          </li>
        </ul>
      </div>
    </li>
    
    <li v-if="$page.props.foodDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodPayments"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isPaymentMenuActive() ? 'true' : 'false'"
        aria-controls="foodPayments"
        :class="{ active: isPaymentMenuActive() }"
      >
        <i class="ri-bank-card-line"></i>
        <span>Payments</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isPaymentMenuActive() }" id="foodPayments">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/refund-requests"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/refund-requests') }"
            >
              Refund Requests
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/payout-methods"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/payout-methods') }"
            >
              Payment Methods
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/payouts"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/payouts') }"
            >
              Store Payments
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/cod-settlements"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/cod-settlements') }"
            >
              COD Settlements
            </Link>
          </li>
        </ul>
      </div>
    </li>
    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodConfigurations"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isConfigurationMenuActive() ? 'true' : 'false'"
        aria-controls="foodConfigurations"
        :class="{ active: isConfigurationMenuActive() }"
      >
        <i class="ri-settings-3-line"></i>
        <span>Configurations</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isConfigurationMenuActive() }" id="foodConfigurations">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/settings"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/settings') }"
            >
              Settings
            </Link>
          </li>
          <li v-if="$page.props.foodDeliveryAddonEnabled" class="nav-item">
            <Link
              href="/food-delivery/admin/cancellation-policies"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/cancellation-policies') }"
            >
              Cancellation Policy
            </Link>
          </li>
        </ul>
      </div>
    </li>
    <li v-if="$page.props.foodDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodPromotions"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isPromotionMenuActive() ? 'true' : 'false'"
        aria-controls="foodPromotions"
        :class="{ active: isPromotionMenuActive() }"
      >
        <i class="ri-gift-line"></i>
        <span>Promotion Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isPromotionMenuActive() }" id="foodPromotions">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/banners"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/banners') }"
            >
              Banners
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/promo-codes"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/promo-codes') }"
            >
              Promo Codes
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <template v-if="$page.props.foodDeliveryAddonEnabled">
    <!-- <li class="menu-title">
      <span>Documents</span>
    </li> -->
    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodDocuments"
        data-bs-toggle="collapse"
        role="button"
        aria-expanded="false"
        aria-controls="foodDocuments"
        :class="{ active: isDocumentMenuActive() }"
      >
        <i class="ri-file-list-3-line"></i>
        <span>Needed Documents</span>
      </a>
      <div class="collapse menu-dropdown" id="foodDocuments">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/store-owner-needed-documents"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/store-owner-needed-documents') }"
            >
              Store Owner Documents
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/store-needed-documents"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/store-needed-documents') }"
            >
              Branch Documents
            </Link>
          </li>
        </ul>
      </div>
    </li>
<!-- 
    <li class="menu-title">
      <span>Store Owners</span>
    </li> -->
    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodStoreOwners"
        data-bs-toggle="collapse"
        role="button"
        aria-controls="foodStoreOwners"
        :class="{ active: isOwnerMenuActive() }"
        :aria-expanded="isOwnerMenuActive() ? 'true' : 'false'"
      >
        <i class="ri-user-star-line"></i>
        <span>Owner Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isOwnerMenuActive() }" id="foodStoreOwners">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/pending-store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/pending-store-owners') }"
            >
             
              <span>Pending Owners</span>
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/approved-store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/approved-store-owners') }"
            >
             
              <span>Approved Owners</span>
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{
                active: $page.url.startsWith('/food-delivery/admin/store-owners')
                  && !$page.url.includes('pending-store-owners')
                  && !$page.url.includes('approved-store-owners'),
              }"
            >
              
              <span>All Store Owners</span>
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <!-- <li class="menu-title">
      <span>Restaurants</span>
    </li> -->
    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodBranches"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isBranchMenuActive() && !isMenuManagementActive() ? 'true' : 'false'"
        aria-controls="foodBranches"
        :class="{ active: isBranchMenuActive() && !isMenuManagementActive() }"
      >
        <i class="ri-store-2-line"></i>
        <span>Branch Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isBranchMenuActive() && !isMenuManagementActive() }" id="foodBranches">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/pending-stores"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/pending-stores') }"
            >
              Pending Branches
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/approved-stores"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/approved-stores') }"
            >
              Approved Branches
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/stores"
              class="nav-link"
              :class="{
                active: $page.url.startsWith('/food-delivery/admin/stores')
                  && !$page.url.includes('pending-stores')
                  && !$page.url.includes('approved-stores')
                  && !isMenuManagementActive(),
              }"
            >
              All Restaurants
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <!-- <li class="menu-title">
      <span>Menu</span>
    </li> -->
    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#foodMenu"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isMenuManagementActive() ? 'true' : 'false'"
        aria-controls="foodMenu"
        :class="{ active: isMenuManagementActive() }"
      >
        <i class="ri-menu-line"></i>
        <span>Menu Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isMenuManagementActive() }" id="foodMenu">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/cuisines"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/cuisines') }"
            >
              Cuisines
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/stores"
              class="nav-link"
              :class="{ active: $page.url.includes('/stores/') && $page.url.includes('/menu') }"
            >
              Branch Menus
            </Link>
          </li>
        </ul>
      </div>
    </li>
    </template>
  </ul>
</template>

<style scoped>
#navbar-nav {
  gap: 6px;
  padding-bottom: 2rem;
}

#navbar-nav > .nav-item {
  margin-bottom: 5px;
}

#navbar-nav .menu-dropdown {
  padding-top: 4px;
  padding-bottom: 4px;
}

#navbar-nav .menu-dropdown .nav-item {
  margin-bottom: 3px;
}

#navbar-nav .menu-title {
  margin-top: 14px;
  margin-bottom: 4px;
}
</style>
