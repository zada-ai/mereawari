<script setup>
import { Head } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import Swal from "sweetalert2";
import { computed, onMounted, reactive, ref } from "vue";
import { useI18n } from "vue-i18n";

const props = defineProps({
  statuses: { type: Array, default: () => [] },
  app_for: String,
});

const { t } = useI18n();

const rows = ref([]);
const counts = ref({});
const paginator = ref({ current_page: 1, last_page: 1, total: 0 });
const loading = ref(true);
const filters = reactive({ type: '', status: '', search: '', limit: 15 });
const selected = ref(null);
const saving = ref(false);
const demo = computed(() => props.app_for === 'demo');

const badge = { new: 'bg-primary', contacted: 'bg-info', approved: 'bg-success', rejected: 'bg-danger' };

const load = async (page = 1) => {
  loading.value = true;
  const { data } = await axios.get('/landing-applications/list', { params: { ...filters, page } });
  rows.value = data.results;
  paginator.value = data.paginator;
  counts.value = data.counts;
  loading.value = false;
};

let timer = null;
const onSearch = () => {
  clearTimeout(timer);
  timer = setTimeout(() => load(1), 350);
};

const open = (row) => {
  selected.value = { ...row };
};

const close = () => {
  selected.value = null;
};

const save = async () => {
  saving.value = true;
  try {
    const { data } = await axios.post(`/landing-applications/update/${selected.value.id}`, { status: selected.value.status, notes: selected.value.notes });
    const index = rows.value.findIndex((row) => row.id === data.application.id);
    if (index !== -1) rows.value[index] = data.application;
    await load(paginator.value.current_page);
    close();
    Swal.fire({
      icon: 'success',
      title: t('success') || 'Saved',
      text: data.sync_message || 'Application updated successfully.',
      timer: 2500,
      showConfirmButton: false,
    });
  } catch (error) {
    Swal.fire(t('error'), t('lcms_save_failed'), 'error');
  } finally {
    saving.value = false;
  }
};

const remove = async (row) => {
  const result = await Swal.fire({ title: t('lcms_delete_confirm'), icon: 'warning', showCancelButton: true });
  if (!result.isConfirmed) return;
  await axios.delete(`/landing-applications/delete/${row.id}`);
  close();
  await load(paginator.value.current_page);
};

const exportUrl = computed(() => `/landing-applications/export?${new URLSearchParams({ type: filters.type, status: filters.status, search: filters.search })}`);

