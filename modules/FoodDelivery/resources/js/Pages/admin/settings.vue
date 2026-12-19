<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import FoodSettingsHelp from '../../Components/FoodSettingsHelp.vue';
import { computed, ref, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const TOGGLE_KEYS = [
  'food-delivery-addon',
  'food-delivery-user-web-addon',
  'food_show_on_user_app',
  'food_show_on_driver_app',
  'allow_store_self_registration',
  'food_auto_accept_orders_default',
  'food_store_notifications_enabled',
  'food_auto_approve_store_owner',
  'food_auto_approve_store_branch',
  'food_order_otp_enabled',
  'food_cod_settlement_enabled',
  'food_cod_auto_wallet_deduct',
  'food_cod_block_on_limit',
  'food_cod_credit_earnings_to_wallet',
];

const TABS = [
  { id: 'general', label: 'General', icon: 'ri-settings-3-line', desc: 'Module & visibility' },
  { id: 'delivery', label: 'Delivery', icon: 'ri-truck-line', desc: 'Fees & radius' },
  { id: 'drivers', label: 'Drivers', icon: 'ri-steering-2-line', desc: 'Dispatch & vehicles' },
  { id: 'orders', label: 'Orders', icon: 'ri-shopping-bag-3-line', desc: 'Rules & OTP' },
  { id: 'finance', label: 'Finance', icon: 'ri-percent-line', desc: 'Tax & commissions' },
  { id: 'approval', label: 'Approval', icon: 'ri-shield-check-line', desc: 'Auto-approve' },
  { id: 'payout', label: 'Payouts', icon: 'ri-bank-card-line', desc: 'Store settlements' },
];

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    FoodSettingsHelp,
  },
  props: {
    settings: {
      type: Object,
      required: true,
    },
    app_for: String,
    vehicle_types: {
      type: Array,
      default: () => [],
    },
    eligible_vehicle_type_ids: {
      type: Array,
      default: () => [],
    },
    zones: {
      type: Array,
      default: () => [],
    },
  },
  setup(props) {
    const activeTab = ref('general');
    const saving = ref(false);
    const successMessage = ref('');
    const alertMessage = ref('');
    const vehicleTypeSearch = ref('');

    const isOn = (key) => props.settings[key] === '1' || props.settings[key] === 1;

    const form = ref({
      'food-delivery-addon': isOn('food-delivery-addon'),
      'food-delivery-user-web-addon': isOn('food-delivery-user-web-addon'),
      food_show_on_user_app: isOn('food_show_on_user_app'),
      food_show_on_driver_app: isOn('food_show_on_driver_app'),
      allow_store_self_registration: isOn('allow_store_self_registration'),
      food_default_preparation_time_mins: props.settings.food_default_preparation_time_mins ?? '30',
      service_tax_for_food: props.settings.service_tax_for_food ?? '30',
      admin_commission_type_for_store: props.settings.admin_commission_type_for_store ?? '1',
      admin_commission_for_store: props.settings.admin_commission_for_store ?? '15',
      admin_commission_type_from_customer: props.settings.admin_commission_type_from_customer ?? '1',
      admin_commission_from_customer: props.settings.admin_commission_from_customer ?? '0',
      food_default_delivery_fee_type: props.settings.food_default_delivery_fee_type ?? 'flat',
      food_default_delivery_fee_flat: props.settings.food_default_delivery_fee_flat ?? '40',
      food_default_delivery_fee_per_km: props.settings.food_default_delivery_fee_per_km ?? '10',
      food_default_delivery_fee_base_distance: props.settings.food_default_delivery_fee_base_distance ?? '2',
      food_delivery_fee_surge_enabled: isOn('food_delivery_fee_surge_enabled'),
      food_delivery_fee_surge_multiplier: props.settings.food_delivery_fee_surge_multiplier ?? '1.0',
      food_default_delivery_radius_km: props.settings.food_default_delivery_radius_km ?? '5',
      food_default_minimum_order_value: props.settings.food_default_minimum_order_value ?? '100',
      food_convenience_fee: props.settings.food_convenience_fee ?? '0',
      food_convenience_fee_type: props.settings.food_convenience_fee_type ?? '1',
      food_fail_contact_seconds: props.settings.food_fail_contact_seconds ?? '360',
      food_order_auto_cancel_mins: props.settings.food_order_auto_cancel_mins ?? '15',
      food_auto_accept_orders_default: isOn('food_auto_accept_orders_default'),
      food_store_notifications_enabled: isOn('food_store_notifications_enabled'),
      food_auto_approve_store_owner: isOn('food_auto_approve_store_owner'),
      food_auto_approve_store_branch: isOn('food_auto_approve_store_branch'),
      food_driver_assign_when: props.settings.food_driver_assign_when ?? 'ready',
      food_order_otp_enabled: isOn('food_order_otp_enabled'),
      food_admin_commission_from_driver: props.settings.food_admin_commission_from_driver ?? '0',
      food_admin_commission_type_from_driver: props.settings.food_admin_commission_type_from_driver ?? '1',
      food_store_payout_schedule: props.settings.food_store_payout_schedule ?? 'weekly',
      food_minimum_payout_amount: props.settings.food_minimum_payout_amount ?? '500',
      food_delivery_fee_platform_share: props.settings.food_delivery_fee_platform_share ?? '20',
      food_delivery_fee_driver_share: props.settings.food_delivery_fee_driver_share ?? '80',
      food_driver_search_radius_km: props.settings.food_driver_search_radius_km ?? '5',
      food_cod_settlement_enabled: isOn('food_cod_settlement_enabled'),
      food_cod_outstanding_limit: props.settings.food_cod_outstanding_limit ?? '2000',
      food_cod_settlement_cycle: props.settings.food_cod_settlement_cycle ?? 'weekly',
      food_cod_reminder_hours: props.settings.food_cod_reminder_hours ?? '24',
      food_cod_auto_wallet_deduct: isOn('food_cod_auto_wallet_deduct'),
      food_cod_block_on_limit: isOn('food_cod_block_on_limit'),
      food_cod_credit_earnings_to_wallet: isOn('food_cod_credit_earnings_to_wallet'),
    });

    const eligibleVehicleTypeIds = ref([...(props.eligible_vehicle_type_ids || [])]);
    const zoneStates = ref((props.zones || []).map((z) => ({ ...z })));
    const enablingZoneId = ref(null);
    const isDirty = ref(false);

    watch(form, () => { isDirty.value = true; }, { deep: true });
    watch(eligibleVehicleTypeIds, () => { isDirty.value = true; }, { deep: true });

    const moduleEnabled = computed(() => form.value['food-delivery-addon']);
    const userWebEnabled = computed(() => form.value['food-delivery-user-web-addon']);
    const driverDispatchEnabled = computed(() => form.value.food_show_on_driver_app && moduleEnabled.value);

    watch(
      () => form.value['food-delivery-addon'],
      (enabled) => {
        if (!enabled) {
          form.value['food-delivery-user-web-addon'] = false;
        }
      },
    );

    const filteredVehicleTypes = computed(() => {
      const q = vehicleTypeSearch.value.trim().toLowerCase();
      if (!q) {
        return props.vehicle_types;
      }
      return props.vehicle_types.filter((type) => type.name?.toLowerCase().includes(q));
    });

    const eligibleVehicleCount = computed(() => eligibleVehicleTypeIds.value.length);
    const allVehicleTypesSelected = computed(() => {
      return props.vehicle_types.length > 0
        && eligibleVehicleTypeIds.value.length === props.vehicle_types.length;
    });

    const feeShareTotal = computed(() => {
      const platform = parseFloat(form.value.food_delivery_fee_platform_share) || 0;
      const driver = parseFloat(form.value.food_delivery_fee_driver_share) || 0;
      return Math.round((platform + driver) * 100) / 100;
    });

    const feeShareValid = computed(() => feeShareTotal.value === 100);

    const dismissMessage = () => {
      successMessage.value = '';
      alertMessage.value = '';
    };

    const setTab = (tab) => {
      activeTab.value = tab;
      dismissMessage();
    };

    const selectAllVehicleTypes = () => {
      eligibleVehicleTypeIds.value = props.vehicle_types.map((t) => t.id);
    };

    const clearVehicleTypes = () => {
      eligibleVehicleTypeIds.value = [];
    };

    const syncDriverShareFromPlatform = () => {
      const platform = Math.min(100, Math.max(0, parseFloat(form.value.food_delivery_fee_platform_share) || 0));
      form.value.food_delivery_fee_platform_share = String(platform);
      form.value.food_delivery_fee_driver_share = String(Math.round((100 - platform) * 100) / 100);
    };

    const syncPlatformShareFromDriver = () => {
      const driver = Math.min(100, Math.max(0, parseFloat(form.value.food_delivery_fee_driver_share) || 0));
      form.value.food_delivery_fee_driver_share = String(driver);
      form.value.food_delivery_fee_platform_share = String(Math.round((100 - driver) * 100) / 100);
    };

    const enableZoneDelivery = async (zone) => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      enablingZoneId.value = zone.id;

      try {
        const response = await axios.post(`/food-delivery/admin/settings/zones/${zone.id}/enable-delivery`);
        zone.delivery_enabled = true;
        Swal.fire('Done', response.data.successMessage || 'Delivery enabled for this zone.', 'success');
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || error.response?.data?.error || 'Failed to enable delivery for this zone.', 'error');
      } finally {
        enablingZoneId.value = null;
      }
    };

    const buildPayload = () => {
      const payload = { ...form.value };
      TOGGLE_KEYS.forEach((key) => {
        payload[key] = form.value[key] ? '1' : '0';
      });
      payload.eligible_vehicle_type_ids = eligibleVehicleTypeIds.value;
      return payload;
    };

    const handleSubmit = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }

      if (!feeShareValid.value) {
        alertMessage.value = 'Delivery fee platform and driver shares must add up to 100%.';
        return;
      }

      saving.value = true;
      dismissMessage();

      try {
        const response = await axios.post('/food-delivery/admin/settings', buildPayload());
        if (response.status === 201) {
          successMessage.value = response.data.successMessage || 'Settings saved successfully.';
          isDirty.value = false;
          // Refresh shared props (module switcher / sidebar) after enable/disable.
          router.reload({ only: ['foodDeliveryAddonEnabled', 'adminModules'] });
        } else {
          alertMessage.value = 'Failed to update settings.';
        }
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data?.alertMessage
            || error.response.data?.message
            || 'You are not authorised.';
        } else if (error.response?.data?.alertMessage) {
          alertMessage.value = error.response.data.alertMessage;
        } else if (error.response?.data?.message) {
          alertMessage.value = error.response.data.message;
        } else {
          alertMessage.value = 'Failed to update settings.';
        }
      } finally {
        saving.value = false;
      }
    };

    return {
      TABS,
      activeTab,
      form,
      saving,
      successMessage,
      alertMessage,
      dismissMessage,
      setTab,
      handleSubmit,
      eligibleVehicleTypeIds,
      vehicle_types: props.vehicle_types,
      vehicleTypeSearch,
      filteredVehicleTypes,
      eligibleVehicleCount,
      allVehicleTypesSelected,
      selectAllVehicleTypes,
      clearVehicleTypes,
      moduleEnabled,
      userWebEnabled,
      driverDispatchEnabled,
      feeShareTotal,
      feeShareValid,
      syncDriverShareFromPlatform,
      syncPlatformShareFromDriver,
      isDirty,
      zoneStates,
      enablingZoneId,
      enableZoneDelivery,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Food Delivery Settings" />
    <PageHeader title="Food Delivery Settings" pageTitle="Settings" />

  <div v-if="app_for === 'demo'" class="alert alert-warning border-0 mb-4">
    <i class="ri-error-warning-line me-2"></i>
    <strong>Demo mode</strong> — settings cannot be changed.
  </div>

  <!-- Status overview -->
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body d-flex align-items-center gap-3">
          <div class="status-icon" :class="moduleEnabled ? 'status-icon--on' : 'status-icon--off'">
            <i class="ri-restaurant-2-line"></i>
          </div>
          <div>
            <div class="text-muted small">Module</div>
            <div class="fw-semibold">{{ moduleEnabled ? 'Enabled' : 'Disabled' }}</div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body d-flex align-items-center gap-3">
          <div class="status-icon" :class="userWebEnabled ? 'status-icon--on' : 'status-icon--off'">
            <i class="ri-global-line"></i>
          </div>
          <div>
            <div class="text-muted small">Customer website</div>
            <div class="fw-semibold">{{ userWebEnabled ? 'Live at /food-delivery' : 'Off' }}</div>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="card border-0 shadow-sm h-100">
        <div class="card-body d-flex align-items-center gap-3">
          <div class="status-icon" :class="driverDispatchEnabled ? 'status-icon--on' : 'status-icon--off'">
            <i class="ri-steering-2-line"></i>
          </div>
          <div>
            <div class="text-muted small">Driver dispatch</div>
            <div class="fw-semibold">{{ driverDispatchEnabled ? 'Active' : 'Off' }}</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <form @submit.prevent="handleSubmit">
    <div class="row g-4">
      <!-- Sidebar navigation -->
      <div class="col-lg-3">
        <div class="card border-0 shadow-sm settings-nav-card">
          <div class="card-body p-2">
            <nav class="nav flex-column settings-nav">
              <button
                v-for="tab in TABS"
                :key="tab.id"
                type="button"
                class="nav-link text-start"
                :class="{ active: activeTab === tab.id }"
                @click="setTab(tab.id)"
              >
                <i :class="tab.icon" class="me-2"></i>
                <span>
                  <span class="d-block fw-medium">{{ tab.label }}</span>
                  <span class="d-block small text-muted nav-desc">{{ tab.desc }}</span>
                </span>
              </button>
            </nav>
          </div>
        </div>
      </div>

      <!-- Content panel -->
      <div class="col-lg-9">
        <div class="card border-0 shadow-sm">
          <div class="card-body p-4">
            <FoodSettingsHelp :tab="activeTab" />

            <!-- General -->
            <div v-show="activeTab === 'general'">
              <h5 class="mb-4">General</h5>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">Module access</h6>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food-delivery-addon">Enable Food Delivery</label>
                    <small>Master switch for the entire addon.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food-delivery-addon" v-model="form['food-delivery-addon']" :disabled="app_for === 'demo'" />
                  </div>
                </div>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food-delivery-user-web-addon">Customer website</label>
                    <small>Public ordering at <code>/food-delivery</code>. Requires base module.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input
                      class="form-check-input"
                      type="checkbox"
                      id="food-delivery-user-web-addon"
                      v-model="form['food-delivery-user-web-addon']"
                      :disabled="app_for === 'demo' || !form['food-delivery-addon']"
                    />
                  </div>
                </div>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="allow_store_self_registration">Store self-registration</label>
                    <small class="text-muted">Allow restaurants to register directly from the public front-end form (<a href="/register-store?vertical=food_delivery" target="_blank">/register-store?vertical=food_delivery</a>).</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input
                      class="form-check-input"
                      type="checkbox"
                      id="allow_store_self_registration"
                      v-model="form.allow_store_self_registration"
                      :disabled="app_for === 'demo'"
                    />
                  </div>
                </div>
              </div>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">App visibility</h6>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_show_on_user_app">User app / web</label>
                    <small>Show food delivery entry point to customers.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food_show_on_user_app" v-model="form.food_show_on_user_app" :disabled="app_for === 'demo'" />
                  </div>
                </div>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_show_on_driver_app">Driver app</label>
                    <small>Allow delivery drivers to receive food trip offers.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food_show_on_driver_app" v-model="form.food_show_on_driver_app" :disabled="app_for === 'demo'" />
                  </div>
                </div>
              </div>

              <div class="settings-section">
                <h6 class="settings-section-title">Defaults</h6>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="food_default_preparation_time_mins">Preparation time (minutes)</label>
                    <input type="number" min="1" class="form-control" id="food_default_preparation_time_mins" v-model="form.food_default_preparation_time_mins" :readonly="app_for === 'demo'" />
                    <small class="text-muted">Default for new store branches.</small>
                  </div>
                </div>
              </div>
            </div>

            <!-- Delivery -->
            <div v-show="activeTab === 'delivery'">
              <h5 class="mb-4">Delivery fees</h5>
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label" for="food_default_delivery_fee_type">Fee calculation</label>
                  <select class="form-select" id="food_default_delivery_fee_type" v-model="form.food_default_delivery_fee_type" :disabled="app_for === 'demo'">
                    <option value="flat">Flat fee</option>
                    <option value="distance">Distance-based</option>
                    <option value="both">Flat + distance</option>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="food_default_minimum_order_value">Minimum order value</label>
                  <input type="number" min="0" step="any" class="form-control" id="food_default_minimum_order_value" v-model="form.food_default_minimum_order_value" :readonly="app_for === 'demo'" />
                </div>
                <div v-if="form.food_default_delivery_fee_type !== 'distance'" class="col-md-6">
                  <label class="form-label" for="food_default_delivery_fee_flat">Flat fee</label>
                  <input type="number" min="0" step="any" class="form-control" id="food_default_delivery_fee_flat" v-model="form.food_default_delivery_fee_flat" :readonly="app_for === 'demo'" />
                </div>
                <div v-if="form.food_default_delivery_fee_type !== 'flat'" class="col-md-6">
                  <label class="form-label" for="food_default_delivery_fee_per_km">Per km rate</label>
                  <input type="number" min="0" step="any" class="form-control" id="food_default_delivery_fee_per_km" v-model="form.food_default_delivery_fee_per_km" :readonly="app_for === 'demo'" />
                </div>
                <div v-if="form.food_default_delivery_fee_type === 'both'" class="col-md-6">
                  <label class="form-label" for="food_default_delivery_fee_base_distance">Free distance (km)</label>
                  <input type="number" min="0" step="any" class="form-control" id="food_default_delivery_fee_base_distance" v-model="form.food_default_delivery_fee_base_distance" :readonly="app_for === 'demo'" />
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="food_delivery_fee_surge_enabled">Delivery fee surge</label>
                  <select class="form-select" id="food_delivery_fee_surge_enabled" v-model="form.food_delivery_fee_surge_enabled" :disabled="app_for === 'demo'">
                    <option :value="true">Enabled</option>
                    <option :value="false">Disabled</option>
                  </select>
                  <small class="text-muted">Applies a platform multiplier on top of store delivery fees.</small>
                </div>
                <div v-if="form.food_delivery_fee_surge_enabled" class="col-md-6">
                  <label class="form-label" for="food_delivery_fee_surge_multiplier">Surge multiplier</label>
                  <input type="number" min="0.1" step="0.1" class="form-control" id="food_delivery_fee_surge_multiplier" v-model="form.food_delivery_fee_surge_multiplier" :readonly="app_for === 'demo'" />
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="food_default_delivery_radius_km">Delivery radius (km)</label>
                  <input type="number" min="0" step="any" class="form-control" id="food_default_delivery_radius_km" v-model="form.food_default_delivery_radius_km" :readonly="app_for === 'demo'" />
                </div>
              </div>
            </div>

            <!-- Drivers -->
            <div v-show="activeTab === 'drivers'">
              <h5 class="mb-4">Driver dispatch</h5>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">Assignment</h6>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="food_driver_assign_when">Assign driver when</label>
                    <select class="form-select" id="food_driver_assign_when" v-model="form.food_driver_assign_when" :disabled="app_for === 'demo'">
                      <option value="ready">Order is ready for pickup</option>
                      <option value="accepted">Restaurant accepts the order</option>
                    </select>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="food_driver_search_radius_km">Search radius (km)</label>
                    <input type="number" min="0.5" step="any" class="form-control" id="food_driver_search_radius_km" v-model="form.food_driver_search_radius_km" :readonly="app_for === 'demo'" />
                    <small class="text-muted">How far to look for online drivers near the store.</small>
                  </div>
                </div>
              </div>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">Driver commission</h6>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="food_admin_commission_type_from_driver">Commission type</label>
                    <select class="form-select" id="food_admin_commission_type_from_driver" v-model="form.food_admin_commission_type_from_driver" :disabled="app_for === 'demo'">
                      <option value="1">Percentage</option>
                      <option value="0">Fixed amount</option>
                    </select>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="food_admin_commission_from_driver">Admin commission from driver</label>
                    <input type="number" min="0" step="any" class="form-control" id="food_admin_commission_from_driver" v-model="form.food_admin_commission_from_driver" :readonly="app_for === 'demo'" />
                  </div>
                </div>
                <div class="alert alert-info mt-3 mb-0" role="status">
                  Food deliveries are excluded from taxi incentives, driver levels/rewards, leaderboard, and referral ride/earning thresholds.
                  Subscription (and COD outstanding limits) still apply when matching food drivers.
                </div>
              </div>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">Delivery fee split</h6>
                <div class="row g-3 align-items-end">
                  <div class="col-md-5">
                    <label class="form-label" for="food_delivery_fee_platform_share">Platform share (%)</label>
                    <input
                      type="number"
                      min="0"
                      max="100"
                      step="any"
                      class="form-control"
                      id="food_delivery_fee_platform_share"
                      v-model="form.food_delivery_fee_platform_share"
                      :readonly="app_for === 'demo'"
                      @change="syncDriverShareFromPlatform"
                    />
                  </div>
                  <div class="col-md-2 text-center text-muted pb-2 d-none d-md-block">
                    <i class="ri-arrow-left-right-line fs-20"></i>
                  </div>
                  <div class="col-md-5">
                    <label class="form-label" for="food_delivery_fee_driver_share">Driver share (%)</label>
                    <input
                      type="number"
                      min="0"
                      max="100"
                      step="any"
                      class="form-control"
                      id="food_delivery_fee_driver_share"
                      v-model="form.food_delivery_fee_driver_share"
                      :readonly="app_for === 'demo'"
                      @change="syncPlatformShareFromDriver"
                    />
                  </div>
                </div>
                <div class="mt-2">
                  <span class="badge" :class="feeShareValid ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'">
                    Total: {{ feeShareTotal }}% {{ feeShareValid ? '' : '(must equal 100%)' }}
                  </span>
                </div>
              </div>

              <div class="settings-section">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                  <div>
                    <h6 class="settings-section-title mb-1">Eligible vehicle types</h6>
                    <small class="text-muted">
                      {{ eligibleVehicleCount === 0 ? 'All delivery vehicles allowed' : `${eligibleVehicleCount} selected` }}
                    </small>
                  </div>
                  <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-soft-primary" :disabled="app_for === 'demo'" @click="selectAllVehicleTypes">
                      Select all
                    </button>
                    <button type="button" class="btn btn-sm btn-soft-secondary" :disabled="app_for === 'demo'" @click="clearVehicleTypes">
                      Clear
                    </button>
                  </div>
                </div>
                <input
                  v-model="vehicleTypeSearch"
                  type="search"
                  class="form-control mb-3"
                  placeholder="Search vehicle types..."
                  :disabled="!vehicle_types.length"
                />
                <div v-if="!vehicle_types.length" class="text-muted small">No vehicle types configured in the system.</div>
                <div v-else-if="!filteredVehicleTypes.length" class="text-muted small">No matches for your search.</div>
                <div v-else class="vehicle-type-grid">
                  <label
                    v-for="type in filteredVehicleTypes"
                    :key="type.id"
                    class="vehicle-type-chip"
                    :class="{ 'vehicle-type-chip--selected': eligibleVehicleTypeIds.includes(type.id) }"
                  >
                    <input
                      class="form-check-input"
                      type="checkbox"
                      :value="type.id"
                      v-model="eligibleVehicleTypeIds"
                      :disabled="app_for === 'demo'"
                    />
                    <span>{{ type.name }}</span>
                  </label>
                </div>
              </div>

              <div class="settings-section mt-4">
                <h6 class="settings-section-title mb-1">Delivery zones</h6>
                <small class="text-muted d-block mb-3">
                  A zone needs to be enabled for delivery before food orders there can be assigned to a driver.
                  This doesn't set any fare — food's delivery fee always comes from the store settings above.
                </small>
                <div v-if="!zoneStates.length" class="text-muted small">No zones found for your service locations.</div>
                <div v-else class="table-responsive">
                  <table class="table table-sm align-middle mb-0">
                    <tbody>
                      <tr v-for="zone in zoneStates" :key="zone.id">
                        <td>{{ zone.name }}</td>
                        <td class="text-end" style="width: 220px;">
                          <span v-if="zone.delivery_enabled" class="badge bg-success-subtle text-success">
                            Delivery enabled
                          </span>
                          <button
                            v-else
                            type="button"
                            class="btn btn-sm btn-soft-primary"
                            :disabled="app_for === 'demo' || enablingZoneId === zone.id"
                            @click="enableZoneDelivery(zone)"
                          >
                            {{ enablingZoneId === zone.id ? 'Enabling…' : 'Enable delivery in this zone' }}
                          </button>
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>

            <!-- Orders -->
            <div v-show="activeTab === 'orders'">
              <h5 class="mb-4">Order rules</h5>
              <div class="settings-section">
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_order_auto_cancel_mins">Auto-cancel timeout</label>
                    <small>Minutes before an unaccepted order is cancelled.</small>
                  </div>
                  <div style="width: 120px;">
                    <input type="number" min="1" class="form-control form-control-sm" id="food_order_auto_cancel_mins" v-model="form.food_order_auto_cancel_mins" :readonly="app_for === 'demo'" />
                  </div>
                </div>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_order_otp_enabled">Delivery OTP</label>
                    <small>Require OTP verification at customer handoff.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food_order_otp_enabled" v-model="form.food_order_otp_enabled" :disabled="app_for === 'demo'" />
                  </div>
                </div>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_store_notifications_enabled">Store notifications</label>
                    <small>Realtime alerts for new orders in the store portal.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food_store_notifications_enabled" v-model="form.food_store_notifications_enabled" :disabled="app_for === 'demo'" />
                  </div>
                </div>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_auto_accept_orders_default">Auto-accept orders (default for new branches)</label>
                    <small>When enabled on a branch, new COD/wallet orders are accepted automatically (also works after online payment).</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food_auto_accept_orders_default" v-model="form.food_auto_accept_orders_default" :disabled="app_for === 'demo'" />
                  </div>
                </div>
              </div>
            </div>

            <!-- Finance -->
            <div v-show="activeTab === 'finance'">
              <h5 class="mb-4">Commissions & fees</h5>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">Tax</h6>
                <div class="col-md-6 px-0">
                  <label class="form-label" for="service_tax_for_food">Service tax on food (%)</label>
                  <input type="number" min="0" step="any" class="form-control" id="service_tax_for_food" v-model="form.service_tax_for_food" :readonly="app_for === 'demo'" />
                </div>
              </div>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">Store commission</h6>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="admin_commission_type_for_store">Type</label>
                    <select class="form-select" id="admin_commission_type_for_store" v-model="form.admin_commission_type_for_store" :disabled="app_for === 'demo'">
                      <option value="1">Percentage</option>
                      <option value="0">Fixed amount</option>
                    </select>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="admin_commission_for_store">Amount</label>
                    <input type="number" min="0" step="any" class="form-control" id="admin_commission_for_store" v-model="form.admin_commission_for_store" :readonly="app_for === 'demo'" />
                  </div>
                </div>
              </div>

              <div class="settings-section mb-4">
                <h6 class="settings-section-title">Customer fee</h6>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="admin_commission_type_from_customer">Type</label>
                    <select class="form-select" id="admin_commission_type_from_customer" v-model="form.admin_commission_type_from_customer" :disabled="app_for === 'demo'">
                      <option value="1">Percentage</option>
                      <option value="0">Fixed amount</option>
                    </select>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="admin_commission_from_customer">Amount</label>
                    <input type="number" min="0" step="any" class="form-control" id="admin_commission_from_customer" v-model="form.admin_commission_from_customer" :readonly="app_for === 'demo'" />
                  </div>
                </div>
              </div>

              <div class="settings-section">
                <h6 class="settings-section-title">Order fees</h6>
                <div class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label" for="food_convenience_fee_type">Convenience fee type</label>
                    <select class="form-select" id="food_convenience_fee_type" v-model="form.food_convenience_fee_type" :disabled="app_for === 'demo'">
                      <option value="1">Percentage</option>
                      <option value="0">Fixed amount</option>
                    </select>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="food_convenience_fee">Convenience fee</label>
                    <input type="number" min="0" step="any" class="form-control" id="food_convenience_fee" v-model="form.food_convenience_fee" :readonly="app_for === 'demo'" />
                  </div>
                  <div class="col-md-6">
                    <label class="form-label" for="food_fail_contact_seconds">Failed delivery contact wait (seconds)</label>
                    <input type="number" min="0" step="1" class="form-control" id="food_fail_contact_seconds" v-model="form.food_fail_contact_seconds" :readonly="app_for === 'demo'" />
                    <small class="text-muted">After pickup, driver must wait this long before marking customer unreachable.</small>
                  </div>
                  <div class="col-12">
                    <div class="alert alert-light border mb-0 py-2 small">
                      Cancellation timers, fees, and driver compensation are managed under
                      <a href="/food-delivery/admin/cancellation-policies">Cancellation Policies</a>.
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Approval -->
            <div v-show="activeTab === 'approval'">
              <h5 class="mb-4">Approvals</h5>
              <div class="settings-section">
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_auto_approve_store_owner">Auto-approve store owners</label>
                    <small>Skip manual review after owner registration.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food_auto_approve_store_owner" v-model="form.food_auto_approve_store_owner" :disabled="app_for === 'demo'" />
                  </div>
                </div>
                <div class="settings-row">
                  <div class="settings-row-label">
                    <label for="food_auto_approve_store_branch">Auto-approve new branches</label>
                    <small>Automatically approve branches added by owners.</small>
                  </div>
                  <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="food_auto_approve_store_branch" v-model="form.food_auto_approve_store_branch" :disabled="app_for === 'demo'" />
                  </div>
                </div>
              </div>
            </div>

            <!-- Payouts -->
            <div v-show="activeTab === 'payout'">
              <h5 class="mb-4">Store payouts</h5>
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label" for="food_store_payout_schedule">Schedule</label>
                  <select class="form-select" id="food_store_payout_schedule" v-model="form.food_store_payout_schedule" :disabled="app_for === 'demo'">
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly</option>
                    <option value="manual">Manual</option>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="food_minimum_payout_amount">Minimum payout amount</label>
                  <input type="number" min="0" step="any" class="form-control" id="food_minimum_payout_amount" v-model="form.food_minimum_payout_amount" :readonly="app_for === 'demo'" />
                </div>
              </div>

              <h5 class="mb-3 mt-4">Driver COD settlements</h5>
              <div class="settings-row mb-3">
                <div class="settings-row-label">
                  <label for="food_cod_settlement_enabled">Enable COD cash ledger</label>
                  <small>Track remittance due when drivers collect COD cash.</small>
                </div>
                <div class="form-check form-switch mb-0">
                  <input class="form-check-input" type="checkbox" id="food_cod_settlement_enabled" v-model="form.food_cod_settlement_enabled" :disabled="app_for === 'demo'" />
                </div>
              </div>
              <div class="row g-3">
                <div class="col-md-4">
                  <label class="form-label" for="food_cod_outstanding_limit">Outstanding limit</label>
                  <input type="number" min="0" step="any" class="form-control" id="food_cod_outstanding_limit" v-model="form.food_cod_outstanding_limit" :readonly="app_for === 'demo'" />
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="food_cod_settlement_cycle">Settlement cycle</label>
                  <select class="form-select" id="food_cod_settlement_cycle" v-model="form.food_cod_settlement_cycle" :disabled="app_for === 'demo'">
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly</option>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="food_cod_reminder_hours">Reminder every (hours)</label>
                  <input type="number" min="1" class="form-control" id="food_cod_reminder_hours" v-model="form.food_cod_reminder_hours" :readonly="app_for === 'demo'" />
                </div>
              </div>
              <div class="settings-row mt-3">
                <div class="settings-row-label">
                  <label for="food_cod_block_on_limit">Block COD above limit</label>
                  <small>Stop new COD food assigns when outstanding exceeds limit.</small>
                </div>
                <div class="form-check form-switch mb-0">
                  <input class="form-check-input" type="checkbox" id="food_cod_block_on_limit" v-model="form.food_cod_block_on_limit" :disabled="app_for === 'demo'" />
                </div>
              </div>
              <div class="settings-row">
                <div class="settings-row-label">
                  <label for="food_cod_auto_wallet_deduct">Auto deduct from wallet</label>
                  <small>After COD deliver, deduct remittance from driver wallet when funded.</small>
                </div>
                <div class="form-check form-switch mb-0">
                  <input class="form-check-input" type="checkbox" id="food_cod_auto_wallet_deduct" v-model="form.food_cod_auto_wallet_deduct" :disabled="app_for === 'demo'" />
                </div>
              </div>
              <div class="settings-row">
                <div class="settings-row-label">
                  <label for="food_cod_credit_earnings_to_wallet">Credit COD earnings to wallet</label>
                  <small>Default off — driver keeps delivery share in cash (net remittance).</small>
                </div>
                <div class="form-check form-switch mb-0">
                  <input class="form-check-input" type="checkbox" id="food_cod_credit_earnings_to_wallet" v-model="form.food_cod_credit_earnings_to_wallet" :disabled="app_for === 'demo'" />
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Sticky save bar -->
    <div class="settings-save-bar" :class="{ 'settings-save-bar--visible': isDirty }">
      <div class="d-flex align-items-center justify-content-between gap-3">
        <span class="text-muted small">
          <i class="ri-edit-line me-1"></i> You have unsaved changes
        </span>
        <button type="submit" class="btn btn-primary" :disabled="saving || app_for === 'demo'">
          <i v-if="saving" class="ri-loader-4-line ri-spin me-1"></i>
          {{ saving ? 'Saving...' : 'Save settings' }}
        </button>
      </div>
    </div>
  </form>

  <!-- Toast alerts -->
  <Teleport to="body">
    <div v-if="successMessage" class="settings-toast settings-toast--success">
      <i class="ri-checkbox-circle-line me-2"></i>
      {{ successMessage }}
      <button type="button" class="btn-close btn-close-sm ms-3" @click="dismissMessage"></button>
    </div>
    <div v-if="alertMessage" class="settings-toast settings-toast--error">
      <i class="ri-error-warning-line me-2"></i>
      {{ alertMessage }}
      <button type="button" class="btn-close btn-close-sm ms-3" @click="dismissMessage"></button>
    </div>
  </Teleport>
  </Layout>
</template>

<style scoped>
.status-icon {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.25rem;
}
.status-icon--on {
  background: rgba(10, 179, 156, 0.12);
  color: #0ab39c;
}
.status-icon--off {
  background: rgba(108, 117, 125, 0.12);
  color: #6c757d;
}

.settings-nav-card {
  position: sticky;
  top: 80px;
}

.settings-nav .nav-link {
  border: none;
  border-radius: 8px;
  padding: 0.75rem 1rem;
  color: var(--vz-body-color);
  display: flex;
  align-items: flex-start;
  gap: 0.25rem;
  margin-bottom: 2px;
  transition: background 0.15s;
}
.settings-nav .nav-link:hover {
  background: rgba(var(--vz-primary-rgb), 0.06);
}
.settings-nav .nav-link.active {
  background: rgba(var(--vz-primary-rgb), 0.1);
  color: var(--vz-primary);
}
.settings-nav .nav-link.active .nav-desc {
  color: var(--vz-primary) !important;
  opacity: 0.75;
}

.settings-section {
  border: 1px solid var(--vz-border-color);
  border-radius: 10px;
  padding: 1.25rem;
}
.settings-section-title {
  font-size: 0.8rem;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: var(--vz-secondary-color);
  margin-bottom: 1rem;
}

.settings-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.75rem 0;
  border-bottom: 1px solid var(--vz-border-color);
}
.settings-row:last-child {
  border-bottom: none;
  padding-bottom: 0;
}
.settings-row:first-of-type {
  padding-top: 0;
}
.settings-row-label label {
  font-weight: 500;
  margin-bottom: 0.1rem;
  display: block;
}
.settings-row-label small {
  color: var(--vz-secondary-color);
  display: block;
}

