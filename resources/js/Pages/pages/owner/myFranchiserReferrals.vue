<script>
import { Head } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import { ref } from "vue";
import { useI18n } from 'vue-i18n';
import { BCard, BCardBody, BCardHeader, BRow, BCol, BProgress, BBadge } from 'bootstrap-vue-next';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    BCard,
    BCardBody,
    BCardHeader,
    BRow,
    BCol,
    BProgress,
    BBadge,
  },
  props: {
    franchiserData: Object,
    currency_code: String,
    currency_symbol: String,
  },
  setup(props) {
    const { t } = useI18n();
    const showDrivers = ref(false);

    const formatCurrency = (amount) => {
      const numAmount = parseFloat(amount) || 0;
      if (props.currency_symbol) {
        return props.currency_symbol + ' ' + numAmount.toFixed(2);
      }
      return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: props.currency_code || 'USD',
      }).format(numAmount);
    };

    const getProgressVariant = (percentage) => {
      if (percentage >= 100) return 'success';
      if (percentage >= 75) return 'info';
      if (percentage >= 50) return 'warning';
      return 'danger';
    };

    const toggleDrivers = () => {
      showDrivers.value = !showDrivers.value;
    };

    return {
      t,
      showDrivers,
      formatCurrency,
      getProgressVariant,
      toggleDrivers,
    };
  }
};
</script>

