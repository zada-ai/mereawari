<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    owner: Object,
    app_for: String,
  },
};
</script>

<template>
  <Layout>
    <Head :title="owner.company_name || owner.user?.name || 'Store Owner'" />
    <PageHeader
      :title="owner.company_name || owner.user?.name"
      pageTitle="Pharmacy"
      pageLink="/pharmacy-delivery/admin/store-owners"
    />

    <div class="row g-3">
      <div class="col-lg-4">
        <div class="card">
          <div class="card-header"><h5 class="mb-0">Owner profile</h5></div>
          <div class="card-body">
            <p><strong>Company:</strong> {{ owner.company_name || '—' }}</p>
            <p><strong>Email:</strong> {{ owner.user?.email || '—' }}</p>
            <p><strong>Mobile:</strong> {{ owner.user?.mobile || '—' }}</p>
            <p><strong>Status:</strong> {{ owner.status }}</p>
            <p><strong>Approved:</strong> {{ owner.approve ? 'Yes' : 'No' }}</p>
            <div class="d-flex flex-wrap gap-2">
              <Link :href="`/pharmacy-delivery/admin/store-owners/edit/${owner.id}`" class="btn btn-outline-warning btn-sm">
                Edit owner
              </Link>
              <Link :href="`/pharmacy-delivery/admin/store-owners/${owner.id}/documents`" class="btn btn-outline-info btn-sm">
                <i class="ri-file-list-3-line me-1"></i> Documents
              </Link>
              <Link :href="`/pharmacy-delivery/admin/store-owners/${owner.id}/staff`" class="btn btn-outline-success btn-sm">
                <i class="ri-team-line me-1"></i> Staff
              </Link>
            </div>
          </div>
        </div>
      </div>
      <div class="col-lg-8">
        <div class="card">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Branches ({{ owner.stores?.length || 0 }})</h5>
            <Link :href="`/pharmacy-delivery/admin/stores/create?owner_id=${owner.user_id}`" class="btn btn-primary btn-sm">
              <i class="ri-add-line"></i> Add branch
            </Link>
          </div>
          <div class="card-body">
            <div v-if="owner.stores?.length" class="table-responsive">
              <table class="table table-sm align-middle">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>City</th>
                    <th>Zone</th>
                    <th>Status</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="store in owner.stores" :key="store.id">
                    <td>{{ store.name }}</td>
                    <td>{{ store.city || '—' }}</td>
                    <td>{{ store.zone?.name || '—' }}</td>
                    <td>
                      <span class="badge" :class="store.active ? 'bg-success' : 'bg-secondary'">
                        {{ store.active ? 'Active' : 'Inactive' }}
                      </span>
                      <span v-if="!store.approve" class="badge bg-warning ms-1">Pending</span>
                    </td>
                    <td class="text-nowrap">
                      <Link :href="`/pharmacy-delivery/admin/stores/edit/${store.id}`" class="btn btn-outline-warning btn-sm">Edit</Link>
                      <Link :href="`/pharmacy-delivery/admin/stores/${store.id}/documents`" class="btn btn-outline-info btn-sm">Docs</Link>
                      <Link :href="`/pharmacy-delivery/admin/stores/${store.id}/catalog`" class="btn btn-outline-secondary btn-sm">Catalog</Link>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-else class="text-muted mb-0">No branches yet. Add the first pharmacy branch for this owner.</p>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
