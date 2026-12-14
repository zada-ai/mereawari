<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    entityId: { type: Number, required: true },
    entity: { type: Object, required: true },
    documents: { type: Array, default: () => [] },
    basePath: { type: String, required: true },
    backLink: { type: String, required: true },
    pageTitle: { type: String, required: true },
    entityLabel: { type: String, required: true },
    app_for: String,
    ownerMode: {
      type: Boolean,
      default: false,
    },
    embedded: {
      type: Boolean,
      default: false,
    },
  },
  setup(props) {
    const showModal = ref(false);
    const imageUrl = ref(null);
    const backImageUrl = ref(null);
    const documentNameFront = ref('');
    const documentNameBack = ref('');
    const disapproveModelShow = ref(false);
    const documentId = ref(null);
    const declineReason = ref('');
    const successMessage = ref('');
    const alertMessage = ref('');

    const statusLabel = (status) => {
      if (status === 1) return 'Approved';
      if (status === 2 || status == null) return 'Not uploaded';
      if (status === 3 || status === 4) return 'Waiting for approval';
      if (status === 0 || status === 5) return 'Declined';
      if (status === 6) return 'Expired';
      return '—';
    };

    const statusClass = (status) => ({
      badge: true,
      'bg-success': status === 1,
      'bg-secondary': status === 2 || status == null,
      'bg-warning': status === 3 || status === 4,
      'bg-danger': status === 0 || status === 5,
      'bg-dark': status === 6,
    });

    const viewDocument = (doc) => {
      imageUrl.value = doc.image;
      backImageUrl.value = doc.back_image;
      documentNameFront.value = doc.document_name_front || doc.name;
      documentNameBack.value = doc.document_name_back || 'Back';
      showModal.value = true;
    };

    const closeModal = () => {
      showModal.value = false;
      imageUrl.value = null;
      backImageUrl.value = null;
    };

    const approveDocument = async (id) => {
      if (props.app_for === 'demo') {
        alertMessage.value = 'Not authorised in demo mode.';
        return;
      }
      const response = await axios.post(`${props.basePath}/${props.entityId}/documents/toggle/${id}/1`);
      successMessage.value = response.data.successMessage;
      router.get(documentsListPath());
    };

    const declineDocument = (id) => {
      documentId.value = id;
      declineReason.value = '';
      disapproveModelShow.value = true;
    };

    const submitDecline = async () => {
      if (props.app_for === 'demo') {
        alertMessage.value = 'Not authorised in demo mode.';
        return;
      }
      await axios.post(`${props.basePath}/${props.entityId}/documents/toggle/${documentId.value}/5`, {
        reason: declineReason.value,
      });
      disapproveModelShow.value = false;
      router.get(documentsListPath());
    };

    const uploadLink = (docId) => {
      if (props.basePath.includes('/food-delivery/store/documents/')) {
        return `${props.basePath}/upload/${docId}`;
      }

      return `${props.basePath}/${props.entityId}/documents/upload/${docId}`;
    };

    const documentsListPath = () => {
      if (props.basePath.includes('/food-delivery/store/documents/')) {
        return props.basePath;
      }

      return `${props.basePath}/${props.entityId}/documents`;
    };

    const canApproveDecline = (status) => status === 3 || status === 4 || status === 6 || status === 5 || status === 1;

    return {
      showModal, imageUrl, backImageUrl, documentNameFront, documentNameBack,
      disapproveModelShow, declineReason, successMessage, alertMessage,
      statusLabel, statusClass, viewDocument, closeModal, approveDocument,
      declineDocument, submitDecline, uploadLink, canApproveDecline,
    };
  },
};
</script>

