<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { onMounted, reactive, ref } from 'vue';
import axios from 'axios';

const PRESETS = [
  { key: 'today', label: 'Today' },
  { key: '7d', label: 'Last 7 days' },
  { key: '30d', label: 'Last 30 days' },
  { key: 'mtd', label: 'Month to date' },
];

export default {
  components: { Layout, PageHeader, Head },
  props: {
    app_for: String,
    filters: { type: Object, default: () => ({}) },
  },
  setup(props) {
    const loading = ref(false);
    const error = ref('');
    const summary = ref({});
    const daily = ref([]);

    const form = reactive({
      preset: props.filters?.preset || '30d',
      label: props.filters?.label || 'Last 30 days',
    });

    const summaryCards = [
      { key: 'sessions_started', label: 'Sessions started' },
      { key: 'messages_in', label: 'Messages received' },
      { key: 'messages_out', label: 'Messages sent' },
      { key: 'bookings_taxi', label: 'Taxi bookings' },
      { key: 'bookings_delivery', label: 'Delivery bookings' },
      { key: 'handoffs', label: 'Human handoffs' },
      { key: 'avg_rating', label: 'Avg. driver rating' },
    ];

    const load = async () => {
      loading.value = true;
      error.value = '';
      try {
        const { data } = await axios.get('/whatsapp/admin/reports/data', {
          params: { preset: form.preset },
        });
        summary.value = data.summary;
        daily.value = data.daily;
        form.label = data.filters.label;
      } catch (e) {
        error.value = 'Could not load report data.';
      } finally {
        loading.value = false;
      }
    };

    const selectPreset = (key) => {
      form.preset = key;
      load();
    };

    onMounted(load);

    return { form, PRESETS, summaryCards, summary, daily, loading, error, selectPreset };
  },
};
</script>

<template>
  <Layout>
    <Head title="WhatsApp Reports" />
    <PageHeader title="Reports" pageTitle="WhatsApp" />

    <div class="d-flex align-items-center gap-2 mb-3">
      <button
        v-for="preset in PRESETS"
        :key="preset.key"
        class="btn btn-sm"
        :class="form.preset === preset.key ? 'btn-primary' : 'btn-outline-secondary'"
        @click="selectPreset(preset.key)"
      >
        {{ preset.label }}
      </button>
      <span class="text-muted small ms-2">{{ form.label }}</span>
    </div>

    <div v-if="error" class="alert alert-danger">{{ error }}</div>

    <div class="row g-3 mb-3">
      <div v-for="card in summaryCards" :key="card.key" class="col-6 col-md-3">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-muted small">{{ card.label }}</div>
            <div class="fs-4 fw-semibold">
              {{ summary[card.key] ?? (loading ? '…' : '—') }}
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h6 class="mb-3">Daily trend</h6>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead>
              <tr>
                <th>Day</th>
                <th class="text-end">Sessions started</th>
                <th class="text-end">Bookings</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in daily" :key="row.day">
                <td>{{ row.day }}</td>
                <td class="text-end">{{ row.sessions }}</td>
                <td class="text-end">{{ row.bookings }}</td>
              </tr>
              <tr v-if="!daily.length && !loading">
                <td colspan="3" class="text-center text-muted">No data in this range</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </Layout>
</template>
