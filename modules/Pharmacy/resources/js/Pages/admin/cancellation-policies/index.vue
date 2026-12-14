<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head },
  props: {
    policy: { type: Object, default: null },
    reasons: { type: Array, default: () => [] },
    app_for: String,
  },
  setup(props) {
    const isDemo = computed(() => props.app_for === 'demo');
    const saving = ref(false);

    const form = ref(
      props.policy
        ? {
            name: props.policy.name,
            free_cancel_seconds: props.policy.free_cancel_seconds,
            soft_after_accept_seconds: props.policy.soft_after_accept_seconds,
            accept_timeout_mins: props.policy.accept_timeout_mins,
            allow_until_picked_up: !!props.policy.allow_until_picked_up,
            driver_comp_assigned: props.policy.driver_comp_assigned,
            driver_comp_arrived: props.policy.driver_comp_arrived,
            store_comp_preparing_pct: props.policy.store_comp_preparing_pct,
            store_penalty_amount: props.policy.store_penalty_amount,
            is_active: !!props.policy.is_active,
          }
        : null
    );

    const feeRules = ref([...(props.policy?.fee_rules || props.policy?.feeRules || [])]);
    const reasons = ref([...(props.reasons || [])]);

    const savePolicy = () => {
      if (isDemo.value || !props.policy) return;
      saving.value = true;
      axios
        .post(`/pharmacy-delivery/admin/cancellation-policies/${props.policy.id}`, form.value)
        .then((response) => {
          Swal.fire('Saved', response.data.successMessage || 'Cancellation policy updated.', 'success');
          if (response.data.policy?.fee_rules) {
            feeRules.value = response.data.policy.fee_rules;
          } else if (response.data.policy?.feeRules) {
            feeRules.value = response.data.policy.feeRules;
          }
        })
        .catch((err) => Swal.fire('Error', err.response?.data?.alertMessage || err.response?.data?.message || 'Could not save.', 'error'))
        .finally(() => {
          saving.value = false;
        });
    };

    const saveRule = async (rule) => {
      if (isDemo.value) return;
      try {
        const { data } = await axios.post(
          `/pharmacy-delivery/admin/cancellation-policies/fee-rules/${rule.id}`,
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
          `/pharmacy-delivery/admin/cancellation-policies/reasons/${reason.id}`,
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
    <Head title="Cancellation Policy" />
    <PageHeader title="Cancellation Policy" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/dashboard" />

    <div v-if="!policy" class="card">
      <div class="card-body">
        <p class="text-muted mb-0">No cancellation policy found. Run the Pharmacy install/seed command to create the default policy.</p>
      </div>
    </div>

    <template v-else>
      <div class="card mb-4">
        <div class="card-header">
          <h5 class="mb-0">{{ form.name }}</h5>
          <small class="text-muted">Timers &amp; compensation defaults applied when a pharmacy order is cancelled.</small>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Policy name</label>
              <input v-model="form.name" class="form-control" :readonly="isDemo" />
            </div>
            <div class="col-md-4">
              <label class="form-label">Free cancel window (seconds)</label>
              <input v-model.number="form.free_cancel_seconds" type="number" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Customer can cancel free for this long after placing.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Soft window after accept (seconds)</label>
              <input v-model.number="form.soft_after_accept_seconds" type="number" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Grace period after the store accepts before higher fees.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Store accept timeout (mins)</label>
              <input v-model.number="form.accept_timeout_mins" type="number" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Auto-cancel + full refund if the store never accepts.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Driver comp — assigned</label>
              <input v-model.number="form.driver_comp_assigned" type="number" step="any" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Paid to the driver if cancelled after they're assigned.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Driver comp — arrived</label>
              <input v-model.number="form.driver_comp_arrived" type="number" step="any" class="form-control" :readonly="isDemo" />
              <small class="text-muted">Higher credit if the driver already reached the store.</small>
            </div>
            <div class="col-md-4">
              <label class="form-label">Store comp (preparing) %</label>
              <input v-model.number="form.store_comp_preparing_pct" type="number" step="any" class="form-control" :readonly="isDemo" />
            </div>
            <div class="col-md-4">
              <label class="form-label">Store penalty amount</label>
              <input v-model.number="form.store_penalty_amount" type="number" step="any" class="form-control" :readonly="isDemo" />
            </div>
            <div class="col-md-4 d-flex align-items-end gap-3">
              <div class="form-check">
                <input type="checkbox" class="form-check-input" v-model="form.allow_until_picked_up" id="allowUntilPickedUp" :disabled="isDemo" />
                <label class="form-check-label" for="allowUntilPickedUp">Allow cancel until picked up</label>
              </div>
              <div class="form-check">
                <input type="checkbox" class="form-check-input" v-model="form.is_active" id="isActive" :disabled="isDemo" />
                <label class="form-check-label" for="isActive">Active</label>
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
            <strong>percent</strong> = % of pharmacy item total ·
            <strong>fixed</strong> = flat fee ·
            <strong>Delivery refund %</strong> = how much of the delivery fee is returned (0 when a driver is already involved).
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
              <tr v-if="!feeRules.length">
                <td colspan="7" class="text-center text-muted py-3">No fee rules configured.</td>
              </tr>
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
              <tr v-if="!reasons.length">
                <td colspan="7" class="text-center text-muted py-3">No cancellation reasons configured.</td>
              </tr>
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
