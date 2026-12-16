<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import searchbar from '@/Components/widgets/searchbar.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head, Link, Pagination, searchbar },
  props: { app_for: String },
  setup() {
    const searchTerm = ref('');
    const limit = ref(10);
    const status = ref('');
    const results = ref([]);
    const paginator = ref({});

    const fetchDatas = async (page = 1) => {
      const { data } = await axios.get('/whatsapp/admin/sessions/list', {
        params: { search: searchTerm.value, limit: limit.value, page, status: status.value || undefined },
      });
      results.value = data.results;
      paginator.value = data.paginator;
    };

    const fetchSearch = (value) => {
      searchTerm.value = value;
      fetchDatas(1);
    };

    onMounted(() => fetchDatas());

    return { searchTerm, limit, status, results, paginator, fetchDatas, fetchSearch };
  },
};
</script>

<template>
  <Layout>
    <Head title="WhatsApp Sessions" />
    <PageHeader title="Sessions" pageTitle="WhatsApp" />

    <div class="card">
      <div class="card-body">
        <div class="row g-2 mb-3 align-items-center">
          <div class="col-md-4"><searchbar @search="fetchSearch" /></div>
          <div class="col-md-3">
            <select class="form-select" v-model="status" @change="fetchDatas(1)">
              <option value="">All statuses</option>
              <option value="open">Open</option>
              <option value="idle">Idle</option>
              <option value="closed">Closed</option>
              <option value="human_handoff">Human handoff</option>
            </select>
          </div>
          <div class="col-md-2">
            <select class="form-select" v-model="limit" @change="fetchDatas(1)">
              <option :value="10">10</option>
              <option :value="25">25</option>
              <option :value="50">50</option>
            </select>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>ID</th>
                <th>Phone</th>
                <th>User</th>
                <th>Status</th>
                <th>Flow</th>
                <th>Last message</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td>{{ row.id }}</td>
                <td>{{ row.phone }}</td>
                <td>{{ row.user?.name || '—' }}</td>
                <td><span class="badge bg-secondary-subtle text-secondary">{{ row.status }}</span></td>
                <td>{{ row.flow?.code || '—' }}</td>
                <td>{{ row.last_message_at || '—' }}</td>
                <td>
                  <Link :href="`/whatsapp/admin/sessions/${row.id}`" class="btn btn-sm btn-soft-primary">View</Link>
                </td>
              </tr>
              <tr v-if="!results.length">
                <td colspan="7" class="text-center text-muted py-4">No sessions yet</td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination class="mt-3" :paginator="paginator" @paginate="fetchDatas" />
      </div>
    </div>
  </Layout>
</template>
