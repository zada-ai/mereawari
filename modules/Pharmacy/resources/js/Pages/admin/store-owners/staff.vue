<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed, onMounted, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    owner: Object,
    app_for: String,
  },
  setup(props) {
    const staff = ref([]);
    const roles = ref([]);
    const branches = ref([]);
    const loading = ref(true);
    const modalOpen = ref(false);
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

    const base = computed(() => `/pharmacy-delivery/admin/store-owners/${props.owner.id}/staff`);
    const isBranchManager = computed(() => form.value.role === 'branch_manager');

    const loadMeta = async () => {
      const { data } = await axios.get(`${base.value}/meta`);
      roles.value = data.roles || [];
      branches.value = data.branches || [];
    };

    const loadStaff = async () => {
      loading.value = true;
      try {
        const { data } = await axios.get(`${base.value}/list`);
        staff.value = data.staff || [];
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
        role: 'branch_manager',
        branch_ids: [],
        active: true,
      };
      editing.value = null;
    };

    const openCreate = () => {
      resetForm();
      modalOpen.value = true;
    };

    const openEdit = (member) => {
      editing.value = member;
      form.value = {
        name: member.name || '',
        email: member.email || '',
        mobile: member.phone || '',
        password: '',
        role: member.role,
        branch_ids: (member.branches || []).map((b) => b.id),
        active: member.active,
      };
      modalOpen.value = true;
    };

    const closeModal = () => {
      modalOpen.value = false;
      resetForm();
    };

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

      try {
        const payload = { ...form.value };
        if (editing.value && !payload.password) {
          delete payload.password;
        }

        if (editing.value) {
          await axios.post(`${base.value}/update/${editing.value.id}`, payload);
          Swal.fire('Saved', 'Staff member updated.', 'success');
        } else {
          await axios.post(`${base.value}/store`, payload);
          Swal.fire('Saved', 'Staff member added.', 'success');
        }

        closeModal();
        await loadStaff();
      } catch (error) {
        const message = error.response?.data?.message
          || Object.values(error.response?.data?.errors || {}).flat().join(' ')
          || 'Failed to save staff member';
        Swal.fire('Error', message, 'error');
      }
    };

    const deactivateStaff = async (member) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      const result = await Swal.fire({
        title: 'Deactivate staff member?',
        text: `${member.name} will no longer be able to sign in.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Deactivate',
      });

      if (!result.isConfirmed) return;

      try {
        await axios.post(`${base.value}/deactivate/${member.id}`);
        Swal.fire('Done', 'Staff member deactivated.', 'success');
        await loadStaff();
      } catch {
        Swal.fire('Error', 'Failed to deactivate staff member', 'error');
      }
    };

    const formatBranches = (member) => (member.branches || []).map((b) => b.name).join(', ') || '—';

    watch(
      () => form.value.role,
      (role) => {
        if (role === 'branch_manager' && form.value.branch_ids.length > 1) {
          form.value.branch_ids = form.value.branch_ids.slice(0, 1);
        }
      },
    );

    onMounted(async () => {
      await Promise.all([loadMeta(), loadStaff()]);
    });

    return {
      staff,
      roles,
      branches,
      loading,
      modalOpen,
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
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="`${owner.company_name || owner.owner_name} — Staff`" />
    <PageHeader
      :title="`${owner.company_name || owner.owner_name} — Staff`"
      pageTitle="Pharmacy"
      pageLink="/pharmacy-delivery/admin/store-owners"
    />

    <div class="card mb-3">
      <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
          <p class="mb-0 text-muted">Manage portal staff for {{ owner.owner_name || owner.email }}.</p>
        </div>
        <div class="d-flex gap-2">
          <Link href="/pharmacy-delivery/admin/store-owners" class="btn btn-light btn-sm">Back to owners</Link>
          <button type="button" class="btn btn-primary btn-sm" @click="openCreate">
            <i class="ri-user-add-line me-1"></i> Add staff
          </button>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <div v-if="loading" class="text-muted">Loading staff&hellip;</div>
        <div v-else-if="!staff.length" class="text-muted">No staff members yet.</div>
        <div v-else class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Role</th>
                <th>Branches</th>
                <th>Status</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="member in staff" :key="member.id">
                <td>{{ member.name }}</td>
                <td>{{ member.email }}</td>
                <td><span class="badge bg-light text-dark border">{{ member.role_label }}</span></td>
                <td>{{ formatBranches(member) }}</td>
                <td>
                  <span class="badge" :class="member.active ? 'bg-success' : 'bg-secondary'">
                    {{ member.active ? 'Active' : 'Inactive' }}
                  </span>
                </td>
                <td class="text-nowrap">
                  <button type="button" class="btn btn-outline-primary btn-sm me-1" @click="openEdit(member)">Edit</button>
                  <button
                    v-if="member.active"
                    type="button"
                    class="btn btn-outline-danger btn-sm"
                    @click="deactivateStaff(member)"
                  >
                    Deactivate
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div v-if="modalOpen" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.45);">
      <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">{{ editing ? 'Edit staff member' : 'Add staff member' }}</h5>
            <button type="button" class="btn-close" @click="closeModal"></button>
          </div>
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Name</label>
                <input v-model="form.name" type="text" class="form-control" />
              </div>
              <div class="col-md-6">
                <label class="form-label">Email</label>
                <input v-model="form.email" type="email" class="form-control" :readonly="Boolean(editing)" />
              </div>
              <div class="col-md-6">
                <label class="form-label">Mobile</label>
                <input v-model="form.mobile" type="text" class="form-control" />
              </div>
              <div class="col-md-6">
                <label class="form-label">Role</label>
                <select v-model="form.role" class="form-select">
                  <option v-for="role in roles" :key="role.value" :value="role.value">{{ role.label }}</option>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">{{ editing ? 'New password (optional)' : 'Password' }}</label>
                <input v-model="form.password" type="password" class="form-control" />
              </div>
              <div v-if="editing" class="col-md-6 d-flex align-items-end">
                <div class="form-check">
                  <input id="admin-staff-active" v-model="form.active" class="form-check-input" type="checkbox" />
                  <label class="form-check-label" for="admin-staff-active">Active</label>
                </div>
              </div>
              <div class="col-12">
                <label class="form-label d-block">Assigned branches</label>
                <div class="d-flex flex-wrap gap-2">
                  <button
                    v-for="branch in branches"
                    :key="branch.id"
                    type="button"
                    class="btn btn-sm"
                    :class="branchSelected(branch.id) ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="toggleBranch(branch.id)"
                  >
                    {{ branch.name }}
                  </button>
                </div>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-light" @click="closeModal">Cancel</button>
            <button type="button" class="btn btn-primary" @click="saveStaff">Save</button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
