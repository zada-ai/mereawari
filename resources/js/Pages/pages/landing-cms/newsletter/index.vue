<script setup>
import { Head } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import Swal from "sweetalert2";
import { computed, onMounted, reactive, ref } from "vue";
import { useI18n } from "vue-i18n";

const props = defineProps({ app_for: String });
const { t } = useI18n();

const rows = ref([]);
const counts = ref({ active: 0, unsubscribed: 0 });
const paginator = ref({ current_page: 1, last_page: 1, total: 0 });
const loading = ref(true);
const filters = reactive({ status: '', search: '', limit: 15 });
const demo = computed(() => props.app_for === 'demo');

const load = async (page = 1) => {
  loading.value = true;
  const { data } = await axios.get('/landing-newsletter/list', { params: { ...filters, page } });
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

const toggle = async (row) => {
  await axios.post(`/landing-newsletter/toggle/${row.id}`);
  await load(paginator.value.current_page);
};

const remove = async (row) => {
  const result = await Swal.fire({ title: t('lcms_delete_confirm'), icon: 'warning', showCancelButton: true });
  if (!result.isConfirmed) return;
  await axios.delete(`/landing-newsletter/delete/${row.id}`);
  await load(paginator.value.current_page);
};

const exportUrl = computed(() => `/landing-newsletter/export?${new URLSearchParams({ status: filters.status, search: filters.search })}`);

onMounted(() => load());
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_newsletter')" />
    <PageHeader :title="$t('index')" :pageTitle="$t('lcms_newsletter')" />
    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader class="border-0">
            <div class="d-flex flex-wrap gap-2 mb-3">
              <span class="badge bg-success fs-12">{{ $t('lcms_subscribed') }}: {{ counts.active }}</span>
              <span class="badge bg-secondary fs-12">{{ $t('lcms_unsubscribed') }}: {{ counts.unsubscribed }}</span>
            </div>
            <div class="row g-2 align-items-end">
              <div class="col-md-4">
                <input v-model="filters.search" type="search" class="form-control" :placeholder="$t('lcms_search_email')" @input="onSearch" />
              </div>
              <div class="col-md-3">
                <select v-model="filters.status" class="form-select" @change="load(1)">
                  <option value="">{{ $t('lcms_all_statuses') }}</option>
                  <option value="active">{{ $t('lcms_subscribed') }}</option>
                  <option value="unsubscribed">{{ $t('lcms_unsubscribed') }}</option>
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
                    <th>{{ $t('lcms_email') }}</th>
                    <th>{{ $t('languages') }}</th>
                    <th>{{ $t('lcms_subscribed_on') }}</th>
                    <th>{{ $t('lcms_status') }}</th>
                    <th>{{ $t('action') }}</th>
                  </tr>
                </thead>
                <tbody v-if="rows.length">
                  <tr v-for="row in rows" :key="row.id">
                    <td>{{ row.email }}</td>
                    <td>{{ row.locale }}</td>
                    <td>{{ new Date(row.created_at).toLocaleDateString() }}</td>
                    <td><span class="badge" :class="row.unsubscribed_at ? 'bg-secondary' : 'bg-success'">{{ row.unsubscribed_at ? $t('lcms_unsubscribed') : $t('lcms_subscribed') }}</span></td>
                    <td>
                      <button class="btn btn-sm btn-soft-secondary me-1" :disabled="demo" @click="toggle(row)">{{ row.unsubscribed_at ? $t('lcms_resubscribe') : $t('lcms_unsubscribe') }}</button>
                      <button class="btn btn-sm btn-soft-danger" :disabled="demo" @click="remove(row)"><i class="ri-delete-bin-line"></i></button>
                    </td>
                  </tr>
                </tbody>
                <tbody v-else-if="!loading">
                  <tr><td colspan="5" class="text-center text-muted">{{ $t('lcms_no_subscribers') }}</td></tr>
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
  </Layout>
</template>
