<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import { onMounted, ref } from "vue";

const sections = ref([]);
const loading = ref(true);

const load = async () => {
  const { data } = await axios.get('/landing-sections/list');
  sections.value = data.results;
  loading.value = false;
};

const move = async (index, offset) => {
  const target = index + offset;
  const neighbour = sections.value[target];
  if (!neighbour || neighbour.fixed || neighbour.standalone) return;

  const list = [...sections.value];
  [list[index], list[target]] = [list[target], list[index]];
  sections.value = list;

  await axios.post('/landing-sections/reorder', { ids: list.filter((section) => !section.fixed && !section.standalone).map((section) => section.id) });
};

const toggle = async (section) => {
  const { data } = await axios.post(`/landing-sections/toggle/${section.id}`);
  section.is_active = data.is_active;
};

onMounted(load);
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_landing_sections')" />
    <PageHeader :title="$t('index')" :pageTitle="$t('lcms_landing_sections')" />
    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader class="border-0">
            <p class="text-muted mb-0">{{ $t('lcms_sections_help') }}</p>
          </BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th style="width: 90px">{{ $t('lcms_order') }}</th>
                    <th>{{ $t('lcms_section') }}</th>
                    <th>{{ $t('lcms_active') }}</th>
                    <th>{{ $t('action') }}</th>
                  </tr>
                </thead>
                <tbody v-if="sections.length">
                  <template v-for="(section, index) in sections" :key="section.id">
                  <tr v-if="section.standalone && !sections[index - 1]?.standalone" class="table-light">
                    <td></td>
                    <td colspan="3" class="text-muted fst-italic">{{ $t('lcms_standalone_pages') }}</td>
                  </tr>
                  <tr>
                    <td>
                      <span v-if="section.fixed || section.standalone" class="badge bg-light text-body"><i class="ri-lock-line me-1"></i>{{ $t('lcms_fixed') }}</span>
                      <template v-else>
                        <button class="btn btn-sm btn-soft-secondary me-1" :disabled="index === 0 || sections[index - 1].fixed" @click="move(index, -1)">
                          <i class="ri-arrow-up-line"></i>
                        </button>
                        <button class="btn btn-sm btn-soft-secondary" :disabled="index === sections.length - 1 || sections[index + 1].standalone" @click="move(index, 1)">
                          <i class="ri-arrow-down-line"></i>
                        </button>
                      </template>
                    </td>
                    <td>
                      <div class="fw-semibold">{{ section.label }}</div>
                      <div class="text-muted fs-12 text-wrap" style="max-width: 520px">{{ section.description }}</div>
                    </td>
                    <td>
                      <div v-if="!section.fixed && !section.standalone" class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" :checked="section.is_active" @change="toggle(section)" />
                      </div>
                      <span v-else class="text-muted">{{ $t('lcms_always_shown') }}</span>
                    </td>
                    <td>
                      <Link v-if="section.edit_url" :href="section.edit_url" class="btn btn-sm btn-primary">
                        <i class="bx bxs-edit-alt me-1"></i>{{ $t('edit') }}
                      </Link>
                    </td>
                  </tr>
                  </template>
                  <tr class="table-light">
                    <td></td>
                    <td colspan="3" class="text-muted fst-italic">{{ $t('lcms_footer_fixed') }}</td>
                  </tr>
                </tbody>
                <tbody v-else-if="!loading">
                  <tr><td colspan="4" class="text-center text-muted">{{ $t('no_data_found') }}</td></tr>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
