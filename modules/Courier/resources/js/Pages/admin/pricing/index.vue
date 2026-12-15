<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { errorText } from '../../../composables/courierStatus';

const blankRule = () => ({
  id: null, zone_id: '', vehicle_type_id: '', service_level: 'standard',
  base_fare: 40, base_distance_km: 2, per_km_fare: 10, per_extra_stop_fare: 15, min_fare: 40,
  express_multiplier: 1.5, platform_commission_percent: 20, cod_fee_percent: 0, active: true,
});
const blankTier = () => ({
  id: null, code: '', name: '', max_weight_kg: '', max_length_cm: '', max_width_cm: '', max_height_cm: '',
  fare_amount: 0, sort_order: 0, active: true,
});

export default {
  components: { Layout, PageHeader, Head },
  props: {
    rules: { type: Array, default: () => [] },
    tiers: { type: Array, default: () => [] },
    zones: { type: Array, default: () => [] },
    vehicle_types: { type: Array, default: () => [] },
    app_for: String,
  },
  setup(props) {
    const ruleList = ref(props.rules.map((r) => ({ ...r })));
    const tierList = ref(props.tiers.map((t) => ({ ...t })));
    const ruleForm = ref(null);
    const tierForm = ref(null);
    const saving = ref(false);
    const formError = ref('');

    const zoneName = (id) => (id ? props.zones.find((z) => z.id === id)?.name ?? 'Unknown zone' : 'All zones');
    const vehicleName = (id) => (id ? props.vehicle_types.find((v) => v.id === id)?.name ?? 'Unknown vehicle' : 'All vehicles');
    const isDemo = computed(() => props.app_for === 'demo');

    const clean = (obj) => Object.fromEntries(Object.entries(obj).map(([k, v]) => [k, v === '' ? null : v]));

    const editRule = (rule) => { formError.value = ''; ruleForm.value = rule ? { ...rule, zone_id: rule.zone_id ?? '', vehicle_type_id: rule.vehicle_type_id ?? '' } : blankRule(); };
    const editTier = (tier) => { formError.value = ''; tierForm.value = tier ? { ...tier, max_weight_kg: tier.max_weight_kg ?? '', max_length_cm: tier.max_length_cm ?? '', max_width_cm: tier.max_width_cm ?? '', max_height_cm: tier.max_height_cm ?? '' } : blankTier(); };

    const save = async (kind) => {
      if (isDemo.value) { Swal.fire('Error', 'You are not authorised', 'error'); return; }
      const form = kind === 'rule' ? ruleForm.value : tierForm.value;
      const base = kind === 'rule' ? '/courier/admin/pricing/rules' : '/courier/admin/pricing/tiers';
      saving.value = true;
      formError.value = '';
      try {
        const { data } = await axios.post(form.id ? `${base}/${form.id}` : base, clean(form));
        const list = kind === 'rule' ? ruleList : tierList;
        const saved = data[kind];
        const index = list.value.findIndex((x) => x.id === saved.id);
        if (index >= 0) list.value.splice(index, 1, saved); else list.value.push(saved);
        if (kind === 'tier') tierList.value.sort((a, b) => a.sort_order - b.sort_order || a.id - b.id);
        if (kind === 'rule') ruleForm.value = null; else tierForm.value = null;
      } catch (e) {
        formError.value = errorText(e, 'Could not save.');
      } finally {
        saving.value = false;
      }
    };

    const remove = async (kind, item) => {
      if (isDemo.value) { Swal.fire('Error', 'You are not authorised', 'error'); return; }
      const result = await Swal.fire({ title: 'Delete?', text: kind === 'rule' ? 'Quotes in this scope fall back to the next most specific rule.' : 'Existing parcels keep what they were charged.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Yes, delete' });
      if (!result.isConfirmed) return;
      try {
        await axios.delete(`/courier/admin/pricing/${kind === 'rule' ? 'rules' : 'tiers'}/${item.id}`);
        const list = kind === 'rule' ? ruleList : tierList;
        list.value = list.value.filter((x) => x.id !== item.id);
      } catch (e) {
        Swal.fire('Error', errorText(e), 'error');
      }
    };

    const hasGlobalStandard = computed(() => ruleList.value.some((r) => !r.zone_id && !r.vehicle_type_id && r.service_level === 'standard' && r.active));

    return { ruleList, tierList, ruleForm, tierForm, saving, formError, isDemo, hasGlobalStandard, zoneName, vehicleName, editRule, editTier, save, remove, zones: props.zones, vehicle_types: props.vehicle_types };
  },
};
</script>

