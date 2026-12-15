<script>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import ModuleLauncher from '@/Components/ModuleLauncher.vue';
import '../../css/storefront-layout.css';

export default {
  components: {
    Head,
    Link,
    ModuleLauncher,
  },
  props: {
    title: {
      type: String,
      default: 'Storefront',
    },
    moduleName: {
      type: String,
      default: 'Storefront',
    },
    moduleIcon: {
      type: String,
      default: 'ri-store-2-fill',
    },
    themeClass: {
      type: String,
      required: true,
    },
    brandHref: {
      type: String,
      default: '/',
    },
    showAccountControls: {
      type: Boolean,
      default: true,
    },
    profileHref: {
      type: String,
      default: null,
    },
    ordersHref: {
      type: String,
      default: null,
    },
    cartHref: {
      type: String,
      default: null,
    },
    logoutAction: {
      type: String,
      default: null,
    },
    googleMapKey: String,
    savedLocation: {
      type: Object,
      default: null,
    },
    showLocationGate: {
      type: Boolean,
      default: false,
    },
    cartItemCount: {
      type: Number,
      default: 0,
    },
  },
  emits: ['open-location-modal', 'sign-in-requested'],
  setup() {
    const page = usePage();

    return { page };
  },
  data() {
    return {
      showHeaderSearch: false,
      showProfileMenu: false,
    };
  },
  computed: {
    locationLabel() {
      if (!this.savedLocation?.address) {
        return 'Set delivery location';
      }

      return this.savedLocation.address.length > 42
        ? `${this.savedLocation.address.slice(0, 42)}…`
        : this.savedLocation.address;
    },
    isAuthenticated() {
      return Boolean(this.page.props.auth?.user);
    },
    currentUser() {
      return this.page.props.auth?.user || null;
    },
    userName() {
      return this.currentUser?.name || this.currentUser?.mobile || 'Account';
    },
    userAvatar() {
      return this.currentUser?.profile_picture || null;
    },
    footer() {
      return this.page.props.footer || {};
    },
    footerText() {
      return this.stripHtml(this.footer.footer_para) || this.moduleName;
    },
    hasUserAppLinks() {
      return Boolean(this.footer.user_play_link || this.footer.user_apple_link);
    },
  },
  mounted() {
    document.addEventListener('click', this.onDocumentClick);
    this.trackHeaderHeight();
  },
  beforeUnmount() {
    document.removeEventListener('click', this.onDocumentClick);
    this.headerObserver?.disconnect();
  },
  methods: {
    // Publishes the real sticky header height so sticky filter bars and category
    // navs sit directly beneath it at every breakpoint (the header wraps on phones).
    trackHeaderHeight() {
      const header = this.$el.querySelector?.('.storefront-layout__header');
      if (!header) {
        return;
      }
      // Set on the layout root (not <html>) so it overrides the 68px default declared on
      // .storefront-layout and is inherited by every sticky element below the header.
      const publish = () => {
        this.$el.style.setProperty('--sf-header-h', `${header.offsetHeight}px`);
      };
      publish();
      if (typeof ResizeObserver !== 'undefined') {
        this.headerObserver = new ResizeObserver(publish);
        this.headerObserver.observe(header);
      }
    },
    stripHtml(content) {
      if (!content) {
        return '';
      }

      const parser = new DOMParser();
      const parsed = parser.parseFromString(content, 'text/html');

      return parsed.body.textContent || '';
    },
    onDocumentClick(event) {
      if (!event.target.closest('.storefront-layout__profile')) {
        this.showProfileMenu = false;
      }
    },
    toggleHeaderSearch() {
      this.showHeaderSearch = !this.showHeaderSearch;
    },
    toggleProfileMenu() {
      this.showProfileMenu = !this.showProfileMenu;
    },
    goToProfile() {
      this.showProfileMenu = false;
      router.visit(this.profileHref);
    },
    async logout() {
      const csrfToken = document.head.querySelector('meta[name="csrf-token"]')?.content
        || this.page.props.csrf_token;

      const form = document.createElement('form');
      form.method = 'POST';
      form.action = this.logoutAction;

      const csrfInput = document.createElement('input');
      csrfInput.type = 'hidden';
      csrfInput.name = '_token';
      csrfInput.value = csrfToken;
      form.appendChild(csrfInput);

      document.body.appendChild(form);
      form.submit();
    },
  },
};
</script>

