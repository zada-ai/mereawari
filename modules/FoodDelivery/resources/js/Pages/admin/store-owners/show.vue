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
    <Head :title="owner.owner_name || 'Store Owner'" />
    <PageHeader
      :title="owner.owner_name || owner.user?.name"
      pageTitle="Store Owners"
      pageLink="/food-delivery/admin/store-owners"
    />

    <BRow>
      <BCol lg="4">
        <BCard>
          <BCardHeader><h5 class="mb-0">Owner profile</h5></BCardHeader>
          <BCardBody>
            <p><strong>Company:</strong> {{ owner.company_name || '—' }}</p>
            <p><strong>Email:</strong> {{ owner.email || owner.user?.email || '—' }}</p>
            <p><strong>Mobile:</strong> {{ owner.mobile || owner.user?.mobile }}</p>
            <p><strong>Status:</strong> {{ owner.status }}</p>
            <p><strong>Approved:</strong> {{ owner.approve ? 'Yes' : 'No' }}</p>
            <div class="d-flex flex-wrap gap-2">
              <Link :href="`/food-delivery/admin/store-owners/edit/${owner.id}`" class="btn btn-soft-warning btn-sm">
                Edit owner
              </Link>
              <Link :href="`/food-delivery/admin/store-owners/${owner.id}/documents`" class="btn btn-soft-info btn-sm">
                <i class="ri-file-list-3-line me-1"></i> Documents
              </Link>
              <Link :href="`/food-delivery/admin/store-owners/${owner.id}/staff`" class="btn btn-soft-success btn-sm">
                <i class="ri-team-line me-1"></i> Staff
              </Link>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
      <BCol lg="8">
        <BCard>
          <BCardHeader class="d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Branches ({{ owner.stores?.length || 0 }})</h5>
            <Link :href="`/food-delivery/admin/stores/create?owner_id=${owner.user_id}`" class="btn btn-primary btn-sm">
              <i class="ri-add-line"></i> Add branch
            </Link>
          </BCardHeader>
          <BCardBody>
            <div v-if="owner.stores?.length" class="table-responsive">
              <table class="table table-sm align-middle">
                <thead>
                  <tr>
                    <th>Name</th>
                    <th>Location</th>
                    <th>Cuisines</th>
                    <th>Status</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="store in owner.stores" :key="store.id">
                    <td>{{ store.name }}</td>
                    <td>{{ store.service_location?.name || '—' }}</td>
                    <td>{{ store.cuisine_names || store.cuisines?.map(c => c.name).join(', ') }}</td>
                    <td>
                      <span class="badge" :class="store.active ? 'bg-success' : 'bg-secondary'">
                        {{ store.active ? 'Active' : 'Inactive' }}
                      </span>
                    </td>
                    <td class="text-nowrap">
                      <Link :href="`/food-delivery/admin/stores/edit/${store.id}`" class="btn btn-soft-warning btn-sm">
                        Edit
                      </Link>
                      <Link :href="`/food-delivery/admin/stores/${store.id}/documents`" class="btn btn-soft-info btn-sm">
                        Docs
                      </Link>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
            <p v-else class="text-muted mb-0">No branches yet. Add the first restaurant branch for this owner.</p>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
