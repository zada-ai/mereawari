<script>
import { Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Pagination from "@/Components/Pagination.vue";
import { ref, watch } from "vue";
import axios from "axios";
import imageUpload from "@/Components/widgets/imageUpload.vue";
import Multiselect from "@vueform/multiselect";
import FormValidation from "@/Components/FormValidation.vue";
import { useI18n } from 'vue-i18n';
import { BCard, BCardBody } from 'bootstrap-vue-next';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    Pagination,
    Multiselect,
    FormValidation,
    imageUpload,
  },
  props: {
    successMessage: String,
    alertMessage: String,
    referral_commission_amount_for_franchiser: Object,
    enable_franchiser_referral_earnings: Object,
    app_for: String,
    validate: Function,
    franchiser_referral_type: Object,
    enable_franchiser_referral_condition_by_earning: Object,
    enable_franchiser_referral_condition_by_ride_count: Object,
    franchiser_referral_condition_driver_ride_count: Object,
    franchiser_referral_condition_driver_earning_amount: Object,
    currency_code: String,
    currency_symbol: String,
  },
  setup(props) {
    console.log("enable_franchiser_referral_earnings",props.enable_franchiser_referral_earnings);
    const { t } = useI18n();
    const form = useForm({
      enable_franchiser_referral_earnings: props.enable_franchiser_referral_earnings ?? false,
      franchiser_referral_type: props.franchiser_referral_type?.value ?? "",
      enable_franchiser_referral_condition_by_earning: props.enable_franchiser_referral_condition_by_earning ?? false,
      enable_franchiser_referral_condition_by_ride_count:props.enable_franchiser_referral_condition_by_ride_count ?? false,
      franchiser_referral_condition_driver_ride_count:props.franchiser_referral_condition_driver_ride_count?.value ?? "",
      franchiser_referral_condition_driver_earning_amount:props.franchiser_referral_condition_driver_earning_amount?.value ?? "",
      referral_commission_amount_for_franchiser: props.referral_commission_amount_for_franchiser?.value ?? "",
    });

    const validationRef = ref(null);
    const errors = ref({});
    const successMessage = ref(props.successMessage || '');
    const alertMessage = ref(props.alertMessage || '');

    const dismissMessage = () => {
      successMessage.value = "";
      alertMessage.value = "";
    };

    const handleSubmit = async () => {
      errors.value = validationRef.value.validate();

      if (Object.keys(errors.value).length > 0) {
        return;
      }

      try {
        const response = await axios.post(`/franchiser-referral-settings/update`, form.data());
        console.log("response",response);

        if (response.status === 200) {
          successMessage.value = t('referral_settings_updated_successfully');
          router.get(window.location.pathname + window.location.search);
        } else {
          alertMessage.value = t('failed_to_update_referral_settings');
        }
      } catch (error) {
        if (error.response && error.response.status === 422) {
          errors.value = error.response.data.errors;
        } else {
          console.error(t('error_updating_referral_settings'), error);
          alertMessage.value = t('failed_to_update_referral_settings');
        }
      }
    };

    const handleToggle = async (event) => {
      const isChecked = event.target.checked;
      const dataKey = event.target.getAttribute('data-key');

      form[dataKey] = isChecked; // Update form value based on checkbox state

      try {
        const response = await axios.post(`/franchiser-referral-settings/toggle`, {
          key: dataKey,
          enabled: isChecked,
        });

        if (response.status === 200) {
          successMessage.value = t('referral_settings_toggled_successfully');
        } else {
          alertMessage.value = t('failed_to_toggle_referral_settings');
        }
      } catch (error) {
        console.error(t('error_toggling_referral_settings'), error);
        alertMessage.value = t('failed_to_toggle_referral_settings');
      }
    };

    return {
      form,
      successMessage,
      alertMessage,
      handleSubmit,
      dismissMessage,
      handleToggle,
      validationRef,
      errors,
    };
  },
  methods: {
  onToggleCondition(type) {
    if (type === 'ride') {
      if (this.form.enable_franchiser_referral_condition_by_ride_count) {
        this.form.enable_franchiser_referral_condition_by_earning = false;
      }
    } else if (type === 'earning') {
      if (this.form.enable_franchiser_referral_condition_by_earning) {
        this.form.enable_franchiser_referral_condition_by_ride_count = false;
      }
    }
  },
},
};
</script>

