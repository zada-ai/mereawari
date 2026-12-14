<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { errorText } from '../../../composables/courierStatus';

const blank = () => ({
  id: null, code: '', description: '', type: 'percent', value: 10, min_fare: 0, max_discount: '',
  total_uses_limit: '', per_user_limit: 1, first_order_only: false, zone_id: '', service_level: '',
  starts_at: '', ends_at: '', active: true,
});

export default {
  components: { Layout, PageHeader, Head },
  props: {
    promos: { type: Array, default: () => [] },
    zones: { type: Array, default: () => [] },
    app_for: String,
  },
  setup(props) {
    const list = ref(props.promos.map((p) => ({ ...p })));
    const form = ref(null);
    const saving = ref(false);
    const formError = ref('');
    const isDemo = computed(() => props.app_for === 'demo');

    const zoneName = (id) => props.zones.find((z) => z.id === id)?.name || 'All zones';
    const edit = (promo) => {
      formError.value = '';
      form.value = promo ? { ...promo, max_discount: promo.max_discount ?? '', total_uses_limit: promo.total_uses_limit ?? '', per_user_limit: promo.per_user_limit ?? '', zone_id: promo.zone_id || '', service_level: promo.service_level || '', starts_at: promo.starts_at || '', ends_at: promo.ends_at || '' } : blank();
    };
    const summary = (p) => (p.type === 'percent' ? `${p.value}% off` : `${p.value} off`) + (p.max_discount ? ` (up to ${p.max_discount})` : '');
    const status = (p) => {
      if (!p.active) return ['Off', 'bg-secondary'];
      if (p.ends_at && new Date(p.ends_at) < new Date()) return ['Expired', 'bg-warning'];
      if (p.starts_at && new Date(p.starts_at) > new Date()) return ['Scheduled', 'bg-info'];
      if (p.total_uses_limit && p.used >= p.total_uses_limit) return ['Used up', 'bg-warning'];
      return ['Live', 'bg-success'];
    };

    const save = async () => {
      formError.value = '';
      saving.value = true;
      try {
        const f = form.value;
        const body = { ...f };
        ['max_discount', 'total_uses_limit', 'per_user_limit', 'zone_id', 'service_level', 'starts_at', 'ends_at'].forEach((k) => { if (body[k] === '') body[k] = null; });
        const { data } = await axios.post(f.id ? `/courier/admin/promos/${f.id}` : '/courier/admin/promos', body);
        const i = list.value.findIndex((p) => p.id === data.promo.id);
        if (i >= 0) list.value[i] = data.promo; else list.value.unshift(data.promo);
        form.value = null;
      } catch (e) {
        formError.value = errorText(e);
      } finally {
        saving.value = false;
      }
    };

    const toggle = async (p) => {
      try {
        const { data } = await axios.post(`/courier/admin/promos/${p.id}`, { ...p, active: !p.active, max_discount: p.max_discount, zone_id: p.zone_id || null, service_level: p.service_level || null });
        const i = list.value.findIndex((x) => x.id === p.id);
        list.value[i] = data.promo;
      } catch (e) {
        Swal.fire('Could not change it', errorText(e), 'error');
      }
    };

    const remove = async (p) => {
      const ok = await Swal.fire({ title: `Delete ${p.code}?`, icon: 'warning', showCancelButton: true });
      if (!ok.isConfirmed) return;
      try {
        await axios.delete(`/courier/admin/promos/${p.id}`);
        list.value = list.value.filter((x) => x.id !== p.id);
      } catch (e) {
        Swal.fire('Could not delete', errorText(e), 'error');
      }
    };

    return { list, form, saving, formError, isDemo, zoneName, edit, summary, status, save, toggle, remove, zones: props.zones };
  },
};
</script>

