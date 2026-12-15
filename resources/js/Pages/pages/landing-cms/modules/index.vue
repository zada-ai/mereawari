<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import { onMounted, ref } from "vue";

const modules = ref([]);
const loading = ref(true);
const message = ref("");

const load = async () => {
  const { data } = await axios.get('/landing-modules/list');
  modules.value = data.results;
  loading.value = false;
};

const move = async (index, offset) => {
  const target = index + offset;
  if (target < 0 || target >= modules.value.length) return;

  const list = [...modules.value];
  [list[index], list[target]] = [list[target], list[index]];
  modules.value = list;

  await axios.post('/landing-modules/reorder', { ids: list.map((module) => module.id) });
};

const toggle = async (module) => {
  const { data } = await axios.post(`/landing-modules/toggle/${module.id}`);
  module.is_active = data.is_active;
};

onMounted(load);
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_landing_modules')" />
    <PageHeader :title="$t('index')" :pageTitle="$t('lcms_landing_modules')" />
    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader class="border-0">
            <p class="text-muted mb-0">{{ $t('lcms_modules_help') }}</p>
          </BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th style="width: 90px">{{ $t('lcms_order') }}</th>
                    <th>{{ $t('lcms_module') }}</th>
                    <th>{{ $t('lcms_languages_done') }}</th>
                    <th>{{ $t('lcms_active') }}</th>
                    <th>{{ $t('action') }}</th>
                  </tr>
                </thead>
                <tbody v-if="modules.length">
                  <tr v-for="(module, index) in modules" :key="module.id">
                    <td>
                      <button class="btn btn-sm btn-soft-secondary me-1" :disabled="index === 0" @click="move(index, -1)">
                        <i class="ri-arrow-up-line"></i>
                      </button>
                      <button class="btn btn-sm btn-soft-secondary" :disabled="index === modules.length - 1" @click="move(index, 1)">
                        <i class="ri-arrow-down-line"></i>
                      </button>
                    </td>
                    <td>
                      <div class="d-flex align-items-center">
                        <span class="avatar-xs me-3 d-inline-flex align-items-center justify-content-center rounded bg-light fs-20">
                          <img v-if="module.image_url" :src="module.image_url" :alt="module.name" class="avatar-xs rounded" />
                          <i v-else :class="module.icon || 'ri-apps-2-line'"></i>
                        </span>
                        <div>
                          <div class="fw-semibold">{{ module.name }}</div>
                          <div class="text-muted fs-12">{{ module.tagline }}</div>
                        </div>
                      </div>
                    </td>
                    <td>
                      <span v-for="locale in module.translated_locales" :key="locale" class="badge bg-success-subtle text-success me-1">{{ locale }}</span>
                    </td>
                    <td>
                      <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" :checked="module.is_active" @change="toggle(module)" />
                      </div>
                    </td>
                    <td>
                      <Link :href="`/landing-modules/edit/${module.id}`" class="btn btn-sm btn-primary">
                        <i class="bx bxs-edit-alt me-1"></i>{{ $t('edit') }}
                      </Link>
                    </td>
                  </tr>
                </tbody>
                <tbody v-else-if="!loading">
                  <tr><td colspan="5" class="text-center text-muted">{{ $t('no_data_found') }}</td></tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
