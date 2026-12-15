<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import FoodCancellationHelp from '../../../Components/FoodCancellationHelp.vue';
import { computed, reactive, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, FoodCancellationHelp },
  props: {
    policy: { type: Object, default: null },
    reasons: { type: Array, default: () => [] },
    app_for: String,
  },
  setup(props) {
    const form = reactive({
      id: props.policy?.id,
      free_cancel_seconds: props.policy?.free_cancel_seconds ?? 90,
      soft_after_accept_seconds: props.policy?.soft_after_accept_seconds ?? 120,
      accept_timeout_mins: props.policy?.accept_timeout_mins ?? 12,
      allow_until_picked_up: !!props.policy?.allow_until_picked_up,
      driver_comp_assigned: props.policy?.driver_comp_assigned ?? 20,
      driver_comp_arrived: props.policy?.driver_comp_arrived ?? 40,
      is_active: props.policy?.is_active !== false,
    });

    const feeRules = ref([...(props.policy?.fee_rules || props.policy?.feeRules || [])]);
    const reasons = ref([...(props.reasons || [])]);
    const saving = ref(false);
    const isDemo = computed(() => props.app_for === 'demo');

    const savePolicy = async () => {
      if (isDemo.value || !form.id) return;
      saving.value = true;
      try {
        const { data } = await axios.post(
          '/food-delivery/admin/cancellation-policies/update',
          form
        );
        Swal.fire('Saved', data.successMessage || 'Policy updated', 'success');
        if (data.policy?.fee_rules) {
          feeRules.value = data.policy.fee_rules;
        }
      } catch (e) {
        Swal.fire('Error', e.response?.data?.alertMessage || 'Could not save policy', 'error');
      } finally {
        saving.value = false;
      }
    };

    const saveRule = async (rule) => {
      if (isDemo.value) return;
      try {
        const { data } = await axios.post(
          `/food-delivery/admin/cancellation-policies/fee-rules/${rule.id}`,
          {
            fee_type: rule.fee_type,
            fee_value: rule.fee_value,
            fee_cap: rule.fee_cap,
            delivery_refund_pct: rule.delivery_refund_pct,
            is_active: !!rule.is_active,
            warning_key: rule.warning_key,
          }
        );
        Swal.fire('Saved', data.successMessage || 'Rule updated', 'success');
      } catch (e) {
        Swal.fire('Error', e.response?.data?.alertMessage || 'Could not save rule', 'error');
      }
    };

    const saveReason = async (reason) => {
      if (isDemo.value) return;
      try {
        const { data } = await axios.post(
          `/food-delivery/admin/cancellation-policies/reasons/${reason.id}`,
          {
            label: reason.label,
            is_active: !!reason.is_active,
            requires_note: !!reason.requires_note,
            sort_order: reason.sort_order,
          }
        );
        Swal.fire('Saved', data.successMessage || 'Reason updated', 'success');
      } catch (e) {
        Swal.fire('Error', e.response?.data?.alertMessage || 'Could not save reason', 'error');
      }
    };

    return { form, feeRules, reasons, saving, isDemo, savePolicy, saveRule, saveReason };
  },
};
</script>