onMounted(() => load());
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_applications')" />
    <PageHeader :title="$t('index')" :pageTitle="$t('lcms_applications')" />
    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader class="border-0">
            <div class="d-flex flex-wrap gap-2 mb-3">
              <span v-for="status in statuses" :key="status" class="badge fs-12" :class="badge[status]">{{ $t(`lcms_status_${status}`) }}: {{ counts[status] ?? 0 }}</span>
            </div>
            <div class="row g-2 align-items-end">
              <div class="col-md-3">
                <input v-model="filters.search" type="search" class="form-control" :placeholder="$t('lcms_search_applications')" @input="onSearch" />
              </div>
              <div class="col-md-2">
                <select v-model="filters.type" class="form-select" @change="load(1)">
                  <option value="">{{ $t('lcms_all_types') }}</option>
                  <option value="vendor">{{ $t('lcms_type_vendor') }}</option>
                  <option value="rider">{{ $t('lcms_type_rider') }}</option>
                </select>
              </div>
              <div class="col-md-2">
                <select v-model="filters.status" class="form-select" @change="load(1)">
                  <option value="">{{ $t('lcms_all_statuses') }}</option>
                  <option v-for="status in statuses" :key="status" :value="status">{{ $t(`lcms_status_${status}`) }}</option>
                </select>
              </div>
              <div class="col-md-auto ms-auto">
                <a :href="exportUrl" class="btn btn-soft-secondary"><i class="ri-download-2-line me-1"></i>{{ $t('lcms_export_csv') }}</a>
              </div>
            </div>
          </BCardHeader>

          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th>{{ $t('lcms_received') }}</th>
                    <th>{{ $t('name') }}</th>
                    <th>{{ $t('lcms_type') }}</th>
                    <th>{{ $t('lcms_contact') }}</th>
                    <th>{{ $t('lcms_city') }}</th>
                    <th>{{ $t('lcms_status') }}</th>
                    <th>{{ $t('action') }}</th>
                  </tr>
                </thead>
                <tbody v-if="rows.length">
                  <tr v-for="row in rows" :key="row.id" :class="{ 'fw-semibold': row.status === 'new' }">
                    <td>{{ new Date(row.created_at).toLocaleString() }}</td>
                    <td>{{ row.name }}</td>
                    <td>{{ $t(`lcms_type_${row.type}`) }}<span v-if="row.module" class="text-muted"> · {{ row.module }}</span></td>
                    <td>{{ row.phone }}<div v-if="row.email" class="text-muted fs-12">{{ row.email }}</div></td>
                    <td>{{ row.city }}</td>
                    <td><span class="badge" :class="badge[row.status]">{{ $t(`lcms_status_${row.status}`) }}</span></td>
                    <td><button class="btn btn-sm btn-primary" @click="open(row)">{{ $t('lcms_review') }}</button></td>
                  </tr>
                </tbody>
                <tbody v-else-if="!loading">
                  <tr><td colspan="7" class="text-center text-muted">{{ $t('lcms_no_applications') }}</td></tr>
                </tbody>
              </table>
            </div>

            <div v-if="paginator.last_page > 1" class="d-flex justify-content-between align-items-center mt-3">
              <span class="text-muted">{{ paginator.total }}</span>
              <div>
                <button class="btn btn-sm btn-light me-1" :disabled="paginator.current_page <= 1" @click="load(paginator.current_page - 1)">&laquo;</button>
                <span class="mx-2">{{ paginator.current_page }} / {{ paginator.last_page }}</span>
                <button class="btn btn-sm btn-light ms-1" :disabled="paginator.current_page >= paginator.last_page" @click="load(paginator.current_page + 1)">&raquo;</button>
              </div>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <BModal :model-value="!!selected" :title="selected?.name" hide-footer centered @update:model-value="(value) => !value && close()">
      <template v-if="selected">
        <dl class="row mb-3">
          <dt class="col-4">{{ $t('lcms_type') }}</dt><dd class="col-8">{{ $t(`lcms_type_${selected.type}`) }}<span v-if="selected.module"> · {{ selected.module }}</span></dd>
          <dt class="col-4">{{ $t('lcms_phone') }}</dt><dd class="col-8"><a :href="`tel:${selected.phone}`">{{ selected.phone }}</a></dd>
          <dt class="col-4">{{ $t('lcms_email') }}</dt><dd class="col-8"><a v-if="selected.email" :href="`mailto:${selected.email}`">{{ selected.email }}</a><span v-else>-</span></dd>
          <dt class="col-4">{{ $t('lcms_city') }}</dt><dd class="col-8">{{ selected.city || '-' }}</dd>
          <dt class="col-4">{{ selected.type === 'vendor' ? $t('lcms_store_name') : $t('lcms_vehicle') }}</dt><dd class="col-8">{{ selected.business || '-' }}</dd>
          <dt class="col-4">{{ $t('lcms_message') }}</dt><dd class="col-8 text-break" style="white-space: pre-line">{{ selected.message || '-' }}</dd>
          <dt class="col-4">{{ $t('lcms_received') }}</dt><dd class="col-8">{{ new Date(selected.created_at).toLocaleString() }}</dd>
        </dl>

        <div class="mb-3">
          <label class="form-label">{{ $t('lcms_status') }}</label>
          <select v-model="selected.status" class="form-select" :disabled="demo">
            <option v-for="status in statuses" :key="status" :value="status">{{ $t(`lcms_status_${status}`) }}</option>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">{{ $t('lcms_notes') }}</label>
          <textarea v-model="selected.notes" rows="3" class="form-control" :disabled="demo"></textarea>
        </div>

        <div class="d-flex justify-content-between">
          <button class="btn btn-soft-danger" :disabled="demo" @click="remove(selected)"><i class="ri-delete-bin-line me-1"></i>{{ $t('delete') }}</button>
          <div>
            <button class="btn btn-light me-2" @click="close">{{ $t('cancel') }}</button>
            <button class="btn btn-primary" :disabled="saving || demo" @click="save">{{ $t('save') }}</button>
          </div>
        </div>
      </template>
    </BModal>
  </Layout>
</template>