<template>
  <Layout>
    <Head title="My Referral Rewards" />
    <PageHeader :title="$t('my_referral_rewards')" :pageTitle="$t('my_referral_rewards')" />

    <BRow>
      <BCol xl="12">
        <BCard no-body class="referral-card">
          <BCardHeader class="d-flex align-items-center">
            <div class="flex-grow-1">
              <h5 class="card-title mb-0">
                <i class="ri-award-line me-2"></i>
                {{ $t('franchiser_referral_rewards') }}
              </h5>
            </div>
            <BBadge :variant="franchiserData.is_eligible ? 'success' : 'warning'" class="fs-12">
              {{ franchiserData.is_eligible ? $t('eligible') : $t('in_progress') }}
            </BBadge>
          </BCardHeader>
          <BCardBody>
            
            <!-- Reward Overview -->
            <div class="row mb-4">
              <div class="col-md-3">
                <div class="text-center p-3 border rounded bg-soft-success">
                  <div class="avatar-sm mx-auto mb-3">
                    <div class="avatar-title bg-success text-white rounded-circle">
                      <i class="ri-group-line fs-20"></i>
                    </div>
                  </div>
                  <h4 class="mb-1 text-success">{{ franchiserData.total_drivers }}</h4>
                  <p class="text-muted mb-0 fs-13">{{ $t('total_drivers') }}</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="text-center p-3 border rounded bg-soft-primary">
                  <div class="avatar-sm mx-auto mb-3">
                    <div class="avatar-title bg-primary text-white rounded-circle">
                      <i class="ri-money-dollar-box-line fs-20"></i>
                    </div>
                  </div>
                  <h4 class="mb-1 text-primary">{{ formatCurrency(franchiserData.reward_per_driver) }}</h4>
                  <p class="text-muted mb-0 fs-13">{{ $t('reward_per_eligible_driver') }}</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="text-center p-3 border rounded bg-soft-danger">
                  <div class="avatar-sm mx-auto mb-3">
                    <div class="avatar-title bg-danger text-white rounded-circle">
                      <i class="ri-trophy-line fs-20"></i>
                    </div>
                  </div>
                  <h4 class="mb-1 text-danger">{{ franchiserData.eligible_drivers_count }} {{ $t('drivers') }}</h4>
                  <p class="text-muted mb-0 fs-13">{{ $t('eligible_for_reward') }}</p>
                </div>
              </div>
              <div class="col-md-3">
                <div class="text-center p-3 border rounded bg-soft-info">
                  <div class="avatar-sm mx-auto mb-3">
                    <div class="avatar-title bg-info text-white rounded-circle">
                      <i class="ri-wallet-3-line fs-20"></i>
                    </div>
                  </div>
                  <h4 class="mb-1 text-info">{{ formatCurrency(franchiserData.total_drivers * franchiserData.reward_per_driver) }}</h4>
                  <p class="text-muted mb-0 fs-13">{{ $t('total_estimated_rewards') }}</p>
                </div>
              </div>
            </div>

            <!-- Progress Section -->
            <div class="mb-4">
              <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="mb-0">{{ $t('progress_to_reward') }}</h6>
                <span class="fw-semibold">{{ franchiserData.progress_percentage }}%</span>
              </div>
              <BProgress
                :value="franchiserData.progress_percentage"
                :variant="getProgressVariant(franchiserData.progress_percentage)"
                height="15px"
                class="mb-2"
              />
              <small class="text-muted">
                {{ $t('complete_both_conditions_to_earn_reward') }}
              </small>
            </div>

            <!-- Conditions Info -->
            <div class="alert alert-info mb-4">
              <h6 class="alert-heading"><i class="ri-information-line me-2"></i>{{ $t('how_it_works') }}</h6>
              <p class="mb-2">
                <strong>{{ $t('reward_per_driver') }}:</strong> {{ formatCurrency(franchiserData.reward_per_driver) }}
              </p>
              <p class="mb-0">
                <i class="ri-checkbox-circle-line me-1"></i>
                {{ $t('each_driver_must_complete') }} <strong>{{ franchiserData.required_rides_per_driver }}</strong> {{ $t('rides_to_be_eligible') }}
              </p>
              <p class="mb-0 mt-1">
                <i class="ri-money-dollar-circle-line me-1"></i>
                {{ $t('you_earn_reward_for_each_eligible_driver') }}
              </p>
            </div>

            <!-- Earned Rewards Section -->
            <div v-if="franchiserData.referral_earnings && franchiserData.referral_earnings.length > 0" class="mb-4">
              <div class="card border-success">
                <div class="card-header bg-soft-success">
                  <h6 class="mb-0">
                    <i class="ri-award-line me-2"></i>{{ $t('earned_referral_rewards') }}
                  </h6>
                </div>
                <div class="card-body">
                  <div class="row mb-3">
                    <div class="col-md-4">
                      <div class="text-center p-2 border rounded">
                        <small class="text-muted d-block">{{ $t('total_earned') }}</small>
                        <h5 class="mb-0 text-success">{{ formatCurrency(franchiserData.earned_rewards.total) }}</h5>
                      </div>
                    </div>
                    <div class="col-md-4">
                      <div class="text-center p-2 border rounded">
                        <small class="text-muted d-block">{{ $t('approved') }}</small>
                        <h5 class="mb-0 text-primary">{{ formatCurrency(franchiserData.earned_rewards.approved) }}</h5>
                      </div>
                    </div>
                    <div class="col-md-4">
                      <div class="text-center p-2 border rounded">
                        <small class="text-muted d-block">{{ $t('pending') }}</small>
                        <h5 class="mb-0 text-warning">{{ formatCurrency(franchiserData.earned_rewards.pending) }}</h5>
                      </div>
                    </div>
                  </div>

                  <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                      <thead class="table-light">
                        <tr>
                          <th>{{ $t('driver_name') }}</th>
                          <th>{{ $t('mobile') }}</th>
                          <th>{{ $t('amount') }}</th>
                          <th>{{ $t('earned_date') }}</th>
                          <th>{{ $t('status') }}</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="earning in franchiserData.referral_earnings" :key="earning.id">
                          <td>{{ earning.driver_name }}</td>
                          <td>{{ earning.driver_mobile }}</td>
                          <td><strong class="text-success">{{ formatCurrency(earning.amount) }}</strong></td>
                          <td><small>{{ new Date(earning.earned_at).toLocaleDateString() }}</small></td>
                          <td>
                            <BBadge :variant="earning.status === 'approved' ? 'success' : earning.status === 'pending' ? 'warning' : 'danger'" class="fs-11">
                              {{ earning.status }}
                            </BBadge>
                          </td>
                        </tr>
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>
            </div>

            <!-- Drivers List -->
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h6 class="mb-0">{{ $t('my_drivers') }} ({{ franchiserData.drivers.length }})</h6>
              <button
                @click="toggleDrivers"
                class="btn btn-sm btn-soft-primary"
              >
                <i :class="showDrivers ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i>
                {{ showDrivers ? $t('hide_drivers') : $t('view_drivers') }}
              </button>
            </div>

            <div v-show="showDrivers" class="table-responsive">
              <table class="table table-hover table-bordered mb-0">
                <thead class="table-light">
                  <tr>
                    <th>{{ $t('driver_name') }}</th>
                    <th>{{ $t('mobile') }}</th>
                    <th>{{ $t('completed_rides') }}</th>
                    <th>{{ $t('status') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="driver in franchiserData.drivers" :key="driver.id">
                    <td>
                      <div class="d-flex align-items-center">
                        <div class="avatar-xs me-2">
                          <div :class="driver.is_eligible ? 'avatar-title bg-soft-success text-success rounded-circle fs-10' : 'avatar-title bg-soft-warning text-warning rounded-circle fs-10'">
                            {{ driver.name ? driver.name.charAt(0).toUpperCase() : 'D' }}
                          </div>
                        </div>
                        <div>
                          <p class="mb-0 fw-medium">{{ driver.name }}</p>
                        </div>
                      </div>
                    </td>
                    <td>{{ driver.mobile }}</td>
                    <td>
                      <BBadge variant="info" class="fs-11">{{ driver.completed_rides }} / {{ driver.required_rides }}</BBadge>
                    </td>
                    <td>
                      <BBadge :variant="driver.is_eligible ? 'success' : 'warning'" class="fs-11">
                        {{ driver.is_eligible ? '✓ ' + $t('eligible') : '⏳ ' + $t('pending') }}
                      </BBadge>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div v-if="franchiserData.drivers.length === 0" class="text-center py-5">
              <i class="ri-user-add-line display-4 text-muted"></i>
              <p class="text-muted mt-3">{{ $t('no_drivers_linked_yet') }}</p>
            </div>

          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>

<style scoped>
.referral-card {
  border: 2px solid #f3f6f9;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
}

.avatar-sm {
  width: 3rem;
  height: 3rem;
}

.avatar-xs {
  width: 2rem;
  height: 2rem;
}

.avatar-title {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: 600;
}

.bg-soft-primary {
  background-color: rgba(64, 81, 137, 0.1);
}

.bg-soft-info {
  background-color: rgba(41, 156, 219, 0.1);
}

.bg-soft-success {
  background-color: rgba(10, 179, 156, 0.1);
}

.bg-soft-warning {
  background-color: rgba(247, 184, 75, 0.1);
}

.btn-soft-primary {
  color: #405189;
  background-color: rgba(64, 81, 137, 0.1);
  border: none;
}

.btn-soft-primary:hover {
  background-color: rgba(64, 81, 137, 0.2);
  color: #405189;
}
</style>
