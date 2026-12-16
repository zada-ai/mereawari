<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import searchbar from '@/Components/widgets/searchbar.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head, Pagination, searchbar },
  props: { app_for: String },
  setup() {
    const searchTerm = ref('');
    const limit = ref(10);
    const direction = ref('');
    const status = ref('');
    const results = ref([]);
    const paginator = ref({});

    const fetchDatas = async (page = 1) => {
      const { data } = await axios.get('/whatsapp/admin/message-logs/list', {
        params: {
          search: searchTerm.value,
          limit: limit.value,
          page,
          direction: direction.value || undefined,
          status: status.value || undefined,
        },
      });
      results.value = data.results;
      paginator.value = data.paginator;
    };

    const fetchSearch = (value) => {
      searchTerm.value = value;
      fetchDatas(1);
    };

    onMounted(() => fetchDatas());

    return { limit, direction, status, results, paginator, fetchDatas, fetchSearch };
  },
};
</script>

<template>
  <Layout>
    <Head title="WhatsApp Message Logs" />
    <PageHeader title="Message Logs" pageTitle="WhatsApp" />

    <div class="card">
      <div class="card-body">
        <div class="row g-2 mb-3">
          <div class="col-md-3"><searchbar @search="fetchSearch" /></div>
          <div class="col-md-2">
            <select class="form-select" v-model="direction" @change="fetchDatas(1)">
              <option value="">All directions</option>
              <option value="inbound">Inbound</option>
              <option value="outbound">Outbound</option>
            </select>
          </div>
          <div class="col-md-2">
            <select class="form-select" v-model="status" @change="fetchDatas(1)">
              <option value="">All statuses</option>
              <option value="received">Received</option>
              <option value="queued">Queued</option>
              <option value="sent">Sent</option>
              <option value="failed">Failed</option>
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
                <th>Direction</th>
                <th>Type</th>
                <th>Status</th>
                <th>From / To</th>
                <th>WAMID</th>
                <th>Error</th>
                <th>At</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td>{{ row.id }}</td>
                <td>{{ row.direction }}</td>
                <td>{{ row.type }}</td>
                <td>
                  <span class="badge" :class="row.status === 'failed' ? 'bg-danger' : 'bg-secondary'">{{ row.status }}</span>
                </td>
                <td>
                  <div class="small">{{ row.from_phone || '—' }}</div>
                  <div class="small text-muted">{{ row.to_phone || '—' }}</div>
                </td>
                <td class="small">{{ row.wamid || '—' }}</td>
                <td class="small text-danger">{{ row.error || '—' }}</td>
                <td class="small">{{ row.created_at }}</td>
              </tr>
              <tr v-if="!results.length">
                <td colspan="8" class="text-center text-muted py-4">No message logs</td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination class="mt-3" :paginator="paginator" @paginate="fetchDatas" />
      </div>
    </div>
  </Layout>
</template>
