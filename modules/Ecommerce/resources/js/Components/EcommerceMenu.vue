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
        '/ecommerce/admin/settings',
        '/ecommerce/admin/cancellation-policies',
        '/ecommerce/admin/store-tags',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isPaymentsMenuActive() {
      const paths = [
        '/ecommerce/admin/refund-requests',
        '/ecommerce/admin/payouts',
        '/food-delivery/admin/cod-settlements',
        '/food-delivery/admin/payout-methods',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isProductSetupMenuActive() {
      const paths = [
        '/ecommerce/admin/products',
        '/ecommerce/admin/categories',
        '/ecommerce/admin/brands',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isPromotionsMenuActive() {
      const paths = [
        '/ecommerce/admin/banners',
        '/ecommerce/admin/promo-codes',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isDocumentMenuActive() {
      const paths = [
        '/ecommerce/admin/store-owner-needed-documents',
        '/ecommerce/admin/store-needed-documents',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isOwnerMenuActive() {
      const paths = [
        '/ecommerce/admin/pending-store-owners',
        '/ecommerce/admin/approved-store-owners',
        '/ecommerce/admin/store-owners',
      ];
      return paths.some((path) => this.$page.url.startsWith(path));
    },

    isBranchMenuActive() {
      const paths = [
        '/ecommerce/admin/pending-stores',
        '/ecommerce/admin/approved-stores',
        '/ecommerce/admin/stores',
      ];
      return paths.some((path) => this.$page.url.startsWith(path)) && !this.isCatalogMenuActive();
    },

    isCatalogMenuActive() {
      return this.$page.url.includes('/stores/') && this.$page.url.includes('/catalog');
    },
  },
};
</script>

<template>
  <ul class="navbar-nav h-100" id="navbar-nav">
    <li class="menu-title">
      <span>Home</span>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/ecommerce/admin/dashboard"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/ecommerce/admin/dashboard') }"
      >
        <i class="ri-dashboard-2-line"></i>
        <span>Dashboard</span>
      </Link>
    </li>
    <li v-if="!$page.props.ecommerceDeliveryAddonEnabled" class="nav-item px-3 py-2">
      <div class="small text-muted">
        Ecommerce is disabled. Enable it in Settings to unlock the rest of the menu.
      </div>
    </li>
    <li v-if="!$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/ecommerce/admin/settings"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/ecommerce/admin/settings') }"
      >
        <i class="ri-settings-3-line"></i>
        <span>Settings</span>
      </Link>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/ecommerce/admin/orders"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/ecommerce/admin/orders') }"
      >
        <i class="ri-shopping-bag-3-line"></i>
        <span>Marketplace orders</span>
      </Link>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/ecommerce/admin/returns"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/ecommerce/admin/returns') }"
      >
        <i class="ri-arrow-go-back-line"></i>
        <span>Returns</span>
      </Link>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/ecommerce/admin/reviews"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/ecommerce/admin/reviews') }"
      >
        <i class="ri-star-line"></i>
        <span>Reviews</span>
      </Link>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <Link
        href="/ecommerce/admin/reports"
        class="nav-link menu-link"
        :class="{ active: $page.url.startsWith('/ecommerce/admin/reports') }"
      >
        <i class="ri-bar-chart-2-line"></i>
        <span>Reports</span>
      </Link>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#ecommercePayments"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isPaymentsMenuActive() ? 'true' : 'false'"
        aria-controls="ecommercePayments"
        :class="{ active: isPaymentsMenuActive() }"
      >
        <i class="ri-bank-card-line"></i>
        <span>Payments</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isPaymentsMenuActive() }" id="ecommercePayments">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/refund-requests"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/refund-requests') }"
            >
              Refund requests
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/payouts"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/payouts') }"
            >
              Seller payouts
            </Link>
          </li>
          <li class="nav-item" v-if="$page.props.foodDeliveryAddonEnabled">
            <Link
              href="/food-delivery/admin/payout-methods"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/payout-methods') }"
            >
              Payout methods
            </Link>
          </li>
          <li class="nav-item" v-if="$page.props.foodDeliveryAddonEnabled">
            <Link
              href="/food-delivery/admin/cod-settlements"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/food-delivery/admin/cod-settlements') }"
            >
              COD settlements
            </Link>
          </li>
        </ul>
      </div>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#ecommerceProductSetup"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isProductSetupMenuActive() ? 'true' : 'false'"
        aria-controls="ecommerceProductSetup"
        :class="{ active: isProductSetupMenuActive() }"
      >
        <i class="ri-t-shirt-line"></i>
        <span>Products &amp; Categories</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isProductSetupMenuActive() }" id="ecommerceProductSetup">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/products"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/products') }"
            >
              Products
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/categories"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/categories') }"
            >
              Categories
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/brands"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/brands') }"
            >
              Brands
            </Link>
          </li>
        </ul>
      </div>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#ecommercePromotions"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isPromotionsMenuActive() ? 'true' : 'false'"
        aria-controls="ecommercePromotions"
        :class="{ active: isPromotionsMenuActive() }"
      >
        <i class="ri-megaphone-line"></i>
        <span>Promotions</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isPromotionsMenuActive() }" id="ecommercePromotions">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/banners"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/banners') }"
            >
              Banners
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/promo-codes"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/promo-codes') }"
            >
              Promo Codes
            </Link>
          </li>
        </ul>
      </div>
    </li>
    <li v-if="$page.props.ecommerceDeliveryAddonEnabled" class="nav-item">
      <a
        class="nav-link menu-link"
        href="#ecommerceConfigurations"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isConfigurationMenuActive() ? 'true' : 'false'"
        aria-controls="ecommerceConfigurations"
        :class="{ active: isConfigurationMenuActive() }"
      >
        <i class="ri-settings-3-line"></i>
        <span>Configurations</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isConfigurationMenuActive() }" id="ecommerceConfigurations">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/settings"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/settings') }"
            >
              Settings
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/cancellation-policies"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/cancellation-policies') }"
            >
              Cancellation Policy
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/store-tags"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/store-tags') }"
            >
              Store Tags
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <template v-if="$page.props.ecommerceDeliveryAddonEnabled">
    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#ecommerceDocuments"
        data-bs-toggle="collapse"
        role="button"
        aria-expanded="false"
        aria-controls="ecommerceDocuments"
        :class="{ active: isDocumentMenuActive() }"
      >
        <i class="ri-file-list-3-line"></i>
        <span>Needed Documents</span>
      </a>
      <div class="collapse menu-dropdown" id="ecommerceDocuments">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/store-owner-needed-documents"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/store-owner-needed-documents') }"
            >
              Store Owner Documents
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/store-needed-documents"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/store-needed-documents') }"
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
        href="#ecommerceStoreOwners"
        data-bs-toggle="collapse"
        role="button"
        aria-controls="ecommerceStoreOwners"
        :class="{ active: isOwnerMenuActive() }"
        :aria-expanded="isOwnerMenuActive() ? 'true' : 'false'"
      >
        <i class="ri-user-star-line"></i>
        <span>Owner Management</span>
        <span v-if="$page.props.ecommerceMenuCounts?.pending_owners" class="badge rounded-pill bg-warning ms-auto">{{ $page.props.ecommerceMenuCounts.pending_owners }}</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isOwnerMenuActive() }" id="ecommerceStoreOwners">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/pending-store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/pending-store-owners') }"
            >
              <span>Pending Owners</span>
              <span v-if="$page.props.ecommerceMenuCounts?.pending_owners" class="badge bg-warning-subtle text-warning ms-auto">{{ $page.props.ecommerceMenuCounts.pending_owners }}</span>
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/approved-store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/approved-store-owners') }"
            >
              <span>Approved Owners</span>
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/store-owners"
              class="nav-link d-flex align-items-center gap-2"
              :class="{
                active: $page.url.startsWith('/ecommerce/admin/store-owners')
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
        href="#ecommerceBranches"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isBranchMenuActive() ? 'true' : 'false'"
        aria-controls="ecommerceBranches"
        :class="{ active: isBranchMenuActive() }"
      >
        <i class="ri-store-2-line"></i>
        <span>Branch Management</span>
        <span v-if="$page.props.ecommerceMenuCounts?.pending_stores" class="badge rounded-pill bg-warning ms-auto">{{ $page.props.ecommerceMenuCounts.pending_stores }}</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isBranchMenuActive() }" id="ecommerceBranches">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/pending-stores"
              class="nav-link d-flex align-items-center gap-2"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/pending-stores') }"
            >
              <span>Pending Branches</span>
              <span v-if="$page.props.ecommerceMenuCounts?.pending_stores" class="badge bg-warning-subtle text-warning ms-auto">{{ $page.props.ecommerceMenuCounts.pending_stores }}</span>
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/approved-stores"
              class="nav-link"
              :class="{ active: $page.url.startsWith('/ecommerce/admin/approved-stores') }"
            >
              Approved Branches
            </Link>
          </li>
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/stores"
              class="nav-link"
              :class="{
                active: $page.url.startsWith('/ecommerce/admin/stores')
                  && !$page.url.includes('pending-stores')
                  && !$page.url.includes('approved-stores')
                  && !isCatalogMenuActive(),
              }"
            >
              All Ecommerce Stores
            </Link>
          </li>
        </ul>
      </div>
    </li>

    <li class="nav-item">
      <a
        class="nav-link menu-link"
        href="#ecommerceCatalog"
        data-bs-toggle="collapse"
        role="button"
        :aria-expanded="isCatalogMenuActive() ? 'true' : 'false'"
        aria-controls="ecommerceCatalog"
        :class="{ active: isCatalogMenuActive() }"
      >
        <i class="ri-store-3-line"></i>
        <span>Catalog Management</span>
      </a>
      <div class="collapse menu-dropdown" :class="{ show: isCatalogMenuActive() }" id="ecommerceCatalog">
        <ul class="nav nav-sm flex-column">
          <li class="nav-item">
            <Link
              href="/ecommerce/admin/stores"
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
