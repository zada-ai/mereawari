<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: { app_for: String, can: { type: Object, default: () => ({ support: true }) } },
  setup(props) {
    const filters = ref({ kind: 'reviews', status: 'needs_attention', search: '' });
    const rows = ref([]);
    const total = ref(0);
    const loading = ref(false);

    const load = async () => {
      loading.value = true;
      try {
        const params = { ...filters.value };
        if (!params.search) delete params.search;
        const r = (await axios.get('/ecommerce/admin/reviews/list', { params })).data;
        rows.value = r.data;
        total.value = r.total;
      } finally {
        loading.value = false;
      }
    };
    const err = (e, f) => e.response?.data?.message || e.response?.data?.alertMessage || f;
    const hide = async (row) => {
      const res = await Swal.fire({ title: 'Hide this review?', input: 'text', inputLabel: 'Reason (kept in the history)', showCancelButton: true, confirmButtonText: 'Hide', inputValidator: (v) => (!v || v.trim().length < 3 ? 'A reason is required' : null) });
      if (!res.isConfirmed) return;
      try { await axios.post(`/ecommerce/admin/reviews/${row.id}/hide`, { reason: res.value }); load(); } catch (e) { Swal.fire('Error', err(e, 'Could not hide it.'), 'error'); }
    };
    const restore = async (row) => {
      try { await axios.post(`/ecommerce/admin/reviews/${row.id}/restore`); load(); } catch (e) { Swal.fire('Error', err(e, 'Could not publish it.'), 'error'); }
    };
    const toggleQuestion = async (row) => {
      try { await axios.post(`/ecommerce/admin/reviews/questions/${row.id}/hide`, { hide: row.status !== 'hidden' }); load(); } catch (e) { Swal.fire('Error', err(e, 'Could not change it.'), 'error'); }
    };
    onMounted(load);

    return { filters, rows, total, loading, load, hide, restore, toggleQuestion, can: props.can };
  },
};
</script>

<template>
  <Layout>
    <Head title="Reviews" />
    <PageHeader title="Reviews and questions" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />
    <div class="alert alert-info small mb-3">
      Reviews publish at once. A review with a phone number, a link or a banned word, or reported by three people, waits here
      (<strong>Needs attention</strong>) and counts nowhere until you publish it.
    </div>
    <div class="card">
      <div class="card-body border-bottom">
        <div class="row g-3 align-items-end">
          <div class="col-md-2"><select v-model="filters.kind" class="form-select form-select-sm" @change="load"><option value="reviews">Reviews</option><option value="questions">Questions</option></select></div>
          <div class="col-md-3"><select v-model="filters.status" class="form-select form-select-sm" @change="load"><option value="needs_attention">Needs attention</option><option value="hidden">Hidden</option><option value="published">Published</option><option value="all">All</option></select></div>
          <div class="col-md-4"><input v-model="filters.search" type="search" class="form-control form-control-sm" placeholder="Search text" @keyup.enter="load" /></div>
          <div class="col-md-3"><button class="btn btn-primary btn-sm" :disabled="loading" @click="load">Apply</button> <small class="text-muted ms-2">{{ total }} item(s)</small></div>
        </div>
      </div>
      <div class="card-body">
        <div v-if="!rows.length" class="text-muted text-center py-4">Nothing here.</div>
        <table v-else-if="filters.kind === 'reviews'" class="table table-bordered table-sm align-middle">
          <thead class="table-light"><tr><th>When</th><th>Product</th><th>Review</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody>
            <tr v-for="r in rows" :key="r.id">
              <td><small>{{ r.at }}</small></td>
              <td>{{ r.product }}<div class="small text-muted">{{ r.author }}</div></td>
              <td><strong>{{ r.rating }}★</strong> {{ r.title }}<div class="small">{{ r.body }}</div><a v-for="(p, i) in r.photos" :key="i" :href="p" target="_blank" class="small me-2">Photo {{ i + 1 }}</a><div v-if="r.reply" class="small text-muted">Seller: {{ r.reply }}</div></td>
              <td><span class="badge" :class="r.status === 'published' ? 'bg-success-subtle text-success' : (r.status === 'flagged' ? 'bg-warning-subtle text-warning' : 'bg-secondary-subtle text-secondary')">{{ r.status }}</span><div v-if="r.reports" class="small text-danger">{{ r.reports }} report(s)</div><div v-if="r.hidden_reason" class="small text-muted">{{ r.hidden_reason }}</div></td>
              <td>
                <template v-if="can.support">
                  <button v-if="r.status !== 'hidden'" class="btn btn-outline-danger btn-sm me-1" @click="hide(r)">Hide</button>
                  <button v-if="r.status !== 'published'" class="btn btn-success btn-sm" @click="restore(r)">Publish</button>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
        <table v-else class="table table-bordered table-sm align-middle">
          <thead class="table-light"><tr><th>When</th><th>Product</th><th>Question</th><th>Actions</th></tr></thead>
          <tbody>
            <tr v-for="q in rows" :key="q.id">
              <td><small>{{ q.at }}</small></td><td>{{ q.product }}<div class="small text-muted">{{ q.author }}</div></td>
              <td>{{ q.question }}<div v-if="q.answer" class="small text-muted">Answer: {{ q.answer }}</div></td>
              <td><button v-if="can.support" class="btn btn-sm" :class="q.status === 'hidden' ? 'btn-success' : 'btn-outline-danger'" @click="toggleQuestion(q)">{{ q.status === 'hidden' ? 'Publish' : 'Hide' }}</button></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </Layout>
</template>
