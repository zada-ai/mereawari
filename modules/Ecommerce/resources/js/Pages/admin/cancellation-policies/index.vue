<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const STAGES = {
  placed: 'Placed (seller has not answered)',
  seller_confirmed: 'Seller confirmed',
  packed: 'Packed',
  awaiting_courier: 'Waiting for a courier',
  courier_assigned: 'Courier on the way to the seller',
};

export default {
  components: { Layout, PageHeader, Head },
  props: { policy: { type: Object, default: null }, app_for: String },
  setup(props) {
    const isDemo = computed(() => props.app_for === 'demo');
    const saving = ref(false);
    const form = ref(
      props.policy
        ? {
            name: props.policy.name,
            free_cancel_seconds: props.policy.free_cancel_seconds,
            soft_after_confirm_seconds: props.policy.soft_after_confirm_seconds,
            allow_until_picked_up: !!props.policy.allow_until_picked_up,
            driver_comp_assigned: props.policy.driver_comp_assigned,
            is_active: !!props.policy.is_active,
          }
        : null
    );
    const feeRules = ref([...(props.policy?.fee_rules || props.policy?.feeRules || [])]);

    const fail = (e, fallback) => Swal.fire('Error', e.response?.data?.alertMessage || e.response?.data?.message || fallback, 'error');

    const savePolicy = async () => {
      if (isDemo.value || !props.policy) return;
      saving.value = true;
      try {
        const { data } = await axios.post(`/ecommerce/admin/cancellation-policies/${props.policy.id}`, form.value);
        Swal.fire('Saved', data.successMessage || 'Cancellation policy updated.', 'success');
      } catch (e) {
        fail(e, 'Could not save.');
      } finally {
        saving.value = false;
      }
    };

    const saveRule = async (rule) => {
      if (isDemo.value) return;
      try {
        const { data } = await axios.post(`/ecommerce/admin/cancellation-policies/fee-rules/${rule.id}`, {
          fee_type: rule.fee_type,
          fee_value: rule.fee_value,
          fee_cap: rule.fee_cap === '' ? null : rule.fee_cap,
          delivery_refund_pct: rule.delivery_refund_pct,
          is_active: !!rule.is_active,
        });
        Swal.fire('Saved', data.successMessage || 'Rule updated', 'success');
      } catch (e) {
        fail(e, 'Could not save rule.');
      }
    };

    return { form, feeRules, saving, isDemo, savePolicy, saveRule, STAGES };
  },
};
</script>

<template>
  <Layout>
    <Head title="Cancellation Policy" />
    <PageHeader title="Cancellation Policy" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />

    <div v-if="!policy" class="card">
      <div class="card-body"><p class="text-muted mb-0">No cancellation policy found. Run <code>php artisan migrate</code> to create the default one.</p></div>
    </div>

    <template v-else>
      <div class="card mb-4">
        <div class="card-header">
          <h5 class="mb-0">{{ form.name }}</h5>
          <small class="text-muted">What a customer pays to cancel one seller's part of an order. Cancelling by the seller, support or the system always refunds everything.</small>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Policy name</label>
              <input v-model="form.name" class="form-control" :readonly="isDemo" />
            </div>
            <div class="col-md-4">
              <label class="form-label">Free cancel window (seconds)</label>
              <input v-model.number="form.free_cancel_seconds" type="number" min="0" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Free for this long after placing, whatever the placed-stage fee below.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Grace after the seller confirms (seconds)</label>
              <input v-model.number="form.soft_after_confirm_seconds" type="number" min="0" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Free for this long after the seller confirmed.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Courier payment when cancelled with a courier on the way</label>
              <input v-model.number="form.driver_comp_assigned" type="number" min="0" step="any" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Paid to the courier out of the fee (never more than the fee).</small>
            </div>
            <div class="col-md-8 d-flex align-items-end gap-4">
              <div class="form-check">
                <input id="allowUntil" v-model="form.allow_until_picked_up" type="checkbox" class="form-check-input" :disabled="isDemo" />
                <label class="form-check-label" for="allowUntil">Customers can still cancel once packed, until the courier picks the parcel up (fee rules below)</label>
              </div>
              <div class="form-check">
                <input id="isActive" v-model="form.is_active" type="checkbox" class="form-check-input" :disabled="isDemo" />
                <label class="form-check-label" for="isActive">Active</label>
              </div>
            </div>
          </div>
          <div class="mt-3"><button class="btn btn-primary" :disabled="isDemo || saving" @click="savePolicy">Save policy</button></div>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <h5 class="mb-0">Fee by stage</h5>
          <small class="text-muted d-block mt-1">
            <strong>percent</strong> = % of the seller's items · <strong>fixed</strong> = flat amount · <strong>cap</strong> = most a percentage fee can be ·
            <strong>Delivery refund %</strong> = how much of the delivery charge goes back. The fee is platform revenue. Cash orders are not charged. Click <strong>Save</strong> on each row you change.
          </small>
        </div>
        <div class="card-body table-responsive">
          <table class="table table-sm align-middle">
            <thead><tr><th>Stage</th><th>Type</th><th>Value</th><th>Cap</th><th>Delivery refund %</th><th>Active</th><th></th></tr></thead>
            <tbody>
              <tr v-if="!feeRules.length"><td colspan="7" class="text-center text-muted py-3">No fee rules configured.</td></tr>
              <tr v-for="rule in feeRules" :key="rule.id">
                <td>{{ STAGES[rule.stage] || rule.stage }}</td>
                <td>
                  <select v-model="rule.fee_type" class="form-select form-select-sm" style="min-width: 110px" :disabled="isDemo">
                    <option value="percent">percent</option>
                    <option value="fixed">fixed</option>
                  </select>
                </td>
                <td><input v-model.number="rule.fee_value" style="min-width: 80px" type="number" min="0" step="any" class="form-control form-control-sm" :readonly="isDemo" /></td>
                <td><input v-model.number="rule.fee_cap" type="number" min="0" step="any" class="form-control form-control-sm" style="min-width: 90px" placeholder="none" :readonly="isDemo" /></td>
                <td><input v-model.number="rule.delivery_refund_pct" type="number" min="0" max="100" step="any" class="form-control form-control-sm" :readonly="isDemo" /></td>
                <td><input v-model="rule.is_active" type="checkbox" class="form-check-input" :disabled="isDemo" /></td>
                <td><button class="btn btn-sm btn-outline-primary" :disabled="isDemo" @click="saveRule(rule)">Save</button></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </Layout>
</template>