.vehicle-type-grid {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  max-height: 240px;
  overflow-y: auto;
  padding: 2px;
}
.vehicle-type-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.4rem 0.75rem;
  border: 1px solid var(--vz-border-color);
  border-radius: 999px;
  cursor: pointer;
  font-size: 0.875rem;
  margin: 0;
  transition: border-color 0.15s, background 0.15s;
}
.vehicle-type-chip input {
  margin: 0;
}
.vehicle-type-chip--selected {
  border-color: var(--vz-primary);
  background: rgba(var(--vz-primary-rgb), 0.08);
  color: var(--vz-primary);
}

.settings-save-bar {
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  background: var(--vz-card-bg, #fff);
  border-top: 1px solid var(--vz-border-color);
  padding: 0.875rem 1.5rem;
  z-index: 1040;
  transform: translateY(100%);
  transition: transform 0.25s ease;
  box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.08);
}
.settings-save-bar--visible {
  transform: translateY(0);
}

.settings-toast {
  position: fixed;
  bottom: 24px;
  right: 24px;
  z-index: 1060;
  padding: 0.875rem 1.25rem;
  border-radius: 10px;
  display: flex;
  align-items: center;
  box-shadow: 0 8px 24px rgba(0, 0, 0, 0.12);
  max-width: 420px;
  animation: slideUp 0.3s ease;
}
.settings-toast--success {
  background: #0ab39c;
  color: #fff;
}
.settings-toast--error {
  background: #f06548;
  color: #fff;
}
.settings-toast .btn-close {
  filter: brightness(0) invert(1);
  opacity: 0.8;
}

@keyframes slideUp {
  from { transform: translateY(16px); opacity: 0; }
  to { transform: translateY(0); opacity: 1; }
}

@media (max-width: 991.98px) {
  .settings-nav-card {
    position: static;
  }
  .settings-nav {
    flex-direction: row !important;
    flex-wrap: nowrap;
    overflow-x: auto;
    gap: 0.25rem;
    padding-bottom: 0.25rem;
  }
  .settings-nav .nav-link {
    white-space: nowrap;
    flex-shrink: 0;
  }
  .settings-nav .nav-desc {
    display: none !important;
  }
}
</style>