<template>
  <div class="storefront-layout" :class="themeClass">
    <Head :title="title" />

    <header class="storefront-layout__header sticky-top">
      <div class="container">
        <div class="storefront-layout__header-inner">
          <Link :href="brandHref" class="storefront-layout__brand">
            <span class="storefront-layout__brand-icon">
              <i :class="moduleIcon"></i>
            </span>
            <span class="storefront-layout__brand-text d-none d-sm-inline">{{ moduleName }}</span>
          </Link>

          <button
            type="button"
            class="storefront-layout__location"
            @click="$emit('open-location-modal')"
          >
            <i class="ri-map-pin-2-fill"></i>
            <span class="storefront-layout__location-text">{{ locationLabel }}</span>
            <i class="ri-arrow-down-s-line storefront-layout__location-chevron"></i>
          </button>

          <div class="d-none d-lg-block storefront-layout__header-search">
            <slot name="header-search" />
          </div>

          <div class="storefront-layout__actions">
            <ModuleLauncher />

            <button
              v-if="$slots['header-search']"
              type="button"
              class="storefront-layout__icon-btn d-lg-none"
              title="Search"
              @click="toggleHeaderSearch"
            >
              <i class="ri-search-line"></i>
            </button>

            <Link
              v-if="showAccountControls"
              :href="cartHref"
              class="storefront-layout__icon-btn position-relative"
              :class="{ 'is-disabled': !isAuthenticated }"
              :title="isAuthenticated ? 'Your cart' : 'Sign in to view cart'"
              @click="!isAuthenticated && $event.preventDefault()"
            >
              <i class="ri-shopping-bag-3-line"></i>
              <span
                v-if="cartItemCount > 0"
                class="storefront-layout__cart-badge"
              >
                {{ cartItemCount > 99 ? '99+' : cartItemCount }}
              </span>
            </Link>

            <div v-if="showAccountControls && isAuthenticated" class="storefront-layout__profile">
              <button
                type="button"
                class="storefront-layout__profile-btn"
                @click.stop="toggleProfileMenu"
              >
                <img
                  v-if="userAvatar"
                  :src="userAvatar"
                  :alt="userName"
                  class="storefront-layout__avatar"
                />
                <span v-else class="storefront-layout__avatar storefront-layout__avatar--placeholder">
                  <i class="ri-user-3-line"></i>
                </span>
                <span class="d-none d-md-inline storefront-layout__profile-name">{{ userName }}</span>
                <i class="ri-arrow-down-s-line d-none d-md-inline"></i>
              </button>
              <div v-if="showProfileMenu" class="storefront-layout__profile-menu">
                <div class="storefront-layout__profile-menu-header">
                  <div class="fw-semibold">{{ userName }}</div>
                  <div v-if="currentUser?.mobile" class="small text-muted">{{ currentUser.mobile }}</div>
                </div>
                <button type="button" class="storefront-layout__profile-menu-item" @click="goToProfile">
                  <i class="ri-user-settings-line"></i>Profile
                </button>
                <Link :href="ordersHref" class="storefront-layout__profile-menu-item">
                  <i class="ri-file-list-3-line"></i>My Orders
                </Link>
                <div class="storefront-layout__profile-menu-divider"></div>
                <button type="button" class="storefront-layout__profile-menu-item is-danger" @click="logout">
                  <i class="ri-logout-box-r-line"></i>Sign out
                </button>
              </div>
            </div>

            <button
              v-else-if="showAccountControls"
              type="button"
              class="storefront-layout__sign-in-btn"
              @click="$emit('sign-in-requested')"
            >
              Sign in
            </button>
          </div>
        </div>

        <div v-if="showHeaderSearch" class="storefront-layout__mobile-search d-lg-none">
          <slot name="header-search" :compact="true" />
        </div>
      </div>
    </header>

    <main class="flex-grow-1">
      <slot v-if="showLocationGate" name="location-gate" />
      <slot v-else />
    </main>

    <footer v-if="!showLocationGate" class="storefront-layout__footer mt-auto">
      <div class="container">
        <div class="storefront-layout__footer-grid">
          <div class="storefront-layout__footer-brand">
            <img
              v-if="footer.footer_logo_url"
              :src="footer.footer_logo_url"
              alt=""
              class="storefront-layout__footer-logo"
            />
            <div v-else class="storefront-layout__footer-brand-name">
              <i :class="moduleIcon"></i> {{ moduleName }}
            </div>
            <p class="storefront-layout__footer-tagline">{{ footerText }}</p>
          </div>

          <div v-if="footer.quick_links" class="storefront-layout__footer-col">
            <h6 class="storefront-layout__footer-heading">{{ footer.quick_links }}</h6>
            <ul class="storefront-layout__footer-links">
              <li v-if="footer.compliance"><Link href="/compliance">{{ footer.compliance }}</Link></li>
              <li v-if="footer.privacy"><Link href="/privacy">{{ footer.privacy }}</Link></li>
              <li v-if="footer.terms"><Link href="/terms">{{ footer.terms }}</Link></li>
              <li v-if="footer.dmv"><Link href="/dmv">{{ footer.dmv }}</Link></li>
            </ul>
          </div>

          <div v-if="hasUserAppLinks" class="storefront-layout__footer-col">
            <h6 class="storefront-layout__footer-heading">{{ footer.user_app || 'Get the app' }}</h6>
            <div class="storefront-layout__app-links">
              <a
                v-if="footer.user_play_link"
                :href="footer.user_play_link"
                target="_blank"
                rel="noopener noreferrer"
                class="storefront-layout__app-link"
              >
                <i class="ri-google-play-fill"></i>
                <span>{{ footer.user_play || 'Play Store' }}</span>
              </a>
              <a
                v-if="footer.user_apple_link"
                :href="footer.user_apple_link"
                target="_blank"
                rel="noopener noreferrer"
                class="storefront-layout__app-link"
              >
                <i class="ri-apple-fill"></i>
                <span>{{ footer.user_apple || 'App Store' }}</span>
              </a>
            </div>
          </div>
        </div>

        <div v-if="footer.copy_rights" class="storefront-layout__footer-copy">
          {{ footer.copy_rights }}
        </div>
      </div>
    </footer>

    <slot name="modals" />
  </div>
