<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import { onMounted, ref } from "vue";

const pages = ref([]);
const loading = ref(true);

onMounted(async () => {
  const { data } = await axios.get('/landing-legal-pages/list');
  pages.value = data.results;
  loading.value = false;
});
</script>

<template>
  <Layout>
    <Head :title="$t('lcms_legal_pages')" />
    <PageHeader :title="$t('index')" :pageTitle="$t('lcms_legal_pages')" />
    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader class="border-0">
            <p class="text-muted mb-0">{{ $t('lcms_pages_help') }}</p>
          </BCardHeader>
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <div class="table-responsive">
              <table class="table align-middle table-nowrap">
                <thead class="table-active">
                  <tr>
                    <th>{{ $t('title') }}</th>
                    <th>URL</th>
                    <th>{{ $t('lcms_languages_done') }}</th>
                    <th>{{ $t('action') }}</th>
                  </tr>
                </thead>
                <tbody v-if="pages.length">
                  <tr v-for="item in pages" :key="item.id">
                    <td>{{ item.title }}</td>
                    <td><code>/{{ item.slug }}</code></td>
                    <td><span v-for="locale in item.translated_locales" :key="locale" class="badge bg-success-subtle text-success me-1">{{ locale }}</span></td>
                    <td>
                      <Link :href="`/landing-legal-pages/edit/${item.id}`" class="btn btn-sm btn-primary">
                        <i class="bx bxs-edit-alt me-1"></i>{{ $t('edit') }}
                      </Link>
                    </td>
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
