<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import { ref } from "vue";
import { useI18n } from 'vue-i18n';
import { BCard, BCardBody, BCardHeader, BTable, BBadge, BCollapse } from 'bootstrap-vue-next';

export default {
  components: {
    Layout,
    PageHeader,
    Head,
    BCard,
    BCardBody,
    BCardHeader,
    BTable,
    BBadge,
    BCollapse,
  },
  props: {
    franchisers: Array,
    app_for: String,
    currency_code: String,
    currency_symbol: String,
  },
  setup(props) {
    const { t } = useI18n();
    const expandedRows = ref({});

    const toggleRow = (franchiserId) => {
      expandedRows.value[franchiserId] = !expandedRows.value[franchiserId];
    };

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

    const franchiserFields = [
      { key: 'expand', label: '', sortable: false },
      { key: 'name', label: 'Franchiser Name', sortable: true },
      { key: 'mobile', label: 'Mobile', sortable: true },
      { key: 'total_drivers', label: 'Total Drivers', sortable: true },
      { key: 'completed_rides', label: 'Completed Rides', sortable: true },
      { key: 'total_earnings', label: 'Total Earnings', sortable: true },
      { key: 'reward_amount', label: 'Reward Amount', sortable: true },
      { key: 'status', label: 'Status', sortable: true },
    ];

    const driverFields = [
      { key: 'name', label: 'Driver Name' },
      { key: 'mobile', label: 'Mobile' },
      { key: 'completed_rides', label: 'Completed Rides' },
      { key: 'total_earnings', label: 'Total Earnings' },
    ];

    return {
      t,
      expandedRows,
      toggleRow,
      formatCurrency,
      franchiserFields,
      driverFields,
    };
  },
};
</script>