<template>
  <Layout v-if="!embedded">
    <Head :title="`${entityLabel} — Documents`" />
    <PageHeader :title="`${entityLabel} — Documents`" :pageTitle="pageTitle" :pageLink="backLink" />

    <BCard>
      <BCardBody>
        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active">
              <tr>
                <th>Document</th>
                <th>ID number</th>
                <th>Expiry</th>
                <th>Status</th>
                <th>Comment</th>
                <th>Files</th>
                <th v-if="!ownerMode">Action</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="doc in documents" :key="doc.id">
                <td>{{ doc.name }}</td>
                <td>{{ doc.identify_number || '—' }}</td>
                <td>{{ doc.expiry_date || '—' }}</td>
                <td><span :class="statusClass(doc.document_status)">{{ statusLabel(doc.document_status) }}</span></td>
                <td>{{ doc.comment || '—' }}</td>
                <td>
                  <BButton v-if="doc.image" class="btn btn-soft-info btn-sm m-1" @click="viewDocument(doc)">
                    <i class="bx bx-show-alt"></i>
                  </BButton>
                  <Link :href="uploadLink(doc.id)" class="btn btn-soft-success btn-sm m-1">
                    <i class="bx bx-upload"></i>
                  </Link>
                </td>
                <td v-if="!ownerMode">
                  <button
                    v-if="doc.document_status === 1"
                    type="button"
                    class="btn btn-outline-danger btn-sm"
                    :disabled="app_for === 'demo'"
                    @click="declineDocument(doc.id)"
                  >
                    Decline
                  </button>
                  <template v-else-if="doc.document_status === 3 || doc.document_status === 4 || doc.document_status === 6">
                    <button
                      type="button"
                      class="btn btn-outline-success btn-sm me-1"
                      :disabled="app_for === 'demo'"
                      @click="approveDocument(doc.id)"
                    >
                      Approve
                    </button>
                    <button
                      type="button"
                      class="btn btn-outline-danger btn-sm"
                      :disabled="app_for === 'demo'"
                      @click="declineDocument(doc.id)"
                    >
                      Decline
                    </button>
                  </template>
                  <button
                    v-else-if="doc.document_status === 5"
                    type="button"
                    class="btn btn-outline-success btn-sm"
                    :disabled="app_for === 'demo'"
                    @click="approveDocument(doc.id)"
                  >
                    Approve
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </BCardBody>
    </BCard>

    <div v-if="showModal" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.5);">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">View document</h5>
            <button type="button" class="btn-close" @click="closeModal"></button>
          </div>
          <div class="modal-body row g-3">
            <div class="col-md-6 text-center">
              <img v-if="imageUrl" :src="imageUrl" class="img-fluid rounded mb-2" alt="Front" />
              <p v-else class="text-muted">No front image</p>
              <small>{{ documentNameFront }}</small>
            </div>
            <div class="col-md-6 text-center">
              <img v-if="backImageUrl" :src="backImageUrl" class="img-fluid rounded mb-2" alt="Back" />
              <p v-else class="text-muted">No back image</p>
              <small>{{ documentNameBack }}</small>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" @click="closeModal">Close</button>
          </div>
        </div>
      </div>
    </div>

    <BModal v-model="disapproveModelShow" title="Decline reason" hide-footer>
      <div class="mb-3">
        <label class="form-label">Reason</label>
        <input v-model="declineReason" type="text" class="form-control" placeholder="Enter decline reason" />
      </div>
      <div class="text-end">
        <button type="button" class="btn btn-secondary me-2" @click="disapproveModelShow = false">Cancel</button>
        <button type="button" class="btn btn-primary" @click="submitDecline">Submit</button>
      </div>
    </BModal>

    <div v-if="successMessage" class="custom-alert alert alert-success">{{ successMessage }}</div>
    <div v-if="alertMessage" class="custom-alert alert alert-danger">{{ alertMessage }}</div>
  </Layout>

  <div v-else>
    <div class="sp-card">
      <div class="sp-card__body">
        <div class="sp-table-wrap">
          <div class="sp-table-desktop table-responsive">
            <table class="sp-table">
              <thead>
                <tr>
                  <th>Document</th>
                  <th>ID number</th>
                  <th>Expiry</th>
                  <th>Status</th>
                  <th>Comment</th>
                  <th>Files</th>
                  <th v-if="!ownerMode">Action</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="doc in documents" :key="doc.id">
                  <td>{{ doc.name }}</td>
                  <td>{{ doc.identify_number || '—' }}</td>
                  <td>{{ doc.expiry_date || '—' }}</td>
                  <td><span :class="statusClass(doc.document_status)">{{ statusLabel(doc.document_status) }}</span></td>
                  <td>{{ doc.comment || '—' }}</td>
                  <td>
                    <BButton v-if="doc.image" class="btn btn-soft-info btn-sm m-1" @click="viewDocument(doc)">
                      <i class="bx bx-show-alt"></i>
                    </BButton>
                    <Link :href="uploadLink(doc.id)" class="sp-btn sp-btn--secondary sp-btn--sm m-1">
                      <i class="bx bx-upload"></i>
                    </Link>
                  </td>
                  <td v-if="!ownerMode">
                    <button
                      v-if="doc.document_status === 1"
                      type="button"
                      class="sp-btn sp-btn--danger sp-btn--sm"
                      :disabled="app_for === 'demo'"
                      @click="declineDocument(doc.id)"
                    >
                      Decline
                    </button>
                    <template v-else-if="doc.document_status === 3 || doc.document_status === 4 || doc.document_status === 6">
                      <button
                        type="button"
                        class="sp-btn sp-btn--primary sp-btn--sm me-1"
                        :disabled="app_for === 'demo'"
                        @click="approveDocument(doc.id)"
                      >
                        Approve
                      </button>
                      <button
                        type="button"
                        class="sp-btn sp-btn--danger sp-btn--sm"
                        :disabled="app_for === 'demo'"
                        @click="declineDocument(doc.id)"
                      >
                        Decline
                      </button>
                    </template>
                    <button
                      v-else-if="doc.document_status === 5"
                      type="button"
                      class="sp-btn sp-btn--primary sp-btn--sm"
                      :disabled="app_for === 'demo'"
                      @click="approveDocument(doc.id)"
                    >
                      Approve
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div v-if="showModal" class="modal fade show d-block" tabindex="-1" style="background: rgba(0,0,0,.5);">
      <div class="modal-dialog modal-lg">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">View document</h5>
            <button type="button" class="btn-close" @click="closeModal"></button>
          </div>
          <div class="modal-body row g-3">
            <div class="col-md-6 text-center">
              <img v-if="imageUrl" :src="imageUrl" class="img-fluid rounded mb-2" alt="Front" />
              <p v-else class="text-muted">No front image</p>
              <small>{{ documentNameFront }}</small>
            </div>
            <div class="col-md-6 text-center">
              <img v-if="backImageUrl" :src="backImageUrl" class="img-fluid rounded mb-2" alt="Back" />
              <p v-else class="text-muted">No back image</p>
              <small>{{ documentNameBack }}</small>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="sp-btn sp-btn--secondary" @click="closeModal">Close</button>
          </div>
        </div>
      </div>
    </div>

    <BModal v-model="disapproveModelShow" title="Decline reason" hide-footer>
      <div class="mb-3">
        <label class="sp-form-field__label">Reason</label>
        <input v-model="declineReason" type="text" class="sp-input" placeholder="Enter decline reason" />
      </div>
      <div class="text-end">
        <button type="button" class="sp-btn sp-btn--secondary me-2" @click="disapproveModelShow = false">Cancel</button>
        <button type="button" class="sp-btn sp-btn--primary" @click="submitDecline">Submit</button>
      </div>
    </BModal>

    <div v-if="successMessage" class="custom-alert alert alert-success">{{ successMessage }}</div>
    <div v-if="alertMessage" class="custom-alert alert alert-danger">{{ alertMessage }}</div>
  </div>
</template>

<style scoped>
.custom-alert { position: fixed; top: 90px; right: 20px; z-index: 1060; max-width: 500px; }
</style>
