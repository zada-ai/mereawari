<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    queue: { type: String, default: null },
  },
  data() {
    return {
      owners: [],
      loading: false,
      search: '',
    };
  },
  computed: {
    pageTitle() {
      if (this.queue === 'pending') return 'Pending Store Owners';
      if (this.queue === 'approved') return 'Approved Store Owners';
      return 'Store Owners';
    },
  },
  mounted() {
    this.fetchOwners();
  },
  methods: {
    fetchOwners() {
      this.loading = true;
      axios
        .get('/pharmacy-delivery/admin/store-owners/list', { params: { search: this.search, queue: this.queue, limit: 50 } })
        .then((res) => {
          this.owners = res.data.results || [];
        })
        .finally(() => {
          this.loading = false;
        });
    },
    toggleApprove(owner) {
      axios
        .post('/pharmacy-delivery/admin/store-owners/update-status', {
          id: owner.id,
          field: 'approve',
          status: !owner.approve,
        })
        .then(() => this.fetchOwners())
        .catch((err) => Swal.fire('Error', err.response?.data?.alertMessage || 'Update failed.', 'error'));
    },
    suspend(owner) {
      Swal.fire({
        title: 'Suspend this owner?',
        icon: 'warning',
        showCancelButton: true,
      }).then((result) => {
        if (result.isConfirmed) {
          axios
            .post('/pharmacy-delivery/admin/store-owners/update-status', { id: owner.id, field: 'suspend' })
            .then(() => this.fetchOwners());
        }
      });
    },
  },
};
</script>

<template>
  <Layout>
    <Head :title="pageTitle" />
    <PageHeader :title="pageTitle" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/dashboard" />

    <div class="card">
      <div class="card-body">
        <div class="d-flex justify-content-between mb-3">
          <div class="input-group" style="max-width: 320px;">
            <input v-model="search" type="text" class="form-control" placeholder="Search owners..." @keyup.enter="fetchOwners" />
            <button class="btn btn-outline-secondary" @click="fetchOwners"><i class="ri-search-line"></i></button>
          </div>
          <Link href="/pharmacy-delivery/admin/store-owners/create" class="btn btn-primary">
            <i class="ri-add-line"></i> New Store Owner
          </Link>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead>
              <tr>
                <th>Name</th>
                <th>Company</th>
                <th>Email</th>
                <th>Mobile</th>
                <th>Branches</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="owner in owners" :key="owner.id">
                <td>
                  <Link :href="`/pharmacy-delivery/admin/store-owners/show/${owner.id}`">{{ owner.user?.name }}</Link>
                </td>
                <td>{{ owner.company_name }}</td>
                <td>{{ owner.user?.email }}</td>
                <td>{{ owner.user?.mobile }}</td>
                <td>{{ owner.stores_count }}</td>
                <td>
                  <span class="badge" :class="owner.approve ? 'bg-success' : 'bg-warning'">
                    {{ owner.approve ? 'Approved' : 'Pending' }}
                  </span>
                  <span v-if="owner.status === 'suspended'" class="badge bg-danger ms-1">Suspended</span>
                </td>
                <td>
                  <Link :href="`/pharmacy-delivery/admin/store-owners/edit/${owner.id}`" class="btn btn-sm btn-outline-secondary me-1" title="Edit">
                    <i class="bx bxs-edit-alt"></i>
                  </Link>
                  <Link :href="`/pharmacy-delivery/admin/store-owners/${owner.id}/documents`" class="btn btn-sm btn-outline-info me-1" title="Documents">
                    <i class="ri-file-list-3-line"></i>
                  </Link>
                  <Link :href="`/pharmacy-delivery/admin/store-owners/${owner.id}/staff`" class="btn btn-sm btn-outline-info me-1" title="Staff">
                    <i class="ri-team-line"></i>
                  </Link>
                  <button class="btn btn-sm btn-outline-primary me-1" @click="toggleApprove(owner)">
                    {{ owner.approve ? 'Unapprove' : 'Approve' }}
                  </button>
                  <button class="btn btn-sm btn-outline-danger" @click="suspend(owner)">Suspend</button>
                </td>
              </tr>
              <tr v-if="!loading && owners.length === 0">
                <td colspan="7" class="text-center text-muted">No store owners yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </Layout>
</template>