<template>
  <Layout>
    <Head title="Courier Promo Codes" />
    <PageHeader title="Promo Codes" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div v-if="isDemo" class="alert alert-warning border-0">Changes are disabled in demo mode.</div>

    <div class="card border-0 shadow-sm">
      <div class="card-header d-flex align-items-center justify-content-between">
        <div>
          <h5 class="mb-0">Promo codes</h5>
          <small class="text-muted">A discount on the delivery fare, before tax. The platform pays for it: drivers are still paid on the full fare. A code comes back to the customer if their job is cancelled or fails and they are refunded in full.</small>
        </div>
        <button class="btn btn-primary btn-sm" @click="edit(null)">+ Add code</button>
      </div>
      <div class="card-body">
        <div v-if="form" class="border rounded p-3 mb-3 bg-light">
          <h6>{{ form.id ? 'Edit promo code' : 'New promo code' }}</h6>
          <div v-if="formError" class="alert alert-danger py-2 small">{{ formError }}</div>
          <div class="row g-2">
            <div class="col-md-3"><label class="form-label small mb-1">Code</label><input v-model="form.code" class="form-control form-control-sm text-uppercase" maxlength="40" placeholder="WELCOME20" /></div>
            <div class="col-md-5"><label class="form-label small mb-1">Note (for you)</label><input v-model="form.description" class="form-control form-control-sm" maxlength="190" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Type</label><select v-model="form.type" class="form-select form-select-sm"><option value="percent">Percent</option><option value="flat">Flat amount</option></select></div>
            <div class="col-md-2"><label class="form-label small mb-1">{{ form.type === 'percent' ? 'Percent off' : 'Amount off' }}</label><input v-model.number="form.value" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Min fare</label><input v-model.number="form.min_fare" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Max discount</label><input v-model="form.max_discount" type="number" min="0" step="0.01" class="form-control form-control-sm" placeholder="no cap" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Total uses</label><input v-model="form.total_uses_limit" type="number" min="1" class="form-control form-control-sm" placeholder="unlimited" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Uses per customer</label><input v-model="form.per_user_limit" type="number" min="1" class="form-control form-control-sm" placeholder="unlimited" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Delivery speed</label><select v-model="form.service_level" class="form-select form-select-sm"><option value="">Any</option><option value="standard">Standard</option><option value="express">Express</option><option value="scheduled">Scheduled</option></select></div>
            <div class="col-md-3"><label class="form-label small mb-1">Zone</label><select v-model="form.zone_id" class="form-select form-select-sm"><option value="">All zones</option><option v-for="z in zones" :key="z.id" :value="z.id">{{ z.name }}</option></select></div>
            <div class="col-md-3"><label class="form-label small mb-1">Starts</label><input v-model="form.starts_at" type="datetime-local" class="form-control form-control-sm" /></div>
            <div class="col-md-3"><label class="form-label small mb-1">Ends</label><input v-model="form.ends_at" type="datetime-local" class="form-control form-control-sm" /></div>
            <div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch"><input id="promo-first" v-model="form.first_order_only" type="checkbox" class="form-check-input" /><label for="promo-first" class="form-check-label">First order only</label></div></div>
            <div class="col-md-3 d-flex align-items-end"><div class="form-check form-switch"><input id="promo-active" v-model="form.active" type="checkbox" class="form-check-input" /><label for="promo-active" class="form-check-label">Active</label></div></div>
          </div>
          <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary btn-sm" :disabled="saving || isDemo" @click="save">{{ saving ? 'Saving…' : 'Save code' }}</button>
            <button class="btn btn-light btn-sm" @click="form = null">Cancel</button>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active"><tr><th>Code</th><th>Discount</th><th>Where</th><th>Used</th><th>Given away</th><th>Valid</th><th>Status</th><th></th></tr></thead>
            <tbody v-if="list.length">
              <tr v-for="p in list" :key="p.id">
                <td><code>{{ p.code }}</code><div class="small text-muted">{{ p.description }}</div></td>
                <td>{{ summary(p) }}<div v-if="p.min_fare > 0" class="small text-muted">min fare {{ p.min_fare }}</div></td>
                <td>{{ zoneName(p.zone_id) }}<span v-if="p.service_level" class="text-capitalize"> · {{ p.service_level }}</span><span v-if="p.first_order_only"> · first order</span></td>
                <td>{{ p.used }}<span v-if="p.total_uses_limit"> / {{ p.total_uses_limit }}</span></td>
                <td>{{ p.discounted }}</td>
                <td class="small">{{ p.starts_at ? p.starts_at.replace('T', ' ') : '—' }} → {{ p.ends_at ? p.ends_at.replace('T', ' ') : 'no end' }}</td>
                <td><span class="badge" :class="status(p)[1]">{{ status(p)[0] }}</span></td>
                <td>
                  <button class="btn btn-soft-secondary btn-sm m-1" :disabled="isDemo" @click="toggle(p)">{{ p.active ? 'Switch off' : 'Switch on' }}</button>
                  <button class="btn btn-soft-warning btn-sm m-1" @click="edit(p)"><i class="bx bxs-edit-alt"></i></button>
                  <button class="btn btn-soft-danger btn-sm m-1" :disabled="isDemo" @click="remove(p)"><i class="bx bx-trash"></i></button>
                </td>
              </tr>
            </tbody>
            <tbody v-else><tr><td colspan="8" class="text-center py-4 text-muted">No promo codes yet.</td></tr></tbody>
          </table>
        </div>
      </div>
    </div>
  </Layout>
</template>
