<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import axios from "axios";
import Swal from "sweetalert2";
import { useI18n } from 'vue-i18n';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Link,
  },
  props: {
    modules: {
      type: Array,
      default: () => [],
    },
  },
  setup(props) {
    const { t } = useI18n();
    return { t };
  },
  data() {
    return {
      moduleState: this.modules.map((module) => ({ ...module })),
    };
  },
  computed: {
    enabledCount() {
      return this.moduleState.filter((module) => module.installed && module.enabled).length;
    },
  },
  methods: {
    async toggleModule(module, nextValue) {
      if (!nextValue && this.enabledCount <= 1) {
        Swal.fire(this.t('error') || 'Error', 'At least one module must stay enabled.', 'warning');
        return;
      }

      const result = await Swal.fire({
        title: `Are you sure you want to ${nextValue ? 'enable' : 'disable'} ${module.label}?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, proceed',
        cancelButtonText: 'Cancel',
      });

      if (!result.isConfirmed) {
        return;
      }

      try {
        await axios.post('/module-settings/update', { module: module.id, enabled: nextValue });
        module.enabled = nextValue;
        Swal.fire('Updated!', `${module.label} has been ${nextValue ? 'enabled' : 'disabled'}.`, 'success');
      } catch (error) {
        Swal.fire('Error', error?.response?.data?.error || 'Failed to update module.', 'error');
      }
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Module Settings" />
    <PageHeader title="Module Settings" pageTitle="Module Settings" />
    <BRow>
      <BCard class="p-0">
        <BCardBody>
          <p class="text-muted mb-4">
            Turn platform modules on or off for this admin panel. At least one module must stay enabled.
          </p>

          <div v-for="module in moduleState" :key="module.id" class="border rounded mb-3">
            <div class="row align-items-center p-3">
              <div class="col-auto">
                <i :class="[module.icon, 'fs-22 text-primary']"></i>
              </div>
              <div class="col">
                <div class="fw-semibold">{{ module.label }}</div>
                <div class="text-muted small" v-if="!module.installed">Not installed</div>
                <div class="text-muted small" v-else-if="!module.core && module.settings_url">
                  <Link :href="module.settings_url" class="ms-0">Open {{ module.label }} settings</Link>
                </div>
              </div>
              <div class="col-auto" v-if="module.installed">
                <div class="form-check form-switch form-switch-md">
                  <input
                    type="checkbox"
                    class="form-check-input"
                    :checked="module.enabled"
                    @change="toggleModule(module, $event.target.checked)"
                  />
                </div>
              </div>
            </div>
          </div>
        </BCardBody>
      </BCard>
    </BRow>
  </Layout>
</template>
