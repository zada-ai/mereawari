<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { errorText } from '../../../composables/courierStatus';

const blank = () => ({ id: null, code: '', applies_to: 'both', is_system: false, requires_note: false, active: true, sort_order: 0, used: 0, translations: {} });

export default {
  components: { Layout, PageHeader, Head },
  props: {
    actor: { type: String, default: 'customer' },
    reasons: { type: Array, default: () => [] },
    languages: { type: Array, default: () => [] },
    default_locale: { type: String, default: 'en' },
    ai_enabled: Boolean,
    app_for: String,
  },
  setup(props) {
    const list = ref(props.reasons.map((r) => ({ ...r })));
    const form = ref(null);
    const activeLocale = ref(props.default_locale);
    const saving = ref(false);
    const translating = ref(false);
    const formError = ref('');
    const isDemo = computed(() => props.app_for === 'demo');
    const isDriver = props.actor === 'driver';
    const base = isDriver ? '/courier/admin/failure-reasons' : '/courier/admin/cancellation-reasons';

    const row = (locale) => {
      if (!form.value.translations[locale]) form.value.translations[locale] = { label: '' };
      return form.value.translations[locale];
    };
    const labelOf = (r) => r.translations?.[props.default_locale]?.label || Object.values(r.translations || {})[0]?.label || r.code;
    const filled = (locale) => !!form.value?.translations?.[locale]?.label;

    const edit = (reason) => {
      formError.value = '';
      form.value = reason ? JSON.parse(JSON.stringify(reason)) : blank();
      if (Array.isArray(form.value.translations)) form.value.translations = {};
      activeLocale.value = props.default_locale;
    };

    const save = async () => {
      formError.value = '';
      saving.value = true;
      try {
        const f = form.value;
        const translations = {};
        props.languages.forEach((l) => { translations[l.code] = { label: f.translations[l.code]?.label || '' }; });
        const { data } = await axios.post(f.id ? `${base}/${f.id}` : base, {
          code: f.code, applies_to: f.applies_to, requires_note: !!f.requires_note, active: !!f.active, sort_order: f.sort_order || 0, translations,
        });
        const saved = data.reason;
        const i = list.value.findIndex((r) => r.id === saved.id);
        if (i >= 0) list.value[i] = saved; else list.value.push(saved);
        list.value.sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
        form.value = null;
      } catch (e) {
        formError.value = errorText(e);
      } finally {
        saving.value = false;
      }
    };

    const remove = async (reason) => {
      const ok = await Swal.fire({ title: `Delete "${labelOf(reason)}"?`, icon: 'warning', showCancelButton: true });
      if (!ok.isConfirmed) return;
      try {
        await axios.delete(`${base}/${reason.id}`);
        list.value = list.value.filter((r) => r.id !== reason.id);
      } catch (e) {
        Swal.fire('Could not delete', errorText(e), 'error');
      }
    };

    const translate = async () => {
      const source = form.value.translations[props.default_locale];
      if (!source?.label) { formError.value = 'Fill in the default language first.'; return; }
      formError.value = '';
      translating.value = true;
      try {
        const { data } = await axios.post(`${base}/translate`, {
          kind: 'category', from: props.default_locale, to: activeLocale.value, fields: { name: source.label, description: '' },
        });
        row(activeLocale.value).label = data.fields.name;
      } catch (e) {
        formError.value = errorText(e);
      } finally {
        translating.value = false;
      }
    };

    return { isDriver, list, form, activeLocale, saving, translating, formError, isDemo, row, labelOf, filled, edit, save, remove, translate, languages: props.languages, default_locale: props.default_locale, ai_enabled: props.ai_enabled };
  },
};
</script>

