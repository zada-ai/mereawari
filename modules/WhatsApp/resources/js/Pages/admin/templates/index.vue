<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import Pagination from '@/Components/Pagination.vue';
import searchbar from '@/Components/widgets/searchbar.vue';
import { ref, onMounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Pagination, searchbar },
  props: {
    app_for: String,
    notification_events: { type: Array, default: () => [] },
  },
  setup(props) {
    const searchTerm = ref('');
    const limit = ref(10);
    const results = ref([]);
    const paginator = ref({});
    const showForm = ref(false);
    const editingId = ref(null);
    const syncing = ref(false);
    const form = ref({
      name: '',
      language: 'en',
      category: '',
      event_key: '',
      body: '',
      status: 'draft',
    });

    const fetchDatas = async (page = 1) => {
      const { data } = await axios.get('/whatsapp/admin/templates/list', {
        params: { search: searchTerm.value, limit: limit.value, page },
      });
      results.value = data.results;
      paginator.value = data.paginator;
    };

    const resetForm = () => {
      editingId.value = null;
      form.value = { name: '', language: 'en', category: '', event_key: '', body: '', status: 'draft' };
      showForm.value = false;
    };

    const editRow = (row) => {
      editingId.value = row.id;
      form.value = {
        name: row.name,
        language: row.language,
        category: row.category || '',
        event_key: row.event_key || '',
        body: row.body || '',
        status: row.status,
      };
      showForm.value = true;
    };

    const syncFromMeta = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      syncing.value = true;
      try {
        const { data } = await axios.post('/whatsapp/admin/templates/sync');
        Swal.fire('Success', data.successMessage || 'Synced.', 'success');
        fetchDatas();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.alertMessage || 'Sync failed', 'error');
      } finally {
        syncing.value = false;
      }
    };

    const save = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      try {
        if (editingId.value) {
          await axios.post(`/whatsapp/admin/templates/${editingId.value}`, form.value);
        } else {
          await axios.post('/whatsapp/admin/templates', form.value);
        }
        resetForm();
        fetchDatas();
        Swal.fire('Success', 'Template saved', 'success');
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || 'Save failed', 'error');
      }
    };

    const remove = async (id) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const confirm = await Swal.fire({
        title: 'Delete template?',
        icon: 'warning',
        showCancelButton: true,
      });
      if (!confirm.isConfirmed) return;
      await axios.delete(`/whatsapp/admin/templates/${id}`);
      fetchDatas();
    };

    onMounted(() => fetchDatas());

    return {
      limit, results, paginator, showForm, form, editingId, syncing,
      fetchDatas, fetchSearch: (v) => { searchTerm.value = v; fetchDatas(1); },
      resetForm, editRow, save, remove, syncFromMeta,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="WhatsApp Templates" />
    <PageHeader title="Templates" pageTitle="WhatsApp" />

    <div class="card mb-3" v-if="showForm">
      <div class="card-header d-flex justify-content-between">
        <h5 class="card-title mb-0">{{ editingId ? 'Edit' : 'New' }} Template</h5>
        <button class="btn btn-sm btn-soft-secondary" @click="resetForm">Cancel</button>
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label">Name</label>
            <input class="form-control" v-model="form.name">
          </div>
          <div class="col-md-2">
            <label class="form-label">Language</label>
            <input class="form-control" v-model="form.language">
          </div>
          <div class="col-md-3">
            <label class="form-label">Category</label>
            <input class="form-control" v-model="form.category">
          </div>
          <div class="col-md-3">
            <label class="form-label">Status</label>
            <select class="form-select" v-model="form.status">
              <option value="draft">Draft</option>
              <option value="approved">Approved</option>
              <option value="rejected">Rejected</option>
              <option value="paused">Paused</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label">Used for event</label>
            <select class="form-select" v-model="form.event_key">
              <option value="">— Not tied to a ride event —</option>
              <option v-for="ev in notification_events" :key="ev" :value="ev">{{ ev }}</option>
            </select>
            <div class="form-text">
              Sent automatically when this event needs to reach a customer whose 24h WhatsApp session has closed. Body must use <code>&#123;&#123;1&#125;&#125;</code> ride number, <code>&#123;&#123;2&#125;&#125;</code> driver name, <code>&#123;&#123;3&#125;&#125;</code> track/invoice link, in that order.
            </div>
          </div>
          <div class="col-12">
            <label class="form-label">Body</label>
            <textarea class="form-control" rows="3" v-model="form.body"></textarea>
          </div>
          <div class="col-12">
            <button class="btn btn-primary" @click="save">Save</button>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <div class="row g-2 mb-3 align-items-center">
          <div class="col-md-4"><searchbar @search="fetchSearch" /></div>
          <div class="col-md-2">
            <select class="form-select" v-model="limit" @change="fetchDatas(1)">
              <option :value="10">10</option>
              <option :value="25">25</option>
            </select>
          </div>
          <div class="col-md-6 text-end">
            <button class="btn btn-soft-success me-2" :disabled="syncing" @click="syncFromMeta">
              {{ syncing ? 'Syncing…' : 'Sync from Meta' }}
            </button>
            <button class="btn btn-primary" @click="showForm = true; editingId = null">Add Template</button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Name</th>
                <th>Language</th>
                <th>Category</th>
                <th>Event</th>
                <th>Status</th>
                <th>Body</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in results" :key="row.id">
                <td>{{ row.name }}</td>
                <td>{{ row.language }}</td>
                <td>{{ row.category || '—' }}</td>
                <td>{{ row.event_key || '—' }}</td>
                <td>{{ row.status }}</td>
                <td class="small">{{ row.body || '—' }}</td>
                <td class="text-nowrap">
                  <button class="btn btn-sm btn-soft-primary me-1" @click="editRow(row)">Edit</button>
                  <button class="btn btn-sm btn-soft-danger" @click="remove(row.id)">Delete</button>
                </td>
              </tr>
              <tr v-if="!results.length">
                <td colspan="7" class="text-center text-muted py-4">No templates yet — click "Sync from Meta" or add one manually</td>
              </tr>
            </tbody>
          </table>
        </div>

        <Pagination class="mt-3" :paginator="paginator" @paginate="fetchDatas" />
      </div>
    </div>
  </Layout>
</template>
