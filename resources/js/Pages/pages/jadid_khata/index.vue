<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: {
    connections: { type: Array, default: () => [] },
    logs: { type: Array, default: () => [] },
    stores_by_vertical: { type: Object, default: () => ({}) },
    verticals: { type: Object, default: () => ({}) },
    default_vertical: { type: String, default: 'grocery' },
    default_store_id: { type: [Number, String], default: '' },
    is_admin: { type: Boolean, default: true },
    back_url: { type: String, default: '' },
    api_base_url: { type: String, default: '' },
  },
  setup(props) {
    const saving = ref(false);
    const revealedCreds = ref(null);

    const form = ref({
      name: '',
      vertical: props.default_vertical || 'grocery',
      store_id: props.default_store_id || '',
      jk_business_id: '',
      jk_location_id: '',
      jk_webhook_url: 'https://business.jadidkhata.com/api/mereswari/orders',
      auto_create_categories: true,
    });

    const availableStores = computed(() => {
      return props.stores_by_vertical?.[form.value.vertical] || [];
    });

    const copyText = async (value, label) => {
      try {
        await navigator.clipboard.writeText(value);
        Swal.fire({ icon: 'success', title: 'Copied', text: `${label} copied to clipboard`, timer: 1400, showConfirmButton: false });
      } catch (e) {
        Swal.fire('Error', 'Unable to copy', 'error');
      }
    };

    const createConnection = async () => {
      if (!form.value.name || !form.value.store_id) {
        Swal.fire('Required', 'Please enter Connection Name and select a Store.', 'warning');
        return;
      }
      saving.value = true;
      try {
        const { data } = await axios.post('/jadid-khata-connections', form.value);
        revealedCreds.value = data.credentials;
        form.value.name = '';
        form.value.store_id = '';
        form.value.jk_business_id = '';
        form.value.jk_location_id = '';
        form.value.jk_webhook_url = '';
        router.reload({ only: ['connections', 'logs'] });
        Swal.fire('Connected!', 'Copy the API Key & Webhook Secret shown in the green box.', 'success');
      } catch (err) {
        Swal.fire('Error', err.response?.data?.message || 'Failed to create connection', 'error');
      } finally {
        saving.value = false;
      }
    };

    const toggleActive = async (conn) => {
      try {
        await axios.patch(`/jadid-khata-connections/${conn.id}`, { is_active: !conn.is_active });
        router.reload({ only: ['connections'] });
      } catch (err) {
        Swal.fire('Error', 'Failed to update status', 'error');
      }
    };

    const rotateSecret = async (conn) => {
      const confirm = await Swal.fire({
        title: 'Rotate API Credentials?',
        text: `Old keys for "${conn.name}" will stop working immediately until updated in Jadid Khata POS.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Rotate Keys',
      });
      if (!confirm.isConfirmed) return;

      try {
        const { data } = await axios.post(`/jadid-khata-connections/${conn.id}/rotate`);
        revealedCreds.value = data.credentials;
        router.reload({ only: ['connections'] });
        Swal.fire('Rotated', 'New API Key & Webhook Secret generated above.', 'success');
      } catch (err) {
        Swal.fire('Error', 'Failed to rotate keys', 'error');
      }
    };

    const removeConnection = async (conn) => {
      const confirm = await Swal.fire({
        title: 'Delete Connection?',
        text: `Remove "${conn.name}"? Existing synced products/categories will NOT be deleted.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Delete',
        confirmButtonColor: '#d33',
      });
      if (!confirm.isConfirmed) return;

      try {
        await axios.delete(`/jadid-khata-connections/${conn.id}`);
        router.reload({ only: ['connections', 'logs'] });
        Swal.fire('Deleted', 'Connection removed.', 'success');
      } catch (err) {
        Swal.fire('Error', 'Failed to delete connection', 'error');
      }
    };

    return {
      form,
      saving,
      revealedCreds,
      availableStores,
      copyText,
      createConnection,
      toggleActive,
      rotateSecret,
      removeConnection,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Jadid Khata POS Integration" />
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
      <PageHeader title="Jadid Khata POS Integration" pageTitle="Integrations" />
      <div v-if="!is_admin" class="d-flex gap-2">
        <a v-if="back_url" :href="back_url" class="btn btn-sm btn-soft-secondary">
          &larr; Back to Store Portal
        </a>
        <button type="button" class="btn btn-sm btn-soft-danger" @click="$inertia.post('/logout')">
          Sign Out
        </button>
      </div>
    </div>

    <div v-if="revealedCreds" class="alert alert-success border-success">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <h6 class="alert-heading mb-0 fw-bold">Save These Credentials Now (Shown Only Once)</h6>
        <button type="button" class="btn-close" @click="revealedCreds = null"></button>
      </div>
      <div class="row g-2 mt-1">
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">API Key (<code>X-JK-Api-Key</code>)</label>
          <div class="input-group input-group-sm">
            <input type="text" class="form-control font-monospace" :value="revealedCreds.api_key" readonly>
            <button class="btn btn-outline-success" type="button" @click="copyText(revealedCreds.api_key, 'API Key')">Copy</button>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold mb-1">Webhook Secret (HMAC-SHA256)</label>
          <div class="input-group input-group-sm">
            <input type="text" class="form-control font-monospace" :value="revealedCreds.webhook_secret" readonly>
            <button class="btn btn-outline-success" type="button" @click="copyText(revealedCreds.webhook_secret, 'Webhook Secret')">Copy</button>
          </div>
        </div>
      </div>
    </div>

    <div class="row">
      <div class="col-lg-5">
        <div class="card">
          <div class="card-header">
            <h5 class="card-title mb-0">Connect Jadid Khata Store</h5>
          </div>
          <div class="card-body">
            <div class="mb-3">
              <label class="form-label">Vertical / Module <span class="text-danger">*</span></label>
              <select class="form-select" v-model="form.vertical" @change="form.store_id = ''">
                <option v-for="(label, key) in verticals" :key="key" :value="key">{{ label }}</option>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label">MereSwari Store <span class="text-danger">*</span></label>
              <select class="form-select" v-model="form.store_id">
                <option value="" disabled>Select Store</option>
                <option v-for="store in availableStores" :key="store.id" :value="store.id">
                  #{{ store.id }} — {{ store.name }}
                </option>
              </select>
              <div v-if="!availableStores.length" class="form-text text-warning">
                No stores found in this vertical yet.
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">Connection Label <span class="text-danger">*</span></label>
              <input type="text" class="form-control" v-model="form.name" placeholder="e.g. Karachi Mart POS">
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label">JK Business ID (Optional)</label>
                <input type="text" class="form-control" v-model="form.jk_business_id" placeholder="e.g. 12">
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label">JK Location ID (Optional)</label>
                <input type="text" class="form-control" v-model="form.jk_location_id" placeholder="e.g. 5">
              </div>
            </div>

            <div class="mb-3">
              <label class="form-label">Jadid Khata Order Webhook URL (Phase 2)</label>
              <input type="url" class="form-control" v-model="form.jk_webhook_url" placeholder="https://business.jadidkhata.com/api/mereswari/orders">
            </div>

            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" id="auto_cats" v-model="form.auto_create_categories">
              <label class="form-check-label" for="auto_cats">Auto-create categories from Jadid Khata</label>
            </div>

            <button type="button" class="btn btn-primary w-100" :disabled="saving" @click="createConnection">
              <span v-if="saving" class="spinner-border spinner-border-sm me-1"></span>
              Create Connection &amp; Generate Keys
            </button>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h5 class="card-title mb-0">Sync API Base URL</h5>
          </div>
          <div class="card-body">
            <div class="input-group input-group-sm mb-2">
              <input type="text" class="form-control font-monospace" :value="api_base_url" readonly>
              <button class="btn btn-outline-secondary" type="button" @click="copyText(api_base_url, 'Base URL')">Copy</button>
            </div>
            <ul class="small text-muted mb-0 ps-3">
              <li><code>POST /ping</code> — Test connection</li>
              <li><code>POST /categories/sync</code> — Create/update categories from Jadid Khata</li>
              <li><code>POST /products/sync</code> — Create/update products (auto-creates categories)</li>
              <li><code>POST /stock/sync</code> — Real-time stock/availability updates</li>
            </ul>
          </div>
        </div>
      </div>

      <div class="col-lg-7">
        <div class="card">
          <div class="card-header">
            <h5 class="card-title mb-0">Connected Stores ({{ connections.length }})</h5>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-sm table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Connection / Store</th>
                    <th>Vertical</th>
                    <th>Synced</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!connections.length">
                    <td colspan="5" class="text-center text-muted py-4">No Jadid Khata stores connected yet.</td>
                  </tr>
                  <tr v-for="conn in connections" :key="conn.id">
                    <td>
                      <div class="fw-semibold">{{ conn.name }}</div>
                      <div class="small text-muted">{{ conn.store_name }} · <code>{{ conn.api_key_masked }}</code></div>
                      <div v-if="conn.last_synced_at" class="small text-muted">Last sync: {{ conn.last_synced_at }}</div>
                    </td>
                    <td><span class="badge bg-soft-info text-info">{{ conn.vertical_label }}</span></td>
                    <td class="small">
                      <div>{{ conn.mapped_categories }} cats</div>
                      <div>{{ conn.mapped_products }} items</div>
                    </td>
                    <td>
                      <button type="button" class="btn btn-sm" :class="conn.is_active ? 'btn-soft-success' : 'btn-soft-secondary'" @click="toggleActive(conn)">
                        {{ conn.is_active ? 'Active' : 'Paused' }}
                      </button>
                    </td>
                    <td class="text-end">
                      <button type="button" class="btn btn-sm btn-soft-warning me-1" @click="rotateSecret(conn)">Rotate</button>
                      <button type="button" class="btn btn-sm btn-soft-danger" @click="removeConnection(conn)">Delete</button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h5 class="card-title mb-0">Recent Sync Logs</h5>
          </div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Time</th>
                    <th>Store</th>
                    <th>Action</th>
                    <th>Result</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-if="!logs.length">
                    <td colspan="4" class="text-center text-muted py-3">No sync activity yet.</td>
                  </tr>
                  <tr v-for="log in logs" :key="log.id">
                    <td class="small text-muted">{{ log.created_at }}</td>
                    <td class="small">{{ log.connection_name }}</td>
                    <td class="small"><code>{{ log.action }}</code></td>
                    <td class="small">
                      <span class="badge me-1" :class="log.status === 'success' ? 'bg-success' : (log.status === 'partial' ? 'bg-warning' : 'bg-danger')">
                        {{ log.status }}
                      </span>
                      {{ log.processed_count }} ok / {{ log.failed_count }} fail
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