<template>
  <Layout>
    <Head title="Franchiser Referral Tracking" />
    <PageHeader :title="$t('franchiser_referral_tracking')" :pageTitle="$t('franchiser_referral_tracking')" />
    <BRow>
      <BCol lg="12">
        <BCard no-body>
          <BCardHeader>
            <h5 class="card-title mb-0">{{ $t('franchiser_performance_and_rewards') }}</h5>
          </BCardHeader>
          <BCardBody>
            <div v-if="!franchisers || franchisers.length === 0" class="alert alert-info">
              {{ $t('no_franchisers_found') }}
            </div>
            <div v-else class="table-responsive">
              <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                  <tr>
                    <th style="width: 50px;"></th>
                    <th>{{ $t('franchiser_name') }}</th>
                    <th>{{ $t('mobile') }}</th>
                    <th>{{ $t('total_drivers') }}</th>
                    <th>{{ $t('eligible_drivers') }}</th>
                    <th>{{ $t('completed_rides') }}</th>
                    <th>{{ $t('reward_amount') }}</th>
                    <th>{{ $t('status') }}</th>
                  </tr>
                </thead>
                <tbody>
                  <template v-for="franchiser in franchisers" :key="franchiser.id">
                    <!-- Main Franchiser Row -->
                    <tr>
                      <td>
                        <button
                          @click="toggleRow(franchiser.id)"
                          class="btn btn-sm btn-ghost-secondary"
                          :aria-expanded="expandedRows[franchiser.id]"
                        >
                          <i :class="expandedRows[franchiser.id] ? 'ri-arrow-down-s-line' : 'ri-arrow-right-s-line'"></i>
                        </button>
                      </td>
                      <td>
                        <div class="d-flex align-items-center">
                          <div class="avatar-xs me-2">
                            <div class="avatar-title bg-soft-primary text-primary rounded-circle">
                              {{ franchiser.name ? franchiser.name.charAt(0).toUpperCase() : 'F' }}
                            </div>
                          </div>
                          <strong>{{ franchiser.name || 'N/A' }}</strong>
                        </div>
                      </td>
                      <td>{{ franchiser.mobile || 'N/A' }}</td>
                      <td>
                        <BBadge variant="primary">{{ franchiser.total_drivers }}</BBadge>
                      </td>
                      <td>
                        <BBadge variant="success">{{ franchiser.eligible_drivers_count }}</BBadge>
                        <br><small class="text-muted">{{ formatCurrency(franchiser.reward_per_driver) }} per eligible driver</small>
                      </td>
                      <td>
                        <BBadge variant="info">{{ franchiser.completed_rides }}</BBadge>
                      </td>
                      <td>
                        <strong class="text-success">{{ formatCurrency(franchiser.reward_amount) }}</strong>
                      </td>
                      <td>
                        <BBadge :variant="franchiser.is_eligible ? 'success' : 'warning'">
                          {{ franchiser.is_eligible ? $t('eligible') : $t('not_eligible') }}
                        </BBadge>
                      </td>
                    </tr>

                    <!-- Expanded Driver Details Row -->
                    <tr v-show="expandedRows[franchiser.id]">
                      <td colspan="7" class="p-0">
                        <div class="bg-light p-3">
                          <h6 class="mb-3">{{ $t('drivers_under_this_franchiser') }}</h6>
                          <div v-if="!franchiser.drivers || franchiser.drivers.length === 0" class="alert alert-sm alert-warning">
                            {{ $t('no_drivers_found_for_this_franchiser') }}
                          </div>
                          <table v-else class="table table-sm table-bordered mb-0">
                            <thead class="table-secondary">
                              <tr>
                                <th>{{ $t('driver_name') }}</th>
                                <th>{{ $t('mobile') }}</th>
                                <th>{{ $t('completed_rides') }}</th>
                                <th>{{ $t('status') }}</th>
                              </tr>
                            </thead>
                            <tbody>
                              <tr v-for="driver in franchiser.drivers" :key="driver.id">
                                <td>
                                  <i v-if="driver.is_eligible" class="ri-checkbox-circle-fill text-success me-1"></i>
                                  <i v-else class="ri-time-line text-warning me-1"></i>
                                  {{ driver.name }}
                                </td>
                                <td>{{ driver.mobile }}</td>
                                <td>
                                  {{ driver.completed_rides }} / {{ driver.required_rides }}
                                </td>
                                <td>
                                  <BBadge :variant="driver.is_eligible ? 'success' : 'warning'" class="fs-11">
                                    {{ driver.is_eligible ? $t('eligible') : $t('pending') }}
                                  </BBadge>
                                </td>
                              </tr>
                            </tbody>
                          </table>
                        </div>
                      </td>
                    </tr>
                  </template>
                </tbody>
              </table>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>

    <!-- Summary Cards -->
    <BRow class="mt-4">
      <BCol lg="3" md="6">
        <BCard no-body class="card-animate">
          <BCardBody>
            <div class="d-flex align-items-center">
              <div class="flex-grow-1">
                <p class="text-uppercase fw-medium text-muted mb-0">{{ $t('total_franchisers') }}</p>
              </div>
            </div>
            <div class="d-flex align-items-end justify-content-between mt-4">
              <div>
                <h4 class="fs-22 fw-semibold ff-secondary mb-0">{{ franchisers ? franchisers.length : 0 }}</h4>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-soft-primary rounded fs-3">
                  <i class="ri-group-line text-primary"></i>
                </span>
              </div>
            </div>
          </BCardBody>
        </BCard>
      </BCol>

      <BCol lg="3" md="6">
        <BCard no-body class="card-animate">
          <BCardBody>
            <div class="d-flex align-items-center">
              <div class="flex-grow-1">
                <p class="text-uppercase fw-medium text-muted mb-0">{{ $t('total_drivers') }}</p>
              </div>
            </div>
            <div class="d-flex align-items-end justify-content-between mt-4">
              <div>
                <h4 class="fs-22 fw-semibold ff-secondary mb-0">
                  {{ franchisers ? franchisers.reduce((sum, f) => sum + f.total_drivers, 0) : 0 }}
                </h4>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-soft-info rounded fs-3">
                  <i class="ri-car-line text-info"></i>
                </span>
              </div>
            </div>
          </BCardBody>
        </BCard>
      </BCol>

      <BCol lg="3" md="6">
        <BCard no-body class="card-animate">
          <BCardBody>
            <div class="d-flex align-items-center">
              <div class="flex-grow-1">
                <p class="text-uppercase fw-medium text-muted mb-0">{{ $t('eligible_franchisers') }}</p>
              </div>
            </div>
            <div class="d-flex align-items-end justify-content-between mt-4">
              <div>
                <h4 class="fs-22 fw-semibold ff-secondary mb-0">
                  {{ franchisers ? franchisers.filter(f => f.is_eligible).length : 0 }}
                </h4>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-soft-success rounded fs-3">
                  <i class="ri-checkbox-circle-line text-success"></i>
                </span>
              </div>
            </div>
          </BCardBody>
        </BCard>
      </BCol>

      <BCol lg="3" md="6">
        <BCard no-body class="card-animate">
          <BCardBody>
            <div class="d-flex align-items-center">
              <div class="flex-grow-1">
                <p class="text-uppercase fw-medium text-muted mb-0">{{ $t('total_rewards') }}</p>
              </div>
            </div>
            <div class="d-flex align-items-end justify-content-between mt-4">
              <div>
                <h4 class="fs-22 fw-semibold ff-secondary mb-0">
                  {{ formatCurrency(franchisers ? franchisers.reduce((sum, f) => sum + f.reward_amount, 0) : 0) }}
                </h4>
              </div>
              <div class="avatar-sm flex-shrink-0">
                <span class="avatar-title bg-soft-warning rounded fs-3">
                  <i class="ri-money-dollar-circle-line text-warning"></i>
                </span>
              </div>
            </div>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>

<style scoped>
.card-animate {
  transition: all 0.3s ease;
}
.card-animate:hover {
  transform: translateY(-5px);
  box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
}

.table-responsive {
  overflow-x: auto;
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

.btn-ghost-secondary {
  color: #6c757d;
  background-color: transparent;
  border: none;
}

.btn-ghost-secondary:hover {
  background-color: rgba(108, 117, 125, 0.1);
}
</style>