<template>
  <Layout>
    <Head :title="isDriver ? 'Driver Failure Reasons' : 'Cancellation Reasons'" />
    <PageHeader :title="isDriver ? 'Driver Failure Reasons' : 'Cancellation Reasons'" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div v-if="isDemo" class="alert alert-warning border-0">Changes are disabled in demo mode.</div>

    <div class="card border-0 shadow-sm">
      <div class="card-header d-flex align-items-center justify-content-between">
        <div>
          <h5 class="mb-0">{{ isDriver ? 'Why could the driver not finish a stop?' : 'Why are customers cancelling?' }}</h5>
          <small v-if="!isDriver" class="text-muted">Customers pick one of these when they cancel a parcel job. Turn on "must pick a reason" in Settings once everyone has updated the app.</small>
          <small v-else class="text-muted">Drivers pick one of these when they cannot pickup or deliver. The built-in reasons decide the call-out fee and the return trip, so they can be reworded but not removed; reasons you add are recorded and reviewed but carry no automatic fee or return.</small>
        </div>
        <button class="btn btn-primary btn-sm" @click="edit(null)">+ Add reason</button>
      </div>
      <div class="card-body">
        <div v-if="form" class="border rounded p-3 mb-3 bg-light">
          <h6>{{ form.id ? 'Edit reason' : 'New reason' }}</h6>
          <div v-if="formError" class="alert alert-danger py-2 small">{{ formError }}</div>
          <div class="row g-2 mb-3">
            <div class="col-md-4"><label class="form-label small mb-1">Code</label><input v-model="form.code" class="form-control form-control-sm" maxlength="40" placeholder="changed_mind" :disabled="form.used > 0 || form.is_system" /><small v-if="form.is_system" class="text-muted">Built-in, so the code is fixed.</small><small v-else-if="form.used > 0" class="text-muted">Used by {{ form.used }} job(s), so the code is fixed.</small></div>
            <div v-if="isDriver" class="col-md-2"><label class="form-label small mb-1">Offered at</label><select v-model="form.applies_to" class="form-select form-select-sm" :disabled="form.is_system"><option value="both">Pickup and drop-off</option><option value="pickup">Pickups only</option><option value="dropoff">Drop-offs only</option></select></div>
            <div class="col-md-2"><label class="form-label small mb-1">Sort order</label><input v-model.number="form.sort_order" type="number" min="0" class="form-control form-control-sm" /></div>
            <div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch"><input id="cr-note" v-model="form.requires_note" type="checkbox" class="form-check-input" /><label for="cr-note" class="form-check-label">Ask for a note</label></div></div>
            <div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch"><input id="cr-active" v-model="form.active" type="checkbox" class="form-check-input" :disabled="form.is_system" /><label for="cr-active" class="form-check-label">Active</label></div></div>
          </div>
          <ul class="nav nav-tabs nav-tabs-custom mb-3">
            <li v-for="l in languages" :key="l.code" class="nav-item">
              <a href="#" class="nav-link" :class="{ active: activeLocale === l.code }" @click.prevent="activeLocale = l.code">
                {{ l.name }}<span v-if="l.is_default" class="badge bg-primary-subtle text-primary ms-1">Default</span><i v-if="filled(l.code)" class="ri-check-line text-success ms-1"></i>
              </a>
            </li>
          </ul>
          <div class="row g-2">
            <div class="col-md-8"><label class="form-label small mb-1">What the customer sees</label><input v-model="row(activeLocale).label" class="form-control form-control-sm" maxlength="120" :dir="languages.find((l) => l.code === activeLocale)?.direction === 'rtl' ? 'rtl' : 'ltr'" /></div>
          </div>
          <div v-if="ai_enabled && activeLocale !== default_locale" class="mt-2">
            <button class="btn btn-soft-primary btn-sm" type="button" :disabled="translating" @click="translate">{{ translating ? 'Translating…' : 'Translate from default language' }}</button>
            <small class="text-muted ms-2">Review the result, then save.</small>
          </div>
          <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary btn-sm" :disabled="saving || isDemo" @click="save">{{ saving ? 'Saving…' : 'Save reason' }}</button>
            <button class="btn btn-light btn-sm" @click="form = null">Cancel</button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active"><tr><th>Order</th><th>Reason</th><th>Code</th><th v-if="isDriver">Offered at</th><th>Note asked</th><th>Used</th><th>Active</th><th></th></tr></thead>
            <tbody v-if="list.length">
              <tr v-for="r in list" :key="r.id">
                <td>{{ r.sort_order }}</td><td>{{ labelOf(r) }} <span v-if="r.is_system" class="badge bg-light text-dark">built-in</span></td><td><code>{{ r.code }}</code></td><td v-if="isDriver" class="text-capitalize">{{ r.applies_to === 'both' ? 'Pickup + drop-off' : r.applies_to }}</td>
                <td>{{ r.requires_note ? 'Yes' : '—' }}</td><td>{{ r.used }}</td>
                <td><span class="badge" :class="r.active ? 'bg-success' : 'bg-secondary'">{{ r.active ? 'Yes' : 'No' }}</span></td>
                <td>
                  <button class="btn btn-soft-warning btn-sm m-1" @click="edit(r)"><i class="bx bxs-edit-alt"></i></button>
                  <button v-if="!r.is_system" class="btn btn-soft-danger btn-sm m-1" :disabled="isDemo" @click="remove(r)"><i class="bx bx-trash"></i></button>
                </td>
              </tr>
            </tbody>
            <tbody v-else><tr><td colspan="7" class="text-center py-4 text-muted">No reasons yet.</td></tr></tbody>
          </table>
        </div>
      </div>
    </div>
  </Layout>
</template>
