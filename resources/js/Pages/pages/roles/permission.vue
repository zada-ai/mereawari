<template>
  <Layout>
    <Head :title="$t('permissions') || 'Permissions'" />
    <PageHeader :title="$t('permissions') || 'Permissions'" :pageTitle="$t('roles') || 'Roles'" pageLink="/roles" />

    <BRow class="role-permission-page">
      <BCol lg="12">
        <!-- Sticky toolbar -->
        <BCard no-body class="role-permission-toolbar mb-3">
          <BCardBody class="py-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
              <div class="min-w-0">
                <div class="text-muted text-uppercase rp-kicker">{{ $t('role') }}</div>
                <h3 class="mb-1 rp-role-name text-truncate">{{ role.name }}</h3>
                <div class="d-flex flex-wrap align-items-center gap-2">
                  <span class="badge bg-primary-subtle text-primary">
                    {{ selectedCount }} / {{ permissions.length }} {{ $t('selected') || 'selected' }}
                  </span>
                  <span class="badge bg-success-subtle text-success" v-if="selectedCount === permissions.length && permissions.length">
                    {{ $t('all_selected') || 'All selected' }}
                  </span>
                </div>
              </div>

              <div class="d-flex flex-wrap align-items-center gap-2">
                <Link href="/roles" class="btn btn-secondary btn-sm">
                  <i class="ri-arrow-left-line me-1"></i>{{ $t('back') }}
                </Link>
                <button type="button" class="btn btn-outline-primary btn-sm" @click="selectAll" :disabled="!permissions.length">
                  <i class="ri-checkbox-multiple-line me-1"></i>{{ $t('select_all') || 'Select all' }}
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="clearAll" :disabled="!selectedCount">
                  <i class="ri-checkbox-blank-line me-1"></i>{{ $t('clear_all') || 'Clear all' }}
                </button>
                <button
                  type="button"
                  class="btn btn-primary btn-sm"
                  :disabled="saving"
                  @click="savePermissions"
                >
                  <span v-if="saving" class="spinner-border spinner-border-sm me-1" role="status"></span>
                  <i v-else class="ri-save-line me-1"></i>
                  {{ permissionRole.length === 0 ? ($t('save_permissions') || 'Save permissions') : ($t('update_permissions') || 'Update permissions') }}
                </button>
              </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
              <div class="rp-search flex-grow-1">
                <i class="ri-search-line rp-search-icon"></i>
                <input
                  v-model="searchQuery"
                  type="search"
                  class="form-control"
                  :placeholder="$t('search_permissions') || 'Search menus or permissions…'"
                />
                <button
                  v-if="searchQuery"
                  type="button"
                  class="btn btn-sm rp-search-clear"
                  @click="searchQuery = ''"
                  :aria-label="$t('clear') || 'Clear'"
                >
                  <i class="ri-close-line"></i>
                </button>
              </div>
              <button type="button" class="btn btn-ghost btn-sm" @click="expandAll">
                <i class="ri-arrow-down-s-line me-1"></i>{{ $t('expand_all') || 'Expand all' }}
              </button>
              <button type="button" class="btn btn-ghost btn-sm" @click="collapseAll">
                <i class="ri-arrow-up-s-line me-1"></i>{{ $t('collapse_all') || 'Collapse all' }}
              </button>
            </div>
          </BCardBody>
        </BCard>

        <div v-if="!filteredGroups.length" class="rp-empty text-center py-5">
          <i class="ri-shield-keyhole-line rp-empty-icon"></i>
          <p class="text-muted mb-0">{{ $t('no_permissions_found') || 'No permissions match your search.' }}</p>
        </div>

        <div class="rp-groups">
          <section
            v-for="group in filteredGroups"
            :key="group.mainMenu"
            class="rp-group"
            :class="{ 'is-open': isGroupOpen(group.mainMenu), 'is-complete': groupState(group) === 'all' }"
          >
            <header class="rp-group-header" @click="toggleGroup(group.mainMenu)">
              <div class="d-flex align-items-center gap-3 min-w-0" @click.stop>
                <div class="form-check mb-0">
                  <input
                    class="form-check-input"
                    type="checkbox"
                    :id="`menu-${group.mainMenu}`"
                    :checked="groupState(group) === 'all'"
                    :ref="(el) => setIndeterminate(el, group)"
                    @change="toggleMenuGroup(group)"
                  />
                </div>
                <button
                  type="button"
                  class="rp-group-toggle btn btn-link text-decoration-none p-0 text-start min-w-0"
                  @click="toggleGroup(group.mainMenu)"
                >
                  <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="rp-group-title text-truncate">{{ formatLabel(group.mainMenu) }}</span>
                    <BBadge
                      v-if="isAddonMenu(group)"
                      variant="danger"
                      class="text-uppercase"
                    >{{ $t('addon') }}</BBadge>
                  </div>
                  <div class="rp-group-meta text-muted">
                    {{ groupSelectedCount(group) }} / {{ group.permissions.length }}
                    {{ $t('permissions') || 'permissions' }}
                  </div>
                </button>
              </div>
              <div class="d-flex align-items-center gap-2">
                <span
                  class="rp-progress"
                  :title="`${groupSelectedCount(group)} / ${group.permissions.length}`"
                >
                  <span
                    class="rp-progress-bar"
                    :style="{ width: groupProgress(group) + '%' }"
                  ></span>
                </span>
                <i
                  class="ri-arrow-down-s-line rp-chevron"
                  :class="{ rotated: isGroupOpen(group.mainMenu) }"
                ></i>
              </div>
            </header>

            <div v-show="isGroupOpen(group.mainMenu)" class="rp-group-body">
              <div class="rp-permission-grid">
                <label
                  v-for="permission in group.permissions"
                  :key="permission.id"
                  class="rp-permission-chip"
                  :class="{ active: isChecked(permission.slug) }"
                  :for="`perm-${permission.id}`"
                >
                  <input
                    class="form-check-input"
                    type="checkbox"
                    :id="`perm-${permission.id}`"
                    :checked="isChecked(permission.slug)"
                    @change="toggleSlug(permission.slug)"
                  />
                  <span class="rp-permission-copy">
                    <span class="rp-permission-name">{{ formatLabel(permission.slug) }}</span>
                    <span class="rp-permission-slug">{{ permission.slug }}</span>
                  </span>
                </label>
              </div>
            </div>
          </section>
        </div>

        <!-- Sticky bottom save -->
        <div class="rp-sticky-save">
          <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
            <div class="text-muted small">
              <strong class="text-body">{{ selectedCount }}</strong>
              {{ $t('permissions_selected') || 'permissions selected for' }}
              <strong class="text-body">{{ role.name }}</strong>
            </div>
            <button
              type="button"
              class="btn btn-primary"
              :disabled="saving"
              @click="savePermissions"
            >
              <span v-if="saving" class="spinner-border spinner-border-sm me-1" role="status"></span>
              {{ permissionRole.length === 0 ? ($t('save_permissions') || 'Save permissions') : ($t('update_permissions') || 'Update permissions') }}
            </button>
          </div>
        </div>
      </BCol>
    </BRow>

    <div
      v-if="successMessage"
      class="custom-alert alert alert-success alert-border-left fade show"
      role="alert"
      id="alertMsg"
    >
      <div class="alert-content">
        <i class="ri-checkbox-circle-line me-3 align-middle"></i>
        <strong>Success</strong> — {{ successMessage }}
        <button
          type="button"
          class="btn-close btn-close-success"
          @click="dismissMessage"
          aria-label="Close Success Message"
        ></button>
        <div class="progress-container">
          <div class="progress-bar" :style="{ width: progressWidth + '%' }"></div>
        </div>
      </div>
    </div>
  </Layout>
