<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const TOGGLES = [
  'ecommerce-addon',
  'ecommerce-user-web-addon',
  'ecommerce_show_on_user_app',
  'allow_ecommerce_store_self_registration',
  'ecommerce_auto_approve_store_owner',
  'ecommerce_auto_approve_store_branch',
  'ecommerce_auto_accept_orders_default',
  'ecommerce_delivery_code_enabled',
  'ecommerce_store_notifications_enabled',
];

const NUMBERS = [
  'service_tax_for_ecommerce',
  'ecommerce_default_commission_percent',
  'ecommerce_default_return_window_days',
  'ecommerce_convenience_fee',
  'ecommerce_minimum_order_value',
  'ecommerce_low_stock_threshold',
  'ecommerce_seller_confirm_hours',
  'ecommerce_payout_hold_days',
  'ecommerce_minimum_payout_amount',
];

const CHOICES = ['ecommerce_convenience_fee_type', 'ecommerce_store_payout_schedule', 'ecommerce_parcel_size_rule', 'ecommerce_failed_delivery_default'];

export default {
  components: { Layout, PageHeader, Head },
  props: { settings: { type: Object, required: true }, app_for: String },
  data() {
    const on = (k) => this.settings[k] === '1' || this.settings[k] === 1;
    const form = {};
    TOGGLES.forEach((k) => (form[k] = on(k)));
    [...NUMBERS, ...CHOICES].forEach((k) => (form[k] = this.settings[k] ?? ''));

    return { form, saving: false, success: '', failure: '' };
  },
  methods: {
    async save() {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      this.saving = true;
      this.success = '';
      this.failure = '';
      const payload = { ...this.form };
      TOGGLES.forEach((k) => (payload[k] = this.form[k] ? '1' : '0'));
      if (!this.form['ecommerce-addon']) payload['ecommerce-user-web-addon'] = '0';
      try {
        const { data } = await axios.post('/ecommerce/admin/settings', payload);
        this.success = data.successMessage || 'Settings saved.';
      } catch (error) {
        this.failure = error.response?.data?.alertMessage || error.response?.data?.error || 'Failed to save settings.';
      } finally {
        this.saving = false;
      }
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Ecommerce Settings" />
    <PageHeader title="Settings" pageTitle="Ecommerce" />

    <BRow>
      <BCol lg="9" xl="8">
        <div v-if="success" class="alert alert-success">{{ success }}</div>
        <div v-if="failure" class="alert alert-danger">{{ failure }}</div>

        <form @submit.prevent="save">
          <BCard no-body class="mb-3">
            <BCardHeader><h5 class="mb-0">General</h5></BCardHeader>
            <BCardBody>
              <div class="form-check form-switch mb-3">
                <input id="s-addon" v-model="form['ecommerce-addon']" type="checkbox" class="form-check-input" />
                <label for="s-addon" class="form-check-label">Enable the Ecommerce marketplace</label>
              </div>
              <div class="form-check form-switch mb-3">
                <input id="s-app" v-model="form.ecommerce_show_on_user_app" type="checkbox" class="form-check-input" :disabled="!form['ecommerce-addon']" />
                <label for="s-app" class="form-check-label">Show on the customer app</label>
              </div>
              <div class="form-check form-switch">
                <input id="s-web" v-model="form['ecommerce-user-web-addon']" type="checkbox" class="form-check-input" :disabled="!form['ecommerce-addon']" />
                <label for="s-web" class="form-check-label">Customer website <small class="text-muted">(available with the customer phase)</small></label>
              </div>
            </BCardBody>
          </BCard>

          <BCard no-body class="mb-3">
            <BCardHeader><h5 class="mb-0">Seller onboarding</h5></BCardHeader>
            <BCardBody>
              <div class="form-check form-switch mb-3">
                <input id="s-reg" v-model="form.allow_ecommerce_store_self_registration" type="checkbox" class="form-check-input" />
                <label for="s-reg" class="form-check-label">Let sellers register themselves</label>
              </div>
              <div class="form-check form-switch mb-3">
                <input id="s-ao" v-model="form.ecommerce_auto_approve_store_owner" type="checkbox" class="form-check-input" />
                <label for="s-ao" class="form-check-label">Approve new sellers automatically <small class="text-muted">(off = admin approval with documents)</small></label>
              </div>
              <div class="form-check form-switch">
                <input id="s-ab" v-model="form.ecommerce_auto_approve_store_branch" type="checkbox" class="form-check-input" />
                <label for="s-ab" class="form-check-label">Approve new branches automatically</label>
              </div>
            </BCardBody>
          </BCard>

          <BCard no-body class="mb-3">
            <BCardHeader><h5 class="mb-0">Commission, tax &amp; returns</h5></BCardHeader>
            <BCardBody>
              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Default commission (%)</label>
                  <input v-model="form.ecommerce_default_commission_percent" type="number" min="0" max="100" step="any" class="form-control" />
                  <div class="form-text">Used when a category has no rate of its own.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Tax (%)</label>
                  <input v-model="form.service_tax_for_ecommerce" type="number" min="0" max="100" step="any" class="form-control" />
                </div>
                <div class="col-md-4">
                  <label class="form-label">Default return window (days)</label>
                  <input v-model="form.ecommerce_default_return_window_days" type="number" min="0" max="365" class="form-control" />
                </div>
              </div>
            </BCardBody>
          </BCard>

          <BCard no-body class="mb-3">
            <BCardHeader><h5 class="mb-0">Customer fees &amp; delivery code</h5></BCardHeader>
            <BCardBody>
              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Convenience fee</label>
                  <input v-model="form.ecommerce_convenience_fee" type="number" min="0" step="any" class="form-control" />
                  <div class="form-text">Added to every order and split over its sellers. Platform revenue; 0 = none.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Fee type</label>
                  <select v-model="form.ecommerce_convenience_fee_type" class="form-select">
                    <option value="fixed">Fixed amount per order</option>
                    <option value="percent">% of the items</option>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Minimum order per seller</label>
                  <input v-model="form.ecommerce_minimum_order_value" type="number" min="0" step="any" class="form-control" />
                  <div class="form-text">On one seller's items. A seller's own minimum (seller form) wins; 0 = none.</div>
                </div>
              </div>
              <div class="form-check form-switch mt-3">
                <input id="s-dc" v-model="form.ecommerce_delivery_code_enabled" type="checkbox" class="form-check-input" />
                <label for="s-dc" class="form-check-label">Customer gives a code to the courier at the door <small class="text-muted">(off = the courier completes the delivery without a code)</small></label>
              </div>
            </BCardBody>
          </BCard>

          <BCard no-body class="mb-3">
            <BCardHeader><h5 class="mb-0">Orders &amp; fulfilment</h5></BCardHeader>
            <BCardBody>
              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Seller must confirm within (hours)</label>
                  <input v-model="form.ecommerce_seller_confirm_hours" type="number" min="1" class="form-control" />
                  <div class="form-text">Unconfirmed orders are cancelled and refunded.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Low-stock alert at (units)</label>
                  <input v-model="form.ecommerce_low_stock_threshold" type="number" min="0" class="form-control" />
                  <div class="form-text">Sellers are alerted when a variant drops to this many or fewer. 0 = only alert when it runs out.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Parcel size for multi-item orders</label>
                  <select v-model="form.ecommerce_parcel_size_rule" class="form-select">
                    <option value="largest">Largest item decides</option>
                    <option value="total_weight">Total weight decides</option>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="form-label">If delivery fails</label>
                  <select v-model="form.ecommerce_failed_delivery_default" class="form-select">
                    <option value="return_to_seller">Return the parcel to the seller</option>
                  </select>
                </div>
              </div>
              <div class="form-check form-switch mt-3">
                <input id="s-aa" v-model="form.ecommerce_auto_accept_orders_default" type="checkbox" class="form-check-input" />
                <label for="s-aa" class="form-check-label">Auto-confirm orders by default for new branches</label>
              </div>
              <div class="form-check form-switch mt-2">
                <input id="s-notif" v-model="form.ecommerce_store_notifications_enabled" type="checkbox" class="form-check-input" />
                <label for="s-notif" class="form-check-label">Seller notifications</label>
              </div>
            </BCardBody>
          </BCard>

          <BCard no-body class="mb-3">
            <BCardHeader><h5 class="mb-0">Seller payouts</h5></BCardHeader>
            <BCardBody>
              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label">Hold after delivery (days)</label>
                  <input v-model="form.ecommerce_payout_hold_days" type="number" min="0" class="form-control" />
                  <div class="form-text">Payout also waits for any open return.</div>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Schedule</label>
                  <select v-model="form.ecommerce_store_payout_schedule" class="form-select">
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly</option>
                    <option value="manual">Manual</option>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Minimum payout</label>
                  <input v-model="form.ecommerce_minimum_payout_amount" type="number" min="0" step="any" class="form-control" />
                </div>
              </div>
            </BCardBody>
          </BCard>

          <div class="text-end">
            <BButton type="submit" variant="primary" :disabled="saving">{{ saving ? 'Saving…' : 'Save settings' }}</BButton>
          </div>
        </form>
      </BCol>
    </BRow>
  </Layout>
</template>
