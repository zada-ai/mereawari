<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { ref, computed, onMounted, watch, nextTick } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpDataTable from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpDataTable.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpBadge from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpModal from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpModal.vue';
import SpFormField from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormField.vue';
import SpSwitch from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

const BASE = '/pharmacy-delivery/store/team';

const columns = [
  { key: 'name', label: 'Name' },
  { key: 'email', label: 'Email' },
  { key: 'role', label: 'Role' },
  { key: 'branches', label: 'Branches' },
  { key: 'status', label: 'Status' },
  { key: 'last_login_at', label: 'Last login' },
  { key: 'action', label: 'Actions' },
];

export default {
  components: {
    PharmacyStorePortalLayout,
    SpListPageTemplate,
    SpDataTable,
    SpButton,
    SpBadge,
    SpModal,
    SpFormField,
    SpSwitch,
    SpAlert,
  },
  props: {
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const staff = ref([]);
    const roles = ref([]);
    const branches = ref([]);
    const loading = ref(true);
    const loadError = ref('');
    const modalOpen = ref(false);
    const saving = ref(false);
    const editing = ref(null);
    const form = ref({
      name: '',
      email: '',
      mobile: '',
      password: '',
      role: 'branch_manager',
      branch_ids: [],
      active: true,
    });

    const isBranchManager = computed(() => form.value.role === 'branch_manager');

    const loadMeta = async () => {
      const { data } = await axios.get(`${BASE}/meta`);
      roles.value = data.roles || [];
      branches.value = data.branches || [];
      if (!form.value.role && roles.value.length) {
        form.value.role = roles.value[0].value;
      }
    };

    const loadStaff = async () => {
      const { data } = await axios.get(`${BASE}/list`);
      staff.value = data.staff || [];
    };

    const refresh = async () => {
      loading.value = true;
      loadError.value = '';
      try {
        await Promise.all([loadMeta(), loadStaff()]);
      } catch (error) {
        loadError.value = error.response?.data?.message
          || error.response?.data?.alertMessage
          || 'Unable to load team members. Please refresh the page.';
      } finally {
        loading.value = false;
      }
    };

    const resetForm = () => {
      form.value = {
        name: '',
        email: '',
        mobile: '',
        password: '',
        role: roles.value[0]?.value || 'branch_manager',
        branch_ids: [],
        active: true,
      };
      editing.value = null;
    };

    const openCreate = async () => {
      resetForm();
      modalOpen.value = true;
      await nextTick();
      if (!roles.value.length || !branches.value.length) {
        try {
          await loadMeta();
        } catch {
          // Keep modal open; save will surface errors if needed.
        }
      }
    };

    const openEdit = (member) => {
      editing.value = member;
      form.value = {
        name: member.name || '',
        email: member.email || '',
        mobile: member.phone || '',
        password: '',
        role: member.role || roles.value[0]?.value || 'branch_manager',
        branch_ids: (member.branches || []).map((b) => b.id),
        active: member.active,
      };
      modalOpen.value = true;
    };

    const closeModal = () => {
      modalOpen.value = false;
      resetForm();
    };

    watch(modalOpen, (open) => {
      if (!open) {
        resetForm();
      }
    });

    const branchSelected = (branchId) => form.value.branch_ids.includes(Number(branchId));

    const toggleBranch = (branchId) => {
      const id = Number(branchId);
      const ids = [...form.value.branch_ids];

      if (isBranchManager.value) {
        form.value.branch_ids = ids.includes(id) ? [] : [id];
        return;
      }

      form.value.branch_ids = ids.includes(id)
        ? ids.filter((item) => item !== id)
        : [...ids, id];
    };

    const saveStaff = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      if (!form.value.branch_ids.length) {
        Swal.fire('Error', 'Assign at least one branch.', 'error');
        return;
      }

      saving.value = true;
      try {
        const payload = { ...form.value };
        if (editing.value && !payload.password) {
          delete payload.password;
        }

        if (editing.value) {
          await axios.post(`${BASE}/update/${editing.value.id}`, payload);
          Swal.fire('Saved', 'Team member updated.', 'success');
        } else {
          await axios.post(`${BASE}/store`, payload);
          Swal.fire('Saved', 'Team member added.', 'success');
        }

        closeModal();
        await loadStaff();
      } catch (error) {
        const message = error.response?.data?.message
          || Object.values(error.response?.data?.errors || {}).flat().join(' ')
          || 'Failed to save team member';
        Swal.fire('Error', message, 'error');
      } finally {
        saving.value = false;
      }
    };

    const deactivateStaff = async (member) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title: 'Deactivate team member?',
        text: `${member.name} will no longer be able to sign in.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Deactivate',
      });

      if (!result.isConfirmed) return;

      try {
        await axios.post(`${BASE}/deactivate/${member.id}`);
        Swal.fire('Done', 'Team member deactivated.', 'success');
        await loadStaff();
      } catch {
        Swal.fire('Error', 'Failed to deactivate team member', 'error');
      }
    };

    const formatBranches = (member) => (member.branches || []).map((b) => b.name).join(', ') || '—';

    const formatLastLogin = (value) => {
      if (!value) return 'Never';
      return new Date(value).toLocaleString();
    };

    watch(
      () => form.value.role,
      (role) => {
        if (role === 'branch_manager' && form.value.branch_ids.length > 1) {
          form.value.branch_ids = form.value.branch_ids.slice(0, 1);
        }
      },
    );

    onMounted(refresh);

    return {
      columns,
      staff,
      roles,
      branches,
      loading,
      loadError,
      modalOpen,
      saving,
      editing,
      form,
      isBranchManager,
      openCreate,
      openEdit,
      closeModal,
      branchSelected,
      toggleBranch,
      saveStaff,
      deactivateStaff,
      formatBranches,
      formatLastLogin,
      refresh,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout title="Team" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate
      title="Portal staff"
      subtitle="Invite branch managers, area managers, and orders staff to your store portal"
    >
      <template #actions>
        <SpButton
          type="button"
          variant="primary"
          size="sm"
          class="fd-team-add-btn"
          @click="openCreate"
        >
          <i class="ri-user-add-line me-1" aria-hidden="true" />
          Add team member
        </SpButton>
      </template>

      <SpAlert v-if="loadError" variant="danger" title="Could not load team" class="mb-3">
        {{ loadError }}
        <template #actions>
          <SpButton type="button" variant="secondary" size="sm" @click="refresh">Retry</SpButton>
        </template>
      </SpAlert>

      <SpDataTable
        :columns="columns"
        :rows="staff"
        :loading="loading"
        empty-title="No team members yet"
        empty-description="Add your first team member to grant portal access."
        empty-action-label="Add team member"
        @empty-action="openCreate"
      >
        <template #cell-role="{ row }">
          <SpBadge variant="neutral">{{ row.role_label }}</SpBadge>
        </template>
        <template #cell-branches="{ row }">{{ formatBranches(row) }}</template>
        <template #cell-status="{ row }">
          <SpBadge :variant="row.active ? 'success' : 'neutral'">
            {{ row.active ? 'Active' : 'Inactive' }}
          </SpBadge>
        </template>
        <template #cell-last_login_at="{ row }">
          <span class="sp-caption">{{ formatLastLogin(row.last_login_at) }}</span>
        </template>
        <template #cell-action="{ row }">
          <div class="d-flex flex-wrap gap-2">
            <SpButton type="button" variant="secondary" size="sm" @click="openEdit(row)">Edit</SpButton>
            <SpButton
              v-if="row.active"
              type="button"
              variant="danger"
              size="sm"
              @click="deactivateStaff(row)"
            >
              Deactivate
            </SpButton>
          </div>
        </template>
        <template #card-actions="{ row }">
          <div class="d-flex flex-wrap gap-2 mt-2">
            <SpButton type="button" variant="secondary" size="sm" @click="openEdit(row)">Edit</SpButton>
            <SpButton
              v-if="row.active"
              type="button"
              variant="danger"
              size="sm"
              @click="deactivateStaff(row)"
            >
              Deactivate
            </SpButton>
          </div>
        </template>
      </SpDataTable>
    </SpListPageTemplate>

    <SpModal
      v-model="modalOpen"
      :title="editing ? 'Edit team member' : 'Add team member'"
      size="lg"
    >
      <div class="row g-3">
        <div class="col-md-6">
          <SpFormField label="Name" required>
            <input v-model="form.name" type="text" class="sp-input" autocomplete="name" required />
          </SpFormField>
        </div>
        <div class="col-md-6">
          <SpFormField label="Email" required>
            <input
              v-model="form.email"
              type="email"
              class="sp-input"
              autocomplete="email"
              :readonly="Boolean(editing)"
              required
            />
          </SpFormField>
        </div>
        <div class="col-md-6">
          <SpFormField label="Mobile">
            <input v-model="form.mobile" type="text" class="sp-input" autocomplete="tel" />
          </SpFormField>
        </div>
        <div class="col-md-6">
          <SpFormField label="Role" required>
            <select v-model="form.role" class="sp-select">
              <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
            </select>
          </SpFormField>
        </div>
        <div class="col-md-6">
          <SpFormField :label="editing ? 'New password (optional)' : 'Password'" :required="!editing">
            <input
              v-model="form.password"
              type="password"
              class="sp-input"
              autocomplete="new-password"
              :required="!editing"
            />
          </SpFormField>
        </div>
        <div v-if="editing" class="col-md-6 d-flex align-items-end">
          <SpSwitch v-model="form.active" label="Active" />
        </div>
        <div class="col-12">
          <SpFormField label="Assigned branches" required>
            <div v-if="!branches.length" class="sp-caption text-warning">
              No branches available for assignment. Approve at least one branch first.
            </div>
            <div v-else class="fd-team-branch-picker">
              <SpButton
                v-for="branch in branches"
                :key="branch.id"
                type="button"
                size="sm"
                :variant="branchSelected(branch.id) ? 'primary' : 'secondary'"
                @click="toggleBranch(branch.id)"
              >
                {{ branch.name }}
              </SpButton>
            </div>
            <p v-if="isBranchManager" class="sp-caption mb-0 mt-2">
              Branch managers can be assigned to one branch only.
            </p>
          </SpFormField>
        </div>
      </div>

      <template #footer>
        <SpButton type="button" variant="secondary" :disabled="saving" @click="closeModal">Cancel</SpButton>
        <SpButton type="button" variant="primary" :loading="saving" :disabled="saving" @click="saveStaff">
          {{ saving ? 'Saving…' : 'Save' }}
        </SpButton>
      </template>
    </SpModal>
  </PharmacyStorePortalLayout>
</template>

<style scoped>
.fd-team-add-btn {
  white-space: nowrap;
  flex-shrink: 0;
}

.fd-team-branch-picker {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  max-height: 220px;
  overflow-y: auto;
  padding: 12px;
  border: 1px solid rgba(15, 23, 42, 0.08);
  border-radius: 12px;
  background: #f8fafc;
}
</style>