</template>

<style scoped>
.storefront-layout {
  background: var(--storefront-bg);
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  overflow-x: clip;
}

.storefront-layout__header {
  z-index: 1020;
  background: rgba(255, 255, 255, 0.92);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  border-bottom: 1px solid var(--storefront-border);
}

.storefront-layout__header-inner {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.85rem 0;
  flex-wrap: wrap;
}

.storefront-layout__brand {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  text-decoration: none;
  color: var(--storefront-text);
  flex-shrink: 0;
}

.storefront-layout__brand-icon {
  width: 38px;
  height: 38px;
  border-radius: 12px;
  background: linear-gradient(135deg, var(--storefront-primary), var(--storefront-accent, var(--storefront-primary)));
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.15rem;
  box-shadow: var(--storefront-shadow-sm);
}

.storefront-layout__brand-text {
  font-weight: 800;
  font-size: 1.15rem;
  letter-spacing: -0.02em;
}

.storefront-layout__location {
  flex: 1;
  min-width: 160px;
  max-width: 380px;
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.55rem 1rem;
  border: 1px solid var(--storefront-border);
  border-radius: var(--storefront-radius-pill);
  background: var(--storefront-surface);
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--storefront-text);
  cursor: pointer;
  transition: border-color 0.15s ease, box-shadow 0.15s ease;
}

.storefront-layout__location:hover {
  border-color: var(--storefront-primary-soft);
  box-shadow: var(--storefront-shadow-sm);
}

.storefront-layout__location i:first-child {
  color: var(--storefront-primary);
  font-size: 1.1rem;
  flex-shrink: 0;
}

.storefront-layout__location-text {
  flex: 1;
  text-align: left;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.storefront-layout__location-chevron {
  color: var(--storefront-text-muted);
  flex-shrink: 0;
}

.storefront-layout__header-search {
  flex: 1;
  max-width: 400px;
}

.storefront-layout__actions {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  margin-left: auto;
}

.storefront-layout__icon-btn {
  width: 42px;
  height: 42px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  border: 1px solid var(--storefront-border);
  background: var(--storefront-surface);
  color: var(--storefront-text);
  text-decoration: none;
  font-size: 1.15rem;
  transition: background 0.15s ease, border-color 0.15s ease;
  cursor: pointer;
}

.storefront-layout__icon-btn:hover {
  background: var(--storefront-primary-soft);
  border-color: var(--storefront-primary-soft);
  color: var(--storefront-primary);
}

.storefront-layout__icon-btn.is-disabled {
  opacity: 0.55;
  pointer-events: none;
}

.storefront-layout__cart-badge {
  position: absolute;
  top: -4px;
  right: -4px;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: var(--storefront-radius-pill);
  background: var(--storefront-primary);
  color: #fff;
  font-size: 0.65rem;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid #fff;
}

.storefront-layout__sign-in-btn {
  padding: 0.5rem 1.25rem;
  border: none;
  border-radius: var(--storefront-radius-pill);
  background: var(--storefront-primary);
  color: #fff;
  font-size: 0.875rem;
  font-weight: 600;
  cursor: pointer;
  transition: background 0.15s ease;
}

.storefront-layout__sign-in-btn:hover {
  background: var(--storefront-primary-dark);
}

.storefront-layout__profile {
  position: relative;
}

.storefront-layout__profile-btn {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.35rem 0.75rem 0.35rem 0.35rem;
  border: 1px solid var(--storefront-border);
  border-radius: var(--storefront-radius-pill);
  background: var(--storefront-surface);
  font-size: 0.875rem;
  font-weight: 500;
  color: var(--storefront-text);
  cursor: pointer;
  max-width: 200px;
  transition: border-color 0.15s ease;
}

.storefront-layout__profile-btn:hover {
  border-color: var(--storefront-primary-soft);
}

.storefront-layout__profile-name {
  max-width: 100px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.storefront-layout__avatar {
  width: 32px;
  height: 32px;
  border-radius: 50%;
  object-fit: cover;
  flex-shrink: 0;
}

.storefront-layout__avatar--placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--storefront-primary-soft);
  color: var(--storefront-primary);
}