<template>
  <Layout>
    <Head title="Cancellation Policies" />
    <PageHeader title="Cancellation Policies" pageTitle="Food Delivery" />

    <FoodCancellationHelp />

    <div v-if="!policy" class="alert alert-warning">
      No cancellation policy found. Run the Food Delivery cancellation migration to seed the default policy.
    </div>

    <template v-else>
      <div class="card mb-4">
        <div class="card-header">
          <h5 class="mb-0">{{ policy.name }} <small class="text-muted">({{ policy.code }})</small></h5>
          <small class="text-muted">Timers &amp; compensation defaults applied when an order is cancelled.</small>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Free cancel window (seconds)</label>
              <input type="number" class="form-control" v-model.number="form.free_cancel_seconds" :readonly="isDemo" />
              <small class="text-muted">Customer can cancel free for this long after place.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Soft window after accept (seconds)</label>
              <input type="number" class="form-control" v-model.number="form.soft_after_accept_seconds" :readonly="isDemo" />
              <small class="text-muted">Grace period after restaurant accepts before higher fees.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Accept timeout (minutes)</label>
              <input type="number" class="form-control" v-model.number="form.accept_timeout_mins" :readonly="isDemo" />
              <small class="text-muted">Auto-cancel + full refund if store never accepts.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Driver comp (assigned)</label>
              <input type="number" step="any" class="form-control" v-model.number="form.driver_comp_assigned" :readonly="isDemo" />
              <small class="text-muted">Wallet credit if cancelled after driver is assigned.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Driver comp (arrived)</label>
              <input type="number" step="any" class="form-control" v-model.number="form.driver_comp_arrived" :readonly="isDemo" />
              <small class="text-muted">Higher credit if driver already reached the restaurant.</small>
            </div>
            <div class="col-md-4 d-flex flex-column justify-content-end gap-2">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="allow_until_picked_up" v-model="form.allow_until_picked_up" :disabled="isDemo" />
                <label class="form-check-label" for="allow_until_picked_up">Allow cancel until pickup</label>
              </div>
              <small class="text-muted">ON = customer can still cancel (with fee) until food is picked up.</small>
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="policy_active" v-model="form.is_active" :disabled="isDemo" />
                <label class="form-check-label" for="policy_active">Active</label>
              </div>
            </div>
          </div>
          <div class="mt-3">
            <button class="btn btn-primary" :disabled="isDemo || saving" @click="savePolicy">Save policy</button>
          </div>
        </div>
      </div>

      <div class="card mb-4">
        <div class="card-header">
          <h5 class="mb-0">Stage fee rules</h5>
          <small class="text-muted d-block mt-1">
            One row per <strong>stage + who cancelled</strong>.
            <strong>percent</strong> = % of food amount ·
            <strong>fixed</strong> = flat fee ·
            <strong>Delivery refund %</strong> = how much of delivery fee is returned (0 when driver already involved).
            Click <strong>Save</strong> on each row you change.
          </small>
        </div>
        <div class="card-body table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th>Stage</th>
                <th>Actor</th>
                <th>Type</th>
                <th>Value</th>
                <th>Delivery refund %</th>
                <th>Active</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="rule in feeRules" :key="rule.id">
                <td><code>{{ rule.stage }}</code></td>
                <td>{{ rule.cancelled_by }}</td>
                <td>
                  <select class="form-select form-select-sm" v-model="rule.fee_type" :disabled="isDemo">
                    <option value="percent">percent</option>
                    <option value="fixed">fixed</option>
                    <option value="multiplier">multiplier</option>
                  </select>
                </td>
                <td>
                  <input type="number" step="any" class="form-control form-control-sm" v-model.number="rule.fee_value" :readonly="isDemo" />
                </td>
                <td>
                  <input type="number" step="any" class="form-control form-control-sm" v-model.number="rule.delivery_refund_pct" :readonly="isDemo" />
                </td>
                <td>
                  <input type="checkbox" class="form-check-input" v-model="rule.is_active" :disabled="isDemo" />
                </td>
                <td>
                  <button class="btn btn-sm btn-outline-primary" :disabled="isDemo" @click="saveRule(rule)">Save</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <h5 class="mb-0">Cancellation reasons</h5>
          <small class="text-muted d-block mt-1">
            Labels shown in apps when cancelling. <strong>Note?</strong> requires an extra comment.
            Inactive reasons are hidden from customers / stores / drivers.
          </small>
        </div>
        <div class="card-body table-responsive">
          <table class="table table-sm align-middle">
            <thead>
              <tr>
                <th>Actor</th>
                <th>Code</th>
                <th>Label</th>
                <th>Note?</th>
                <th>Active</th>
                <th>Sort</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="reason in reasons" :key="reason.id">
                <td>{{ reason.actor }}</td>
                <td><code>{{ reason.code }}</code></td>
                <td>
                  <input type="text" class="form-control form-control-sm" v-model="reason.label" :readonly="isDemo" />
                </td>
                <td>
                  <input type="checkbox" class="form-check-input" v-model="reason.requires_note" :disabled="isDemo" />
                </td>
                <td>
                  <input type="checkbox" class="form-check-input" v-model="reason.is_active" :disabled="isDemo" />
                </td>
                <td style="width: 90px">
                  <input type="number" class="form-control form-control-sm" v-model.number="reason.sort_order" :readonly="isDemo" />
                </td>
                <td>
                  <button class="btn btn-sm btn-outline-primary" :disabled="isDemo" @click="saveReason(reason)">Save</button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </Layout>
</template>
