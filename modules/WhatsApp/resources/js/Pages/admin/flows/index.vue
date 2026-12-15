<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed, onMounted, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: {
    app_for: String,
    flows: { type: Array, default: () => [] },
    languages: { type: Array, default: () => [] },
  },
  setup(props) {
    const selectedFlowCode = ref(props.flows[0]?.code || 'root');
    const steps = ref([]);
    const loadingSteps = ref(false);

    const editingStep = ref(null);
    const activeLanguageCode = ref('');
    // formsByLanguage[stepId][languageCode] = { prompt, error_message, buttons }
    const formsByLanguage = ref({});

    const baseLanguage = computed(
      () => props.languages.find((l) => l.default_status) || props.languages[0] || { code: 'en', name: 'Default' }
    );

    const fetchSteps = async () => {
      loadingSteps.value = true;
      try {
        const { data } = await axios.get('/whatsapp/admin/flows/steps', {
          params: { flow: selectedFlowCode.value },
        });
        steps.value = data.results || [];
      } finally {
        loadingSteps.value = false;
      }
    };

    watch(selectedFlowCode, fetchSteps);
    onMounted(fetchSteps);

    const hasError = (step) => !!(step.validation_rules && step.validation_rules.error !== undefined);
    const baseButtons = (step) => (step.action_config && Array.isArray(step.action_config.buttons) ? step.action_config.buttons : []);

    const buildFormFor = (step, languageCode) => {
      const buttons = baseButtons(step);

      if (languageCode === baseLanguage.value.code) {
        return {
          prompt: step.prompt || '',
          error_message: hasError(step) ? step.validation_rules.error || '' : null,
          buttons: buttons.map((b) => ({ id: b.id, title: b.title || '' })),
        };
      }

      const translation = (step.translations || []).find((t) => t.language === languageCode);

      return {
        prompt: translation?.prompt || '',
        error_message: hasError(step) ? translation?.error_message || '' : null,
        buttons: buttons.map((b) => {
          const override = (translation?.buttons || []).find((ov) => ov.id === b.id);
          return { id: b.id, title: override?.title || '' };
        }),
      };
    };

    const openEditor = (step) => {
      editingStep.value = step;
      formsByLanguage.value = {};
      props.languages.forEach((lang) => {
        formsByLanguage.value[lang.code] = buildFormFor(step, lang.code);
      });
      activeLanguageCode.value = baseLanguage.value.code;
    };

    const closeEditor = () => {
      editingStep.value = null;
      formsByLanguage.value = {};
    };

    const currentForm = computed(() => formsByLanguage.value[activeLanguageCode.value] || { prompt: '', error_message: null, buttons: [] });

    const saving = ref(false);

    const save = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const step = editingStep.value;
      const form = currentForm.value;
      const isBase = activeLanguageCode.value === baseLanguage.value.code;

      const payload = {
        prompt: form.prompt,
        ...(form.error_message !== null ? { error_message: form.error_message } : {}),
        ...(form.buttons.length ? { buttons: form.buttons } : {}),
      };

      saving.value = true;
      try {
        if (isBase) {
          const { data } = await axios.post(`/whatsapp/admin/flows/steps/${step.id}`, payload);
          Object.assign(step, data.step);
        } else {
          await axios.post(`/whatsapp/admin/flows/steps/${step.id}/translations/${activeLanguageCode.value}`, payload);
          await fetchSteps();
          const refreshed = steps.value.find((s) => s.id === step.id);
          if (refreshed) {
            editingStep.value = refreshed;
            props.languages.forEach((lang) => {
              formsByLanguage.value[lang.code] = buildFormFor(refreshed, lang.code);
            });
          }
        }
        Swal.fire('Success', 'Saved.', 'success');
      } catch (e) {
        Swal.fire('Error', e.response?.data?.alertMessage || e.response?.data?.message || 'Save failed', 'error');
      } finally {
        saving.value = false;
      }
    };

    const promptPreview = (step) => (step.prompt || '').slice(0, 90);

    return {
      selectedFlowCode,
      steps,
      loadingSteps,
      editingStep,
      activeLanguageCode,
      currentForm,
      baseLanguage,
      saving,
      hasError,
      baseButtons,
      openEditor,
      closeEditor,
      save,
      promptPreview,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="WhatsApp Flow Editor" />
    <PageHeader title="Flow Editor" pageTitle="WhatsApp" />

    <div class="card mb-3">
      <div class="card-body">
        <div class="row g-2 align-items-center">
          <div class="col-md-4">
            <label class="form-label">Flow</label>
            <select class="form-select" v-model="selectedFlowCode">
              <option v-for="flow in flows" :key="flow.code" :value="flow.code">
                {{ flow.name }} ({{ flow.code }})
              </option>
            </select>
          </div>
          <div class="col-md-8">
            <p class="text-muted mb-0 mt-4 mt-md-0">
              Edit the bot's prompts, error messages, and button labels. Structural wiring (step order, actions,
              branching) is not editable here.
            </p>
          </div>
        </div>
      </div>
    </div>

    <div class="row">
      <div :class="editingStep ? 'col-lg-6' : 'col-12'">
        <div class="card">
          <div class="card-body">
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Key</th>
                    <th>Type</th>
                    <th>Prompt (base)</th>
                    <th></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="step in steps" :key="step.id" :class="{ 'table-active': editingStep && editingStep.id === step.id }">
                    <td><code>{{ step.key }}</code></td>
                    <td><span class="badge bg-secondary-subtle text-secondary">{{ step.type }}</span></td>
                    <td class="small">{{ promptPreview(step) || '—' }}</td>
                    <td class="text-nowrap">
                      <button
                        class="btn btn-sm btn-soft-primary"
                        :disabled="!step.prompt && !hasError(step) && !baseButtons(step).length"
                        @click="openEditor(step)"
                      >
                        Edit text
                      </button>
                    </td>
                  </tr>
                  <tr v-if="!loadingSteps && !steps.length">
                    <td colspan="4" class="text-center text-muted py-4">No steps found for this flow.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>

      <div class="col-lg-6" v-if="editingStep">
        <div class="card">
          <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">
              Edit <code>{{ editingStep.key }}</code>
            </h5>
            <button class="btn btn-sm btn-soft-secondary" @click="closeEditor">Close</button>
          </div>
          <div class="card-body">
            <ul class="nav nav-tabs mb-3">
              <li class="nav-item" v-for="lang in languages" :key="lang.code">
                <a
                  class="nav-link"
                  href="#"
                  :class="{ active: activeLanguageCode === lang.code }"
                  @click.prevent="activeLanguageCode = lang.code"
                >
                  {{ lang.name }}<span v-if="lang.code === baseLanguage.code"> (default)</span>
                </a>
              </li>
            </ul>

            <div class="mb-3">
              <label class="form-label">Prompt</label>
              <textarea class="form-control" rows="3" v-model="currentForm.prompt"></textarea>
              <div class="form-text" v-if="activeLanguageCode !== baseLanguage.code">
                Leave blank to fall back to the {{ baseLanguage.name }} text.
              </div>
            </div>

            <div class="mb-3" v-if="currentForm.error_message !== null">
              <label class="form-label">Error message (shown on invalid replies)</label>
              <textarea class="form-control" rows="2" v-model="currentForm.error_message"></textarea>
              <div class="form-text" v-if="activeLanguageCode !== baseLanguage.code">
                Leave blank to fall back to the {{ baseLanguage.name }} text.
              </div>
            </div>

            <div class="mb-3" v-if="currentForm.buttons.length">
              <label class="form-label">Button labels</label>
              <div class="row g-2 mb-2" v-for="button in currentForm.buttons" :key="button.id">
                <div class="col-4">
                  <input class="form-control" disabled :value="button.id" />
                </div>
                <div class="col-8">
                  <input class="form-control" v-model="button.title" :placeholder="activeLanguageCode !== baseLanguage.code ? 'Inherits ' + baseLanguage.name + ' label' : ''" />
                </div>
              </div>
            </div>

            <button class="btn btn-primary" :disabled="saving" @click="save">
              {{ saving ? 'Saving...' : 'Save' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