</template>

<script>
import { defineComponent, ref, computed, onMounted, nextTick, watch } from 'vue';
import { Link, Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';

export default defineComponent({
  components: {
    Layout,
    PageHeader,
    Link,
    Head,
  },
  props: {
    role: Object,
    permissions: Array,
    permissionRole: Array,
  },
  setup(props) {
    const checkedPermissions = ref(new Set());
    const openGroups = ref(new Set());
    const searchQuery = ref('');
    const saving = ref(false);
    const successMessage = ref('');
    const progressWidth = ref(100);
    const menuCheckboxEls = new Map();
    let dismissTimer = null;
    let progressTimer = null;

    const bumpSet = (setRef) => {
      setRef.value = new Set(setRef.value);
    };

    const selectedCount = computed(() => checkedPermissions.value.size);

    const groupedPermissions = computed(() => {
      const map = new Map();
      (props.permissions || []).forEach((permission) => {
        const key = permission.main_menu || 'Other';
        if (!map.has(key)) {
          map.set(key, []);
        }
        map.get(key).push(permission);
      });
      return Array.from(map.entries()).map(([mainMenu, permissions]) => ({
        mainMenu,
        permissions,
      }));
    });

    const filteredGroups = computed(() => {
      const q = searchQuery.value.trim().toLowerCase();
      if (!q) {
        return groupedPermissions.value;
      }
      return groupedPermissions.value
        .map((group) => {
          const menuMatch = String(group.mainMenu).toLowerCase().includes(q);
          const permissions = menuMatch
            ? group.permissions
            : group.permissions.filter(
                (p) =>
                  String(p.slug || '').toLowerCase().includes(q) ||
                  String(p.name || '').toLowerCase().includes(q)
              );
          return { ...group, permissions };
        })
        .filter((group) => group.permissions.length > 0);
    });

    const formatLabel = (value) => {
      if (!value) return '';
      return String(value)
        .replace(/[_-]+/g, ' ')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/\b\w/g, (c) => c.toUpperCase());
    };

    const isAddonMenu = (group) => {
      const hay = `${group.mainMenu} ${group.permissions.map((p) => p.name || p.slug).join(' ')}`.toLowerCase();
      return ['agent', 'franchise', 'wallet', 'manage-franchise', 'franchise-owner'].some((p) =>
        hay.includes(p)
      );
    };

    const isChecked = (slug) => checkedPermissions.value.has(slug);

    const groupSelectedCount = (group) =>
      group.permissions.filter((p) => checkedPermissions.value.has(p.slug)).length;

    const groupState = (group) => {
      const total = group.permissions.length;
      const selected = groupSelectedCount(group);
      if (!total || selected === 0) return 'none';
      if (selected === total) return 'all';
      return 'partial';
    };

    const groupProgress = (group) => {
      if (!group.permissions.length) return 0;
      return Math.round((groupSelectedCount(group) / group.permissions.length) * 100);
    };

    const setIndeterminate = (el, group) => {
      if (!el) {
        menuCheckboxEls.delete(group.mainMenu);
        return;
      }
      menuCheckboxEls.set(group.mainMenu, el);
      el.indeterminate = groupState(group) === 'partial';
    };

    const refreshIndeterminate = async () => {
      await nextTick();
      filteredGroups.value.forEach((group) => {
        const el = menuCheckboxEls.get(group.mainMenu);
        if (el) {
          el.indeterminate = groupState(group) === 'partial';
        }
      });
    };

    const isGroupOpen = (mainMenu) => openGroups.value.has(mainMenu);

    const toggleGroup = (mainMenu) => {
      if (openGroups.value.has(mainMenu)) {
        openGroups.value.delete(mainMenu);
      } else {
        openGroups.value.add(mainMenu);
      }
      bumpSet(openGroups);
    };

    const expandAll = () => {
      openGroups.value = new Set(filteredGroups.value.map((g) => g.mainMenu));
    };

    const collapseAll = () => {
      openGroups.value = new Set();
    };

    const toggleMenuGroup = (group) => {
      const items = group.permissions || [];
      const allSelected =
        items.length > 0 && items.every((permission) => checkedPermissions.value.has(permission.slug));
      if (allSelected) {
        items.forEach((permission) => checkedPermissions.value.delete(permission.slug));
      } else {
        items.forEach((permission) => checkedPermissions.value.add(permission.slug));
      }
      bumpSet(checkedPermissions);
    };

    const toggleSlug = (slug) => {
      if (checkedPermissions.value.has(slug)) {
        checkedPermissions.value.delete(slug);
      } else {
        checkedPermissions.value.add(slug);
      }
      bumpSet(checkedPermissions);
    };

    const selectAll = () => {
      checkedPermissions.value = new Set((props.permissions || []).map((p) => p.slug));
    };

    const clearAll = () => {
      checkedPermissions.value = new Set();
    };

    const dismissMessage = () => {
      successMessage.value = '';
      progressWidth.value = 0;
      if (dismissTimer) clearTimeout(dismissTimer);
      if (progressTimer) clearInterval(progressTimer);
    };

    const savePermissions = () => {
      saving.value = true;
      const payload = {
        permissions: Array.from(checkedPermissions.value),
      };

      axios
        .post(`/permissions/${props.role.id}`, payload)
        .then((response) => {
          if (response.status >= 200 && response.status < 300) {
            successMessage.value = response.data.message;
            progressWidth.value = 100;
            if (progressTimer) clearInterval(progressTimer);
            if (dismissTimer) clearTimeout(dismissTimer);
            progressTimer = setInterval(() => {
              progressWidth.value -= 2;
              if (progressWidth.value <= 0) {
                clearInterval(progressTimer);
              }
            }, 40);
            dismissTimer = setTimeout(() => {
              dismissMessage();
            }, 2000);
          }
        })
        .catch((error) => {
          console.error(error);
        })
        .finally(() => {
          saving.value = false;
        });
    };

    onMounted(() => {
      if (props.permissionRole && props.permissionRole.length > 0) {
        checkedPermissions.value = new Set(props.permissionRole.map((p) => p.slug));
      }
      // Open first few groups by default for discoverability
      const menus = groupedPermissions.value.map((g) => g.mainMenu);
      openGroups.value = new Set(menus.slice(0, 3));
    });

    watch(searchQuery, async (q) => {
      if (q.trim()) {
        await nextTick();
        openGroups.value = new Set(filteredGroups.value.map((g) => g.mainMenu));
      }
      refreshIndeterminate();
    });

    watch(checkedPermissions, () => {
      refreshIndeterminate();
    });

    return {
      checkedPermissions,
      searchQuery,
      saving,
      successMessage,
      progressWidth,
      selectedCount,
      filteredGroups,
      formatLabel,
      isAddonMenu,
      isChecked,
      groupSelectedCount,
      groupState,
      groupProgress,
      setIndeterminate,
      isGroupOpen,
      toggleGroup,
      expandAll,
      collapseAll,
      toggleSlug,
      toggleMenuGroup,
      selectAll,
      clearAll,
      savePermissions,
      dismissMessage,
    };
  },
});
</script>