<template>
  <Layout>
    <Head title="Courier Pricing" />
    <PageHeader title="Pricing &amp; Sizes" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div v-if="isDemo" class="alert alert-warning border-0">Changes are disabled in demo mode.</div>
    <div v-if="!hasGlobalStandard" class="alert alert-warning">
      There is no active global <strong>standard</strong> pricing rule. Jobs in areas without a specific rule cannot be priced until you add one.
    </div>

    <!-- Pricing rules -->
    <div class="card border-0 shadow-sm mb-4">
      <div class="card-header d-flex align-items-center justify-content-between">
        <div>
          <h5 class="mb-0">Pricing rules</h5>
          <small class="text-muted">Price = base fare + (km beyond the included distance × per-km) + extra stops + parcel size add-ons. The most specific rule wins: zone + vehicle, then zone, then vehicle, then global.</small>
        </div>
        <button class="btn btn-primary btn-sm" @click="editRule(null)">+ Add rule</button>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active">
              <tr><th>Scope</th><th>Level</th><th>Base</th><th>Incl. km</th><th>Per km</th><th>Per extra stop</th><th>Min</th><th>Express ×</th><th>Platform %</th><th>COD fee %</th><th>Active</th><th></th></tr>
            </thead>
            <tbody v-if="ruleList.length">
              <tr v-for="r in ruleList" :key="r.id">
                <td>{{ zoneName(r.zone_id) }}<br /><small class="text-muted">{{ vehicleName(r.vehicle_type_id) }}</small></td>
                <td class="text-capitalize">{{ r.service_level }}</td>
                <td>{{ r.base_fare }}</td><td>{{ r.base_distance_km }}</td><td>{{ r.per_km_fare }}</td><td>{{ r.per_extra_stop_fare }}</td>
                <td>{{ r.min_fare }}</td><td>{{ r.express_multiplier }}</td><td>{{ r.platform_commission_percent }}</td><td>{{ r.cod_fee_percent }}</td>
                <td><span class="badge" :class="r.active ? 'bg-success' : 'bg-secondary'">{{ r.active ? 'Yes' : 'No' }}</span></td>
                <td>
                  <button class="btn btn-soft-warning btn-sm m-1" @click="editRule(r)"><i class="bx bxs-edit-alt"></i></button>
                  <button class="btn btn-soft-danger btn-sm m-1" :disabled="isDemo" @click="remove('rule', r)"><i class="bx bx-trash"></i></button>
                </td>
              </tr>
            </tbody>
            <tbody v-else><tr><td colspan="12" class="text-center py-4 text-muted">No pricing rules yet.</td></tr></tbody>
          </table>
        </div>

        <div v-if="ruleForm" class="border rounded p-3 mt-3 bg-light">
          <h6>{{ ruleForm.id ? 'Edit rule' : 'New rule' }}</h6>
          <div v-if="formError" class="alert alert-danger py-2 small">{{ formError }}</div>
          <div class="row g-2">
            <div class="col-md-3"><label class="form-label small mb-1">Zone</label>
              <select v-model="ruleForm.zone_id" class="form-select form-select-sm"><option value="">All zones</option><option v-for="z in zones" :key="z.id" :value="z.id">{{ z.name }}</option></select></div>
            <div class="col-md-3"><label class="form-label small mb-1">Vehicle type</label>
              <select v-model="ruleForm.vehicle_type_id" class="form-select form-select-sm"><option value="">All vehicles</option><option v-for="v in vehicle_types" :key="v.id" :value="v.id">{{ v.name }}</option></select></div>
            <div class="col-md-2"><label class="form-label small mb-1">Service level</label>
              <select v-model="ruleForm.service_level" class="form-select form-select-sm"><option value="standard">Standard</option><option value="express">Express</option></select></div>
            <div class="col-md-2"><label class="form-label small mb-1">Base fare</label><input v-model.number="ruleForm.base_fare" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Included km</label><input v-model.number="ruleForm.base_distance_km" type="number" min="0" step="0.1" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Per km</label><input v-model.number="ruleForm.per_km_fare" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Per extra stop</label><input v-model.number="ruleForm.per_extra_stop_fare" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Minimum fare</label><input v-model.number="ruleForm.min_fare" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Express ×</label><input v-model.number="ruleForm.express_multiplier" type="number" min="1" step="0.1" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Platform %</label><input v-model.number="ruleForm.platform_commission_percent" type="number" min="0" max="100" step="0.1" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">COD fee %</label><input v-model.number="ruleForm.cod_fee_percent" type="number" min="0" max="100" step="0.1" class="form-control form-control-sm" /></div>
            <div class="col-md-2 d-flex align-items-end"><div class="form-check form-switch"><input id="rule-active" v-model="ruleForm.active" type="checkbox" class="form-check-input" /><label for="rule-active" class="form-check-label">Active</label></div></div>
          </div>
          <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary btn-sm" :disabled="saving" @click="save('rule')">{{ saving ? 'Saving…' : 'Save rule' }}</button>
            <button class="btn btn-light btn-sm" @click="ruleForm = null">Cancel</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Size tiers -->
    <div class="card border-0 shadow-sm">
      <div class="card-header d-flex align-items-center justify-content-between">
        <div>
          <h5 class="mb-0">Parcel size tiers</h5>
          <small class="text-muted">Each parcel is placed in the smallest tier it fits (weight and dimensions). The tier's add-on is charged per parcel.</small>
        </div>
        <button class="btn btn-primary btn-sm" @click="editTier(null)">+ Add tier</button>
      </div>
      <div class="card-body">
        <div class="table-responsive">
          <table class="table align-middle table-nowrap">
            <thead class="table-active"><tr><th>Order</th><th>Code</th><th>Name</th><th>Max kg</th><th>Max L×W×H cm</th><th>Add-on / parcel</th><th>Active</th><th></th></tr></thead>
            <tbody v-if="tierList.length">
              <tr v-for="t in tierList" :key="t.id">
                <td>{{ t.sort_order }}</td><td><code>{{ t.code }}</code></td><td>{{ t.name }}</td>
                <td>{{ t.max_weight_kg ?? '—' }}</td>
                <td>{{ t.max_length_cm ?? '—' }} × {{ t.max_width_cm ?? '—' }} × {{ t.max_height_cm ?? '—' }}</td>
                <td>{{ t.fare_amount }}</td>
                <td><span class="badge" :class="t.active ? 'bg-success' : 'bg-secondary'">{{ t.active ? 'Yes' : 'No' }}</span></td>
                <td>
                  <button class="btn btn-soft-warning btn-sm m-1" @click="editTier(t)"><i class="bx bxs-edit-alt"></i></button>
                  <button class="btn btn-soft-danger btn-sm m-1" :disabled="isDemo" @click="remove('tier', t)"><i class="bx bx-trash"></i></button>
                </td>
              </tr>
            </tbody>
            <tbody v-else><tr><td colspan="8" class="text-center py-4 text-muted">No size tiers. Parcels will be priced with no size add-on.</td></tr></tbody>
          </table>
        </div>

        <div v-if="tierForm" class="border rounded p-3 mt-3 bg-light">
          <h6>{{ tierForm.id ? 'Edit tier' : 'New tier' }}</h6>
          <div v-if="formError" class="alert alert-danger py-2 small">{{ formError }}</div>
          <div class="row g-2">
            <div class="col-md-2"><label class="form-label small mb-1">Code</label><input v-model="tierForm.code" class="form-control form-control-sm" maxlength="20" /></div>
            <div class="col-md-4"><label class="form-label small mb-1">Name</label><input v-model="tierForm.name" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Max weight kg</label><input v-model="tierForm.max_weight_kg" type="number" min="0" step="0.1" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Add-on / parcel</label><input v-model.number="tierForm.fare_amount" type="number" min="0" step="0.01" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Sort order</label><input v-model.number="tierForm.sort_order" type="number" min="0" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Max length cm</label><input v-model="tierForm.max_length_cm" type="number" min="0" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Max width cm</label><input v-model="tierForm.max_width_cm" type="number" min="0" class="form-control form-control-sm" /></div>
            <div class="col-md-2"><label class="form-label small mb-1">Max height cm</label><input v-model="tierForm.max_height_cm" type="number" min="0" class="form-control form-control-sm" /></div>
            <div class="col-md-2 d-flex align-items-end"><div class="form-check form-switch"><input id="tier-active" v-model="tierForm.active" type="checkbox" class="form-check-input" /><label for="tier-active" class="form-check-label">Active</label></div></div>
          </div>
          <div class="mt-3 d-flex gap-2">
            <button class="btn btn-primary btn-sm" :disabled="saving" @click="save('tier')">{{ saving ? 'Saving…' : 'Save tier' }}</button>
            <button class="btn btn-light btn-sm" @click="tierForm = null">Cancel</button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
