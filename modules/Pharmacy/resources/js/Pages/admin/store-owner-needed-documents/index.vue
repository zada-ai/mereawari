<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const API_BASE = '/pharmacy-delivery/admin/store-owner-needed-documents';

export default {
  components: { Layout, PageHeader, Head },
  data() {
    return {
      documents: [],
      loading: false,
      showCreate: false,
      form: {
        name: '',
        has_identify_number: false,
        has_expiry_date: false,
        document_name_front: '',
        document_name_back: '',
        is_editable: true,
        is_required: true,
      },
      saving: false,
    };
  },
  mounted() {
    this.fetchDocuments();
  },
  methods: {
    fetchDocuments() {
      this.loading = true;
      axios
        .get(`${API_BASE}/list`, { params: { limit: 50 } })
        .then((res) => {
          this.documents = res.data.results || [];
        })
        .finally(() => {
          this.loading = false;
        });
    },
    createDocument() {
      this.saving = true;
      axios
        .post(`${API_BASE}/store`, this.form)
        .then(() => {
          Swal.fire('Created', 'Document type created.', 'success');
          this.showCreate = false;
          this.form = {
            name: '',
            has_identify_number: false,
            has_expiry_date: false,
            document_name_front: '',
            document_name_back: '',
            is_editable: true,
            is_required: true,
          };
          this.fetchDocuments();
        })
        .catch((err) => Swal.fire('Error', err.response?.data?.message || 'Could not create.', 'error'))
        .finally(() => {
          this.saving = false;
        });
    },
    toggleActive(doc) {
      axios
        .post(`${API_BASE}/update-status`, { id: doc.id, status: !doc.active })
        .then(() => this.fetchDocuments());
    },
    remove(doc) {
      Swal.fire({ title: 'Delete this document type?', icon: 'warning', showCancelButton: true }).then((result) => {
        if (result.isConfirmed) {
          axios.delete(`${API_BASE}/delete/${doc.id}`).then(() => this.fetchDocuments());
        }
      });
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Store Owner Needed Documents" />
    <PageHeader title="Store Owner Documents" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/dashboard" />

    <div class="card">
      <div class="card-body">
        <div class="d-flex justify-content-between mb-3">
          <p class="text-muted mb-0">Required document types store owners must upload before approval.</p>
          <button class="btn btn-primary" @click="showCreate = !showCreate"><i class="ri-add-line"></i> New Document Type</button>
        </div>

        <div v-if="showCreate" class="border rounded p-3 mb-3">
          <div class="row g-2 align-items-end">
            <div class="col-md-4">
              <label class="form-label">Name</label>
              <input v-model="form.name" class="form-control" placeholder="e.g. ID Proof" />
            </div>
            <div class="col-md-4">
              <label class="form-label">Front label</label>
              <input v-model="form.document_name_front" class="form-control" placeholder="e.g. Front side" />
            </div>
            <div class="col-md-4">
              <label class="form-label">Back label</label>
              <input v-model="form.document_name_back" class="form-control" placeholder="e.g. Back side (optional)" />
            </div>
            <div class="col-md-2">
              <div class="form-check">
                <input type="checkbox" class="form-check-input" v-model="form.has_identify_number" id="hasId" />
                <label class="form-check-label" for="hasId">Has ID number</label>
              </div>
            </div>
            <div class="col-md-2">
              <div class="form-check">
                <input type="checkbox" class="form-check-input" v-model="form.has_expiry_date" id="hasExpiry" />
                <label class="form-check-label" for="hasExpiry">Has expiry date</label>
              </div>
            </div>
            <div class="col-md-2">
              <div class="form-check">
                <input type="checkbox" class="form-check-input" v-model="form.is_editable" id="isEditable" />
                <label class="form-check-label" for="isEditable">Editable after upload</label>
              </div>
            </div>
            <div class="col-md-2">
              <div class="form-check">
                <input type="checkbox" class="form-check-input" v-model="form.is_required" id="isRequired" />
                <label class="form-check-label" for="isRequired">Required</label>
              </div>
            </div>
            <div class="col-md-2">
              <button class="btn btn-success" :disabled="saving" @click="createDocument">Save</button>
            </div>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle">
            <thead>
              <tr>
                <th>Name</th>
                <th>ID Number</th>
                <th>Expiry Date</th>
                <th>Required</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="doc in documents" :key="doc.id">
                <td>{{ doc.name }}</td>
                <td>{{ doc.has_identify_number ? 'Yes' : 'No' }}</td>
                <td>{{ doc.has_expiry_date ? 'Yes' : 'No' }}</td>
                <td>{{ doc.is_required ? 'Yes' : 'No' }}</td>
                <td><span class="badge" :class="doc.active ? 'bg-success' : 'bg-secondary'">{{ doc.active ? 'Active' : 'Inactive' }}</span></td>
                <td>
                  <button class="btn btn-sm btn-outline-primary me-1" @click="toggleActive(doc)">{{ doc.active ? 'Deactivate' : 'Activate' }}</button>
                  <button class="btn btn-sm btn-outline-danger" @click="remove(doc)">Delete</button>
                </td>
              </tr>
              <tr v-if="!loading && documents.length === 0">
                <td colspan="6" class="text-center text-muted">No document types configured yet.</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </Layout>
</template>