.storefront-layout__profile-menu {
  position: absolute;
  right: 0;
  top: calc(100% + 0.5rem);
  min-width: 220px;
  background: var(--storefront-surface);
  border-radius: var(--storefront-radius-md);
  box-shadow: var(--storefront-shadow-lg);
  border: 1px solid var(--storefront-border);
  overflow: hidden;
  z-index: 1030;
}

.storefront-layout__profile-menu-header {
  padding: 0.85rem 1rem;
  border-bottom: 1px solid var(--storefront-border);
}

.storefront-layout__profile-menu-item {
  display: flex;
  align-items: center;
  gap: 0.6rem;
  width: 100%;
  padding: 0.7rem 1rem;
  border: none;
  background: none;
  font-size: 0.875rem;
  color: var(--storefront-text);
  text-decoration: none;
  cursor: pointer;
  transition: background 0.12s ease;
}

.storefront-layout__profile-menu-item:hover {
  background: rgba(15, 23, 42, 0.04);
}

.storefront-layout__profile-menu-item.is-danger {
  color: var(--storefront-primary);
}

.storefront-layout__profile-menu-divider {
  height: 1px;
  background: var(--storefront-border, rgba(15, 23, 42, 0.08));
  margin: 0.25rem 0;
}

.storefront-layout__mobile-search {
  padding-bottom: 0.85rem;
}

.storefront-layout__footer {
  background: var(--storefront-text);
  color: rgba(255, 255, 255, 0.75);
  padding: 3rem 0 0;
}

.storefront-layout__footer-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 2rem;
  padding-bottom: 2rem;
}

@media (min-width: 768px) {
  .storefront-layout__footer-grid {
    grid-template-columns: 2fr 1fr 1fr;
  }
}

.storefront-layout__footer-brand-name {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 1.25rem;
  font-weight: 700;
  color: #fff;
  margin-bottom: 0.75rem;
}

.storefront-layout__footer-logo {
  max-height: 40px;
  width: auto;
  margin-bottom: 0.75rem;
  filter: brightness(0) invert(1);
}

.storefront-layout__footer-tagline {
  font-size: 0.875rem;
  line-height: 1.6;
  margin: 0;
  max-width: 360px;
}

.storefront-layout__footer-heading {
  font-size: 0.8rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: rgba(255, 255, 255, 0.5);
  margin-bottom: 1rem;
}

.storefront-layout__footer-links {
  list-style: none;
  padding: 0;
  margin: 0;
}

.storefront-layout__footer-links li {
  margin-bottom: 0.5rem;
}

.storefront-layout__footer-links a {
  color: rgba(255, 255, 255, 0.75);
  text-decoration: none;
  font-size: 0.875rem;
  transition: color 0.15s ease;
}

.storefront-layout__footer-links a:hover {
  color: #fff;
}

.storefront-layout__app-links {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.storefront-layout__app-link {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.6rem 1rem;
  border: 1px solid rgba(255, 255, 255, 0.2);
  border-radius: var(--storefront-radius-sm);
  color: #fff;
  text-decoration: none;
  font-size: 0.875rem;
  font-weight: 500;
  transition: background 0.15s ease;
  width: fit-content;
}

.storefront-layout__app-link:hover {
  background: rgba(255, 255, 255, 0.1);
  color: #fff;
}

.storefront-layout__footer-copy {
  text-align: center;
  padding: 1.25rem 0;
  border-top: 1px solid rgba(255, 255, 255, 0.1);
  font-size: 0.8rem;
  color: rgba(255, 255, 255, 0.45);
}
</style>