<style scoped>
.role-permission-page {
  padding-bottom: 5.5rem;
}

.role-permission-toolbar {
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 14px;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
  position: sticky;
  top: 72px;
  z-index: 20;
  background: #fff;
}

.rp-kicker {
  font-size: 0.6875rem;
  letter-spacing: 0.06em;
  font-weight: 600;
}

.rp-role-name {
  font-size: 1.375rem;
  font-weight: 600;
  letter-spacing: -0.02em;
  color: #0f172a;
}

.rp-search {
  position: relative;
  max-width: 420px;
  min-width: 220px;
}

.rp-search-icon {
  position: absolute;
  left: 12px;
  top: 50%;
  transform: translateY(-50%);
  color: #94a3b8;
  font-size: 1rem;
  pointer-events: none;
}

.rp-search .form-control {
  padding-left: 2.25rem;
  padding-right: 2.25rem;
  height: 40px;
  border-radius: 12px;
  border-color: rgba(15, 23, 42, 0.12);
}

.rp-search .form-control:focus {
  border-color: #3b4b7a;
  box-shadow: 0 0 0 3px rgba(59, 75, 122, 0.12);
}

.rp-search-clear {
  position: absolute;
  right: 6px;
  top: 50%;
  transform: translateY(-50%);
  color: #94a3b8;
  border: none;
  background: transparent;
}

