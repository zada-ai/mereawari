<template>
  <div>
    <div
      v-if="earnings?.notice"
      class="alert py-2 small"
      :class="earnings.source === 'eta_estimate' ? 'alert-warning' : 'alert-info'"
    >
      {{ earnings.notice }}
    </div>

    <div v-if="earnings?.food_order_url" class="alert alert-light border py-2 small mb-3">
      This is a food delivery trip.
      <a :href="earnings.food_order_url" target="_blank" rel="noopener">Open food order detail</a>
      for store / delivery-fee splitups.
    </div>

    <div v-if="!earnings || earnings.source === 'none'" class="text-muted">
      {{ earnings?.notice || 'No earnings breakdown yet.' }}
    </div>

    <template v-else>
      <!-- Driver -->
      <div class="card border mb-3">
        <div class="card-header"><strong>How driver earnings are calculated</strong></div>
        <div v-if="!driver" class="card-body text-muted">No driver earnings yet.</div>
        <div v-else class="card-body">
          <p class="text-muted small mb-3">
            Driver pay starts from the <strong>ride fare subtotal</strong>
            (base, distance, time, waiting, etc.), then admin commission from driver is deducted.
          </p>

          <div class="earn-step mb-3">
            <div class="d-flex align-items-start gap-2">
              <span class="earn-step__num">1</span>
              <div class="flex-grow-1">
                <div class="fw-semibold">Ride fare subtotal</div>
                <div class="text-muted small mb-2">{{ driver.steps?.subtotal }}</div>
                <div class="row g-2 small mb-2">
                  <div v-for="row in componentRows" :key="row.key" class="col-6 col-md-4">
                    <div class="earn-box">
                      <div class="text-muted">{{ row.label }}</div>
                      <div class="fw-semibold" :class="row.negative ? 'text-danger' : ''">
                        {{ row.negative ? '−' : '' }}{{ money(row.value) }}
                      </div>
                    </div>
                  </div>
                </div>
                <div class="d-flex justify-content-between align-items-baseline">
                  <span class="text-muted small">Subtotal</span>
                  <span class="fs-5 fw-semibold">{{ money(driver.ride_subtotal) }}</span>
                </div>
              </div>
            </div>
          </div>

          <div class="earn-step mb-3">
            <div class="d-flex align-items-start gap-2">
              <span class="earn-step__num">2</span>
              <div class="flex-grow-1">
                <div class="fw-semibold">
                  Deduct admin commission from driver
                  <span
                    v-if="driver.subscription_commission_waived"
                    class="badge bg-success-subtle text-success ms-1"
                  >waived</span>
                </div>
                <div class="text-muted small mb-2">{{ driver.steps?.commission }}</div>
                <div class="d-flex flex-wrap gap-3 small">
                  <div>
                    <span class="text-muted">Driver gross</span>
                    <div>{{ money(driver.gross_driver_share) }}</div>
                  </div>
                  <div class="text-muted align-self-end">−</div>
                  <div>
                    <span class="text-muted">Admin from driver</span>
                    <div class="text-danger">{{ money(driver.admin_commission_from_driver) }}</div>
                  </div>
                  <div class="text-muted align-self-end">=</div>
                  <div>
                    <span class="text-muted">Net ride earnings</span>
                    <div class="fw-semibold">{{ money(driver.net_driver_earnings) }}</div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <div class="earn-step">
            <div class="d-flex align-items-start gap-2">
              <span class="earn-step__num">3</span>
              <div class="flex-grow-1">
                <div class="fw-semibold">Add tips (if any)</div>
                <div class="text-muted small mb-2">{{ driver.steps?.total }}</div>
                <div class="d-flex flex-wrap gap-3 small">
                  <div>
                    <span class="text-muted">Net earnings</span>
                    <div>{{ money(driver.net_driver_earnings) }}</div>
                  </div>
                  <div class="text-muted align-self-end">+</div>
                  <div>
                    <span class="text-muted">Tips</span>
                    <div>{{ money(driver.driver_tips) }}</div>
                  </div>
                  <div class="text-muted align-self-end">=</div>
                  <div>
                    <span class="text-muted">Driver receives</span>
                    <div class="fs-5 fw-semibold text-success">{{ money(driver.driver_total_with_tips) }}</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Admin -->
      <div class="card border mb-3">
        <div class="card-header"><strong>How admin / platform earnings are calculated</strong></div>
        <div v-if="!admin" class="card-body text-muted">No admin earnings yet.</div>
        <div v-else class="card-body">
          <p class="text-muted small mb-3">
            Platform income on this ride comes from customer commission and commission taken from the driver.
          </p>

          <div class="earn-step mb-3">
            <div class="d-flex align-items-start gap-2">
              <span class="earn-step__num">1</span>
              <div class="flex-grow-1">
                <div class="fw-semibold">Commission from customer</div>
                <div class="text-muted small mb-2">{{ admin.steps?.customer }}</div>
                <div class="d-flex justify-content-between">
                  <span class="text-muted small">{{ admin.from_customer_label }}</span>
                  <span class="fw-semibold">{{ money(admin.from_customer) }}</span>
                </div>
              </div>
            </div>
          </div>

          <div class="earn-step mb-3">
            <div class="d-flex align-items-start gap-2">
              <span class="earn-step__num">2</span>
              <div class="flex-grow-1">
                <div class="fw-semibold">Commission from driver’s share</div>
                <div class="text-muted small mb-2">{{ admin.steps?.driver }}</div>
                <div class="d-flex justify-content-between">
                  <span class="text-muted small">{{ admin.from_driver_label }}</span>
                  <span class="fw-semibold">{{ money(admin.from_driver) }}</span>
                </div>
              </div>
            </div>
          </div>

          <div class="earn-step mb-3">
            <div class="d-flex align-items-start gap-2">
              <span class="earn-step__num">3</span>
              <div class="flex-grow-1">
                <div class="fw-semibold">Platform total for this ride</div>
                <div class="text-muted small mb-2">{{ admin.steps?.total }}</div>
                <div class="row g-2 mb-2">
                  <div class="col-sm-6">
                    <div class="earn-box">
                      <div class="small text-muted">From customer</div>
                      <div class="fw-semibold">{{ money(admin.from_customer) }}</div>
                    </div>
                  </div>
                  <div class="col-sm-6">
                    <div class="earn-box">
                      <div class="small text-muted">From driver</div>
                      <div class="fw-semibold">{{ money(admin.from_driver) }}</div>
                    </div>
                  </div>
                </div>
                <div class="d-flex justify-content-between align-items-baseline">
                  <span class="text-muted small">Admin / platform earns</span>
                  <span class="fs-5 fw-semibold text-success">{{ money(admin.total_earnings) }}</span>
                </div>
              </div>
            </div>
          </div>

          <div
            v-if="Number(admin.service_tax || 0) > 0"
            class="alert alert-light border small mb-0"
          >
            <div class="fw-semibold mb-1">Not platform profit — service tax / GST collected</div>
            <div class="d-flex justify-content-between">
              <span class="text-muted">
                Passed through / remitted as tax
                <span v-if="admin.service_tax_percentage">
                  ({{ admin.service_tax_percentage }}%)
                </span>
              </span>
              <span>{{ money(admin.service_tax) }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Partners -->
      <div v-if="partners.length" class="card border mb-0">
        <div class="card-header"><strong>Partner commissions</strong></div>
        <div class="card-body p-0">
          <table class="table table-sm mb-0 align-middle">
            <thead>
              <tr>
                <th>Partner</th>
                <th class="text-end">Amount</th>
                <th>Why</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(p, idx) in partners" :key="idx">
                <td>{{ p.name }}</td>
                <td class="text-end">{{ money(p.value) }}</td>
                <td class="small text-muted">{{ p.why }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </div>
</template>

<script>
export default {
  name: 'RideEarningsSplit',
  props: {
    earnings: { type: Object, default: null },
  },
  computed: {
    symbol() {
      return this.earnings?.currency_symbol || '₹';
    },
    driver() {
      return this.earnings?.driver || null;
    },
    admin() {
      return this.earnings?.admin || null;
    },
    partners() {
      return this.earnings?.partners || [];
    },
    componentRows() {
      const c = this.driver?.components || {};
      const rows = [
        { key: 'base_price', label: 'Base', value: c.base_price },
        { key: 'distance_price', label: 'Distance', value: c.distance_price },
        { key: 'time_price', label: 'Time', value: c.time_price },
        { key: 'waiting_charge', label: 'Waiting', value: c.waiting_charge },
        { key: 'airport_surge_fee', label: 'Airport', value: c.airport_surge_fee },
        { key: 'preference_price_total', label: 'Preferences', value: c.preference_price_total },
        { key: 'additional_charges_amount', label: 'Extras', value: c.additional_charges_amount },
        { key: 'promo_discount', label: 'Promo', value: c.promo_discount, negative: true },
      ];
      return rows.filter((r) => Number(r.value || 0) !== 0);
    },
  },
  methods: {
    money(value) {
      const n = Number(value || 0);
      return `${this.symbol}${n.toFixed(2)}`;
    },
  },
};
</script>

<style scoped>
.earn-step__num {
  flex-shrink: 0;
  width: 1.5rem;
  height: 1.5rem;
  border-radius: 50%;
  background: #eef2f7;
  color: #495057;
  font-size: 0.75rem;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  margin-top: 0.1rem;
}
.earn-box {
  background: #f8f9fa;
  border: 1px solid #e9ecef;
  border-radius: 0.5rem;
  padding: 0.6rem 0.75rem;
}
</style>
