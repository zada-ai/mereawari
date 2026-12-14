<script>
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { BCard, BCardBody, BCardHeader, BProgress, BBadge } from 'bootstrap-vue-next';

export default {
  name: 'FranchiserReferralWidget',
  components: {
    BCard,
    BCardBody,
    BCardHeader,
    BProgress,
    BBadge,
  },
  props: {
    franchiserReferralData: {
      type: Object,
      default: null
    },
    currencySymbol: {
      type: String,
      default: '$'
    }
  },
  setup(props) {
    const { t } = useI18n();
    const showDrivers = ref(false);

    const formatCurrency = (amount) => {
      return new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
      }).format(amount || 0);
    };

    const getProgressVariant = (percentage) => {
      if (percentage >= 100) return 'success';
      if (percentage >= 75) return 'info';
      if (percentage >= 50) return 'warning';
      return 'danger';
    };

    const getConditionText = () => {
      if (!props.franchiserReferralData) return '';

      const { condition_type, required_target, current_progress, referral_type } = props.franchiserReferralData;

      if (referral_type === 'instant') {
        return t('reward_instant_on_driver_signup');
      }

      if (condition_type === 'ride_count') {
        return `${current_progress} / ${required_target} ${t('rides_completed')}`;
      } else if (condition_type === 'earning') {
        return `${formatCurrency(current_progress)} / ${formatCurrency(required_target)} ${t('earned')}`;
      }

      return '';
    };

    const toggleDrivers = () => {
      showDrivers.value = !showDrivers.value;
    };

    return {
      t,
      showDrivers,
      formatCurrency,
      getProgressVariant,
      getConditionText,
      toggleDrivers,
    };
  }
};
</script>