.rp-groups {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.rp-group {
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
  overflow: hidden;
  transition: border-color 150ms ease, box-shadow 200ms ease;
}

.rp-group.is-open {
  box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06);
}

.rp-group.is-complete {
  border-color: rgba(22, 163, 74, 0.25);
}

.rp-group-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 14px 16px;
  cursor: pointer;
  background: #f8fafc;
  transition: background-color 150ms ease;
}

.rp-group-header:hover {
  background: #f1f5f9;
}

.rp-group-toggle {
  color: inherit;
}

.rp-group-title {
  font-size: 0.9375rem;
  font-weight: 600;
  color: #0f172a;
  letter-spacing: -0.015em;
}

.rp-group-meta {
  font-size: 0.75rem;
  margin-top: 2px;
}

.rp-progress {
  width: 72px;
  height: 6px;
  border-radius: 999px;
  background: rgba(15, 23, 42, 0.08);
  overflow: hidden;
}

.rp-progress-bar {
  display: block;
  height: 100%;
  background: #3b4b7a;
  border-radius: inherit;
  transition: width 200ms ease;
}

.rp-group.is-complete .rp-progress-bar {
  background: #16a34a;
}

.rp-chevron {
  font-size: 1.25rem;
  color: #64748b;
  transition: transform 200ms ease;
}

