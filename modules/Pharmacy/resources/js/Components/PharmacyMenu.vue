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

    isConfigurationMenuActive() {
      const paths = [
        '/pharmacy-delivery/admin/settings',
        '/pharmacy-delivery/admin/cancellation-policies',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isDocumentMenuActive() {
      const paths = [
        '/pharmacy-delivery/admin/store-owner-needed-documents',
        '/pharmacy-delivery/admin/store-needed-documents',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isOwnerMenuActive() {
      const paths = [
        '/pharmacy-delivery/admin/pending-store-owners',
        '/pharmacy-delivery/admin/approved-store-owners',
        '/pharmacy-delivery/admin/store-owners',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isBranchMenuActive() {
      const paths = [
        '/pharmacy-delivery/admin/pending-stores',
        '/pharmacy-delivery/admin/approved-stores',
        '/pharmacy-delivery/admin/stores',
      ];
      return paths.some((path) => this.$page.url.startsWith(path)) && !this.isCatalogMenuActive();
    },

    isCatalogMenuActive() {
      return this.$page.url.includes('/stores/') && this.$page.url.includes('/catalog');
    },

    isPaymentMenuActive() {
      const paths = [
        '/pharmacy-delivery/admin/refund-requests',
        '/pharmacy-delivery/admin/payouts',
        '/food-delivery/admin/cod-settlements',
        '/food-delivery/admin/payout-methods',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },
  },
};
</script>

<template>
  <ul class="navbar-nav h-100" id="navbar-nav">
    <li class="menu-title">
      <span>Home</span>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/dashboard"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/dashboard') }"
      >
        <i class="ri-dashboard-2-line"></i>
        <span>Dashboard</span>
      </Link>
    </li>
    <li v-if="!$page.props.pharmacyDeliveryAddonEnabled" class="nav-item px-3 py-2">
      <div class="small text-muted">
        Pharmacy is disabled. Enable it in Settings to unlock the rest of the menu.
      </div>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/orders"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/orders') }"
      >
        <i class="ri-shopping-bag-3-line"></i>
        <span>Pharmacy Orders</span>
      </Link>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/prescriptions"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/prescriptions') }"
      >
        <i class="ri-file-list-3-line"></i>
        <span>Prescriptions</span>
      </Link>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/reports"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/reports') }"
      >
        <i class="ri-file-chart-line"></i>
        <span>Reports</span>
      </Link>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/promo-codes"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/promo-codes') }"
      >
        <i class="ri-coupon-3-line"></i>
        <span>Promo Codes</span>
      </Link>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/banners"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/banners') }"
      >
        <i class="ri-image-2-line"></i>
        <span>Banners</span>
      </Link>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/store-offers"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/store-offers') }"
      >
        <i class="ri-gift-line"></i>
        <span>Store Offers</span>
      </Link>
    </li>
    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/pharmacy-delivery/admin/store-tags"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/store-tags') }"
      >
        <i class="ri-price-tag-3-line"></i>
        <span>Store Tags</span>
      </Link>
    </li>

    <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#pharmacyPayments"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isPaymentMenuActive() ? 'true' : 'false'"
        aria-controls="pharmacyPayments"
        :class="{ active: isPaymentMenuActive() }"
      >
        <i class="ri-bank-card-line"></i>
        <span>Payments</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isPaymentMenuActive() }" id="pharmacyPayments">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/refund-requests"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/refund-requests') }"
            >
              Refund Requests
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/payouts"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/payouts') }"
            >
              Store Payouts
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
          <li class="nav-item">
            <Link
              href="/food-delivery/admin/payout-methods"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/payout-methods') }"
            >
              Payment Methods
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#pharmacyConfigurations"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isConfigurationMenuActive() ? 'true' : 'false'"
        aria-controls="pharmacyConfigurations"
        :class="{ active: isConfigurationMenuActive() }"
      >
        <i class="ri-settings-3-line"></i>
        <span>Configurations</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isConfigurationMenuActive() }" id="pharmacyConfigurations">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/settings"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/settings') }"
            >
              Settings
            </Link>
          </li>
          <li v-if="$page.props.pharmacyDeliveryAddonEnabled" class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/cancellation-policies"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/cancellation-policies') }"
            >
              Cancellation Policy
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <template v-if="$page.props.pharmacyDeliveryAddonEnabled">
    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#pharmacyDocuments"
        data-bs-toggle="collapse"
        role="button"
        aria-expanded="false"
        aria-controls="pharmacyDocuments"
        :class="{ active: isDocumentMenuActive() }"
      >
        <i class="ri-file-list-3-line"></i>
        <span>Needed Documents</span>
      </a>
      <div class="collapse menu-dropdown" id="pharmacyDocuments">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/store-owner-needed-documents"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/store-owner-needed-documents') }"
            >
              Store Owner Documents
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/store-needed-documents"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/store-needed-documents') }"
            >
              Branch Documents
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#pharmacyStoreOwners"
        data-bs-toggle="collapse"
        role="button"
        aria-controls="pharmacyStoreOwners"
        :class="{ active: isOwnerMenuActive() }"
        :aria-expanded="isOwnerMenuActive() ? 'true' : 'false'"
      >
        <i class="ri-user-star-line"></i>
        <span>Owner Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isOwnerMenuActive() }" id="pharmacyStoreOwners">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/pending-store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/pending-store-owners') }"
            >
              <span>Pending Owners</span>
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/approved-store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/approved-store-owners') }"
            >
              <span>Approved Owners</span>
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{
                active: $page.url.startsWith('/pharmacy-delivery/admin/store-owners')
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

    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#pharmacyBranches"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isBranchMenuActive() ? 'true' : 'false'"
        aria-controls="pharmacyBranches"
        :class="{ active: isBranchMenuActive() }"
      >
        <i class="ri-store-2-line"></i>
        <span>Branch Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isBranchMenuActive() }" id="pharmacyBranches">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/pending-stores"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/pending-stores') }"
            >
              Pending Branches
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/approved-stores"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/pharmacy-delivery/admin/approved-stores') }"
            >
              Approved Branches
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/stores"
              class="nav-link"
              :class="{
                active: $page.url.startsWith('/pharmacy-delivery/admin/stores')
                  && !$page.url.includes('pending-stores')
                  && !$page.url.includes('approved-stores')
                  && !isCatalogMenuActive(),
              }"
            >
              All Pharmacy Stores
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#pharmacyCatalog"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isCatalogMenuActive() ? 'true' : 'false'"
        aria-controls="pharmacyCatalog"
        :class="{ active: isCatalogMenuActive() }"
      >
        <i class="ri-shopping-basket-2-line"></i>
        <span>Catalog Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isCatalogMenuActive() }" id="pharmacyCatalog">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/pharmacy-delivery/admin/stores"
              class="nav-link"
              :class="{ active: isCatalogMenuActive() }"
            >
              Branch Catalogs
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