<template>
  <Layout>
    <Head title="Franchiser Referral Settings" />
    <PageHeader :title="$t('franchiser-referral-settings')" :pageTitle="$t('franchiser-referral-settings')" />
    <BRow>
      <BCol lg="12">
        <BCard v-if="app_for === 'demo'" no-body id="tasksList">
          <BCardHeader class="border-0">
            <div class="alert bg-warning border-warning fs-18" role="alert">
              <strong> {{$t('note')}} : <em> {{$t('actions_restricted_due_to_demo_mode')}}</em> </strong>
            </div>
          </BCardHeader>
        </BCard>
        <BCard no-body id="tasksList">
          <BCardBody class="border border-dashed border-end-0 border-start-0">
            <form @submit.prevent="handleSubmit">
              <FormValidation :form="form" :rules="validationRules" ref="validationRef">

                <!-- Franchiser Referral Earnings Setup -->
                <section class="row">
                  <div class="accordion custom-accordionwithicon-plus" id="accordionWithplusiconFranchiser">
                    <div class="accordion-item">
                      <div class="accordion-header" id="accordionwithplusExampleFranchiser">
                        <div class="card border rounded">
                          <div class="card-body">
                            <div class="d-flex mt-1">
                              <div>
                                <h5>{{ $t("franchiser_referral_earnings_setup") }}</h5>
                                <p class="fs-12">
                                  {{ $t("reward_franchisers_for_drivers_they_onboard_and_their_completed_rides") }}
                                </p>
                              </div>
                              <div class="ms-auto">
                                <div class="form-check form-switch form-switch-lg mt-2">
                                  <input class="form-check-input"
                                         type="checkbox"
                                         data-bs-toggle="collapse"
                                         data-bs-target="#showContentFranchiser"
                                         aria-expanded="true"
                                         :disabled="app_for == 'demo'"
                                         aria-controls="showContentFranchiser"
                                         @change="handleToggle"
                                         data-key="enable_franchiser_referral_earnings"
                                         aria-label="Toggle Franchiser Referral Earnings Setup"
                                         v-model="form.enable_franchiser_referral_earnings">
                                </div>
                              </div>
                           </div>
                          </div>
                        </div>
                      </div>
                      <!-- Accordion Content -->
                      <div
                        id="showContentFranchiser"
                        class="accordion-collapse collapse"
                        :class="{ show: form.enable_franchiser_referral_earnings }"
                        aria-labelledby="accordionwithplusExampleFranchiser"
                        data-bs-parent="#accordionWithplusiconFranchiser"
                      >
                        <div class="accordion-body">
                          <div class="card border rounded">
                            <div class="card-body p-4">

                              <!-- Reward Amount -->
                              <div class="row mb-4">
                                <div class="col-lg-12">
                                  <label for="referral_commission_amount_for_franchiser" class="form-label fw-semibold">
                                    {{ $t("reward_amount") }} <span v-if="currency_symbol">({{ currency_symbol }})</span>
                                  </label>
                                  <div class="input-group">
                                    <span v-if="currency_symbol" class="input-group-text">{{ currency_symbol }}</span>
                                    <input
                                      type="number"
                                      class="form-control"
                                      placeholder="e.g., 500"
                                      id="referral_commission_amount_for_franchiser"
                                      :readonly="app_for == 'demo'"
                                      v-model="form.referral_commission_amount_for_franchiser"
                                    />
                                  </div>
                                  <small class="form-text text-muted">
                                    {{ $t("total_reward_franchiser_will_receive") }}
                                  </small>
                                </div>
                              </div>

                              <!-- Rides Per Driver Required -->
                              <div class="row mb-4">
                                <div class="col-lg-12">
                                  <label class="form-label fw-semibold">{{ $t("rides_required_per_driver") }}</label>
                                  <input
                                    type="number"
                                    class="form-control"
                                    :readonly="app_for == 'demo'"
                                    placeholder="e.g., 10"
                                    id="franchiser_referral_condition_driver_ride_count"
                                    v-model="form.franchiser_referral_condition_driver_ride_count"
                                  />
                                  <small class="form-text text-muted">
                                    {{ $t("number_of_rides_each_driver_must_complete_to_earn_reward") }}
                                  </small>
                                </div>
                              </div>

                              <div class="alert alert-info">
                                <i class="ri-information-line me-2"></i>
                                {{ $t("franchiser_earns_reward_for_each_driver_who_completes_required_rides") }}
                              </div>

                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </section>
              <!-- Submit Button -->
              <div v-if="app_for!== 'demo'" class="mt-4">
                <button type="submit" class="btn btn-primary">{{$t("update_referral_settings")}}</button>
              </div>
              </FormValidation>
            </form>
            <div v-if="successMessage" class="alert alert-success mt-3" role="alert">
              {{ successMessage }}
              <button type="button" class="btn-close" aria-label="Close" @click="dismissMessage"></button>
            </div>
            <div v-if="alertMessage" class="alert alert-danger mt-3" role="alert">
              {{ alertMessage }}
              <button type="button" class="btn-close" aria-label="Close" @click="dismissMessage"></button>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
<style scoped>
.custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 20px;
}
.rtl .custom-alert {
  max-width: 600px;
  float: left;
  top: -300px;
  right: 10px;
}
@media only screen and (max-width: 1024px) {
.custom-alert {
  max-width: 600px;
  float: right;
  position: fixed;
  top: 90px;
  right: 20px;
}
.rtl .custom-alert {
  max-width: 600px;
  float: left;
  top: -230px;
  right: 10px;
}
}
.accordion-button:not(.collapsed)
{
  background-color: #f3f6f9 !important;
}

.custom-accordionwithicon-plus .accordion-button:not(.collapsed)::after{
  content: "" !important;
}

.custom-accordionwithicon-plus .accordion-button::after{
  content: "" !important;
}
.rank{
  position: absolute;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  font-weight: 800;
}
/* tootip */
.tooltip-wrapper {
  position: relative;
  display: inline-block;
  margin-left: 8px;
}

.tooltip-icon {
  color: #007bff;
  cursor: pointer;
  font-size: 16px;
}

.tooltip-text {
  visibility: hidden;
  opacity: 0;
  background-color: #f0f0f0;
  color: #222222;
  text-align: left;
  border-radius: 8px;
  padding: 10px;
  position: absolute;
  z-index: 100;
  bottom: 130%; /* position above icon */
  left: 50%;
  transform: translateX(-50%);
  transition: opacity 0.2s ease-in-out;
  font-size: 13px;
  line-height: 1.4;
  width: 380px;
  white-space: normal;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
}

.tooltip-wrapper:hover .tooltip-text {
  visibility: visible;
  opacity: 1;
}
</style>