.rp-chevron.rotated {
  transform: rotate(180deg);
}

.rp-group-body {
  padding: 12px 16px 16px;
  border-top: 1px solid rgba(15, 23, 42, 0.06);
}

.rp-permission-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap: 10px;
}

.rp-permission-chip {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  margin: 0;
  padding: 12px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 12px;
  background: #fff;
  cursor: pointer;
  transition: border-color 150ms ease, background-color 150ms ease,
    box-shadow 150ms ease, transform 150ms ease;
}

.rp-permission-chip:hover {
  border-color: rgba(59, 75, 122, 0.28);
  background: #f8fafc;
}

.rp-permission-chip.active {
  border-color: rgba(59, 75, 122, 0.35);
  background: rgba(59, 75, 122, 0.08);
  box-shadow: inset 0 0 0 1px rgba(59, 75, 122, 0.08);
}

.rp-permission-chip .form-check-input {
  margin-top: 2px;
  flex-shrink: 0;
  cursor: pointer;
}

.rp-permission-chip .form-check-input:checked {
  background-color: #3b4b7a;
  border-color: #3b4b7a;
}

.rp-permission-copy {
  display: flex;
  flex-direction: column;
  min-width: 0;
  gap: 2px;
}

.rp-permission-name {
  font-size: 0.8125rem;
  font-weight: 500;
  color: #0f172a;
  line-height: 1.3;
}

.btn-ghost {
  border: none;
  background: transparent;
  color: #64748b;
  border-radius: 10px;
}

.btn-ghost:hover {
  background: #f8fafc;
  color: #0f172a;
}

.rp-permission-slug {
  font-size: 0.6875rem;
  color: #94a3b8;
  word-break: break-all;
}

.rp-empty {
  border: 1px dashed rgba(15, 23, 42, 0.12);
  border-radius: 14px;
  background: #fff;
}

.rp-empty-icon {
  font-size: 2rem;
  color: #94a3b8;
  display: block;
  margin-bottom: 0.5rem;
}

.rp-sticky-save {
  position: fixed;
  left: 50%;
  bottom: 20px;
  transform: translateX(-50%);
  z-index: 1030;
  width: min(720px, calc(100% - 2rem));
  padding: 12px 16px;
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.92);
  border: 1px solid rgba(15, 23, 42, 0.08);
  box-shadow: 0 12px 32px rgba(15, 23, 42, 0.12);
  backdrop-filter: blur(10px);
}

.custom-alert {
  max-width: 420px;
  position: fixed;
  top: 90px;
  right: 20px;
  z-index: 1040;
  border-radius: 12px;
  box-shadow: 0 8px 24px rgba(15, 23, 42, 0.12);
}

.rtl .custom-alert {
  right: auto;
  left: 20px;
}

.progress-container {
  position: relative;
  height: 4px;
  background-color: #e9ecef;
  margin-top: 10px;
  border-radius: 2px;
  overflow: hidden;
}

.progress-bar {
  height: 100%;
  background-color: #16a34a;
  transition: width 0.05s ease;
}

@media (max-width: 767.98px) {
  .role-permission-toolbar {
    position: static;
  }

  .rp-permission-grid {
    grid-template-columns: 1fr;
  }

  .rp-sticky-save {
    width: calc(100% - 1.5rem);
    bottom: 12px;
  }
}
</style>
