<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    app_for: String,
    session: { type: Object, required: true },
  },
};
</script>

<template>
  <Layout>
    <Head :title="`Session #${session.id}`" />
    <PageHeader :title="`Session #${session.id}`" pageTitle="WhatsApp" />

    <div class="mb-3">
      <Link href="/whatsapp/admin/sessions" class="btn btn-soft-secondary btn-sm">Back to sessions</Link>
      <Link :href="`/whatsapp/admin/conversations/${session.id}`" class="btn btn-soft-primary btn-sm ms-2">View conversation</Link>
    </div>

    <div class="row">
      <div class="col-lg-6">
        <div class="card">
          <div class="card-header"><h5 class="card-title mb-0">Details</h5></div>
          <div class="card-body">
            <dl class="row mb-0">
              <dt class="col-sm-4">Phone</dt><dd class="col-sm-8">{{ session.phone }}</dd>
              <dt class="col-sm-4">Status</dt><dd class="col-sm-8">{{ session.status }}</dd>
              <dt class="col-sm-4">Language</dt><dd class="col-sm-8">{{ session.language }}</dd>
              <dt class="col-sm-4">User</dt><dd class="col-sm-8">{{ session.user?.name || '—' }} ({{ session.user?.mobile || '—' }})</dd>
              <dt class="col-sm-4">Flow</dt><dd class="col-sm-8">{{ session.flow?.name || '—' }} ({{ session.flow?.code || '—' }})</dd>
              <dt class="col-sm-4">Step</dt><dd class="col-sm-8">{{ session.step?.key || '—' }}</dd>
              <dt class="col-sm-4">Started</dt><dd class="col-sm-8">{{ session.started_at || '—' }}</dd>
              <dt class="col-sm-4">Ended</dt><dd class="col-sm-8">{{ session.ended_at || '—' }}</dd>
            </dl>
          </div>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="card">
          <div class="card-header"><h5 class="card-title mb-0">Variables</h5></div>
          <div class="card-body">
            <table class="table table-sm mb-0" v-if="session.variables?.length">
              <thead><tr><th>Key</th><th>Value</th></tr></thead>
              <tbody>
                <tr v-for="v in session.variables" :key="v.id">
                  <td>{{ v.key }}</td>
                  <td><code>{{ JSON.stringify(v.value?.data ?? v.value) }}</code></td>
                </tr>
              </tbody>
            </table>
            <p v-else class="text-muted mb-0">No variables stored</p>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