<template>
  <BCard v-if="franchiserReferralData && franchiserReferralData.referral_enabled" no-body class="franchiser-referral-widget">
    <BCardHeader class="d-flex align-items-center">
      <div class="flex-grow-1">
        <h5 class="card-title mb-0">
          <i class="ri-award-line me-2"></i>
          {{ $t('franchiser_referral_rewards') }}
        </h5>
      </div>
      <div class="d-flex align-items-center gap-2">
        <a href="/my-franchiser-referrals" class="btn btn-sm btn-soft-primary">
          <i class="ri-external-link-line me-1"></i>{{ $t('view_details') }}
        </a>
        <BBadge :variant="franchiserReferralData.is_eligible ? 'success' : 'warning'" class="fs-12">
          {{ franchiserReferralData.is_eligible ? $t('eligible') : $t('in_progress') }}
        </BBadge>
      </div>
    </BCardHeader>
    <BCardBody>
      <!-- Reward Status -->
      <div class="row mb-4">
        <div class="col-md-4">
          <div class="d-flex align-items-center mb-3">
            <div class="flex-shrink-0">
              <div class="avatar-sm">
                <div class="avatar-title bg-soft-primary text-primary rounded">
                  <i class="ri-money-dollar-circle-line fs-20"></i>
                </div>
              </div>
            </div>
            <div class="flex-grow-1 ms-3">
              <p class="text-muted mb-1">{{ $t('total_reward') }}</p>
              <h4 class="mb-0 text-primary">{{ formatCurrency(franchiserReferralData.reward_amount) }}</h4>
            </div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="d-flex align-items-center mb-3">
            <div class="flex-shrink-0">
              <div class="avatar-sm">
                <div class="avatar-title bg-soft-success text-success rounded">
                  <i class="ri-check-double-line fs-20"></i>
                </div>
              </div>
            </div>
            <div class="flex-grow-1 ms-3">
              <p class="text-muted mb-1">{{ $t('eligible_drivers') }}</p>
              <h4 class="mb-0 text-success">{{ franchiserReferralData.eligible_drivers_count }}</h4>
              <small class="text-muted">{{ formatCurrency(franchiserReferralData.reward_per_driver) }} {{ $t('per_eligible_driver') }}</small>
            </div>
          </div>
        </div>
        <div class="col-md-4">
          <div class="d-flex align-items-center mb-3">
            <div class="flex-shrink-0">
              <div class="avatar-sm">
                <div class="avatar-title bg-soft-info text-info rounded">
                  <i class="ri-group-line fs-20"></i>
                </div>
              </div>
            </div>
            <div class="flex-grow-1 ms-3">
              <p class="text-muted mb-1">{{ $t('total_drivers') }}</p>
              <h4 class="mb-0">{{ franchiserReferralData.total_drivers }}</h4>
            </div>
          </div>
        </div>
      </div>

      <!-- Progress Section -->
      <div v-if="franchiserReferralData.referral_type === 'conditional'" class="mb-4">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <span class="text-muted">{{ $t('progress_to_reward') }}</span>
          <span class="fw-semibold">{{ franchiserReferralData.progress_percentage }}%</span>
        </div>
        <BProgress
          :value="franchiserReferralData.progress_percentage"
          :variant="getProgressVariant(franchiserReferralData.progress_percentage)"
          height="10px"
          class="mb-2"
        />
        <small class="text-muted">{{ getConditionText() }}</small>
      </div>

      <!-- Stats Cards -->
      <div class="row g-3 mb-3">
        <div class="col-6">
          <div class="border rounded p-3 text-center">
            <h5 class="mb-1">{{ franchiserReferralData.completed_rides }}</h5>
            <p class="text-muted mb-0 fs-12">{{ $t('completed_rides') }}</p>
          </div>
        </div>
        <div class="col-6">
          <div class="border rounded p-3 text-center">
            <h5 class="mb-1">{{ formatCurrency(franchiserReferralData.total_earnings) }}</h5>
            <p class="text-muted mb-0 fs-12">{{ $t('total_earnings') }}</p>
          </div>
        </div>
      </div>

      <!-- View Drivers Button -->
      <div class="text-center">
        <button
          @click="toggleDrivers"
          class="btn btn-sm btn-soft-primary"
        >
          <i :class="showDrivers ? 'ri-arrow-up-s-line' : 'ri-arrow-down-s-line'"></i>
          {{ showDrivers ? $t('hide_drivers') : $t('view_drivers') }} ({{ franchiserReferralData.drivers.length }})
        </button>
      </div>

      <!-- Drivers List -->
      <div v-show="showDrivers" class="mt-3">
        <div class="table-responsive">
          <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
              <tr>
                <th>{{ $t('driver_name') }}</th>
                <th>{{ $t('rides') }}</th>
                <th>{{ $t('earnings') }}</th>
                <th>{{ $t('status') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="driver in franchiserReferralData.drivers" :key="driver.id">
                <td>
                  <div class="d-flex align-items-center">
                    <div class="avatar-xs me-2">
                      <div :class="driver.is_eligible ? 'avatar-title bg-soft-success text-success rounded-circle fs-10' : 'avatar-title bg-soft-warning text-warning rounded-circle fs-10'">
                        {{ driver.name ? driver.name.charAt(0).toUpperCase() : 'D' }}
                      </div>
                    </div>
                    <div>
                      <p class="mb-0 fw-medium">{{ driver.name }}</p>
                      <small class="text-muted">{{ driver.mobile }}</small>
                    </div>
                  </div>
                </td>
                <td>
                  <BBadge variant="info" class="fs-11">{{ driver.completed_rides }} / {{ driver.required_rides }}</BBadge>
                </td>
                <td>{{ formatCurrency(driver.total_earnings) }}</td>
                <td>
                  <BBadge :variant="driver.is_eligible ? 'success' : 'warning'" class="fs-11">
                    {{ driver.is_eligible ? '✓ ' + $t('eligible') : '⏳ ' + $t('pending') }}
                  </BBadge>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Empty State for No Drivers -->
      <div v-if="franchiserReferralData.drivers.length === 0 && showDrivers" class="text-center py-4">
        <i class="ri-user-add-line display-4 text-muted"></i>
        <p class="text-muted mt-2">{{ $t('no_drivers_linked_yet') }}</p>
      </div>
    </BCardBody>
  </BCard>
</template>

<style scoped>
.franchiser-referral-widget {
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

.btn-soft-primary {
  color: #405189;
  background-color: rgba(64, 81, 137, 0.1);
  border: none;
}

.btn-soft-primary:hover {
  background-color: rgba(64, 81, 137, 0.2);
  color: #405189;
}

.table-responsive {
  max-height: 400px;
  overflow-y: auto;
}
</style>
