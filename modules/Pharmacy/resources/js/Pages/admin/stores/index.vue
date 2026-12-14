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
      stores: [],
      loading: false,
      search: '',
    };
  },
  computed: {
    pageTitle() {
      if (this.queue === 'pending') return 'Pending Branches';
      if (this.queue === 'approved') return 'Approved Branches';
      return 'Pharmacy Stores';
    },
  },
  mounted() {
    this.fetchStores();
  },
  methods: {
    fetchStores() {
      this.loading = true;
      axios
        .get('/pharmacy-delivery/admin/stores/list', { params: { search: this.search, queue: this.queue, limit: 50 } })
        .then((res) => {
          this.stores = res.data.results || [];
        })
        .finally(() => {
          this.loading = false;
        });
    },
    toggleApprove(store) {
      axios
        .post('/pharmacy-delivery/admin/stores/update-status', { id: store.id, field: 'approve', status: !store.approve })
        .then(() => this.fetchStores())
        .catch((err) => Swal.fire('Error', err.response?.data?.alertMessage || 'Update failed.', 'error'));
    },
    suspend(store) {
      Swal.fire({ title: 'Suspend this branch?', icon: 'warning', showCancelButton: true }).then((result) => {
        if (result.isConfirmed) {
          axios.post('/pharmacy-delivery/admin/stores/update-status', { id: store.id, field: 'suspend' }).then(() => this.fetchStores());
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
            <input v-model="search" type="text" class="form-control" placeholder="Search branches..." @keyup.enter="fetchStores" />
            <button class="btn btn-outline-secondary" @click="fetchStores"><i class="ri-search-line"></i></button>
          </div>
          <Link href="/pharmacy-delivery/admin/stores/create" class="btn btn-primary">
            <i class="ri-add-line"></i> New Branch
          </Link>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead>
              <tr>
                <th>Name</th>
                <th>Owner</th>
                <th>City</th>
                <th>Zone</th>
                <th>Open</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="store in stores" :key="store.id">
                <td>{{ store.name }}</td>
                <td>{{ store.user?.name }}</td>
                <td>{{ store.city }}</td>
                <td>{{ store.zone?.name || '—' }}</td>
                <td>
                  <span class="badge" :class="store.is_open ? 'bg-success' : 'bg-secondary'">{{ store.is_open ? 'Open' : 'Closed' }}</span>
                </td>
                <td>
                  <span class="badge" :class="store.approve ? 'bg-success' : 'bg-warning'">{{ store.approve ? 'Approved' : 'Pending' }}</span>
                  <span v-if="store.status === 'suspended'" class="badge bg-danger ms-1">Suspended</span>
                </td>
                <td>
                  <Link :href="`/pharmacy-delivery/admin/stores/${store.id}/catalog`" class="btn btn-sm btn-outline-info me-1" title="Catalog">
                    <i class="ri-shopping-basket-2-line"></i>
                  </Link>
                  <Link :href="`/pharmacy-delivery/admin/stores/${store.id}/documents`" class="btn btn-sm btn-outline-info me-1" title="Documents">
                    <i class="ri-file-list-3-line"></i>
                  </Link>
                  <Link :href="`/pharmacy-delivery/admin/stores/edit/${store.id}`" class="btn btn-sm btn-outline-secondary me-1">Edit</Link>
                  <button class="btn btn-sm btn-outline-primary me-1" @click="toggleApprove(store)">
                    {{ store.approve ? 'Unapprove' : 'Approve' }}
                  </button>
                  <button class="btn btn-sm btn-outline-danger" @click="suspend(store)">Suspend</button>
                </td>
              </tr>
              <tr v-if="!loading && stores.length === 0">
                <td colspan="7" class="text-center text-muted">No branches yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </Layout>
</template>
