<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { computed, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    order: { type: Object, required: true },
    trip: { type: Object, default: null },
    timeline: { type: Array, default: () => [] },
    earnings: { type: Object, default: null },
    applied_settings: { type: Object, default: null },
    actions: { type: Object, default: () => ({}) },
    app_for: String,
  },
  setup(props) {
    const busy = ref(false);
    const driverSearch = ref('');
    const driverOptions = ref([]);
    const selectedDriverId = ref('');
    const showAssignModal = ref(false);

    const currency = computed(
      () => props.earnings?.currency_symbol || props.trip?.currency_symbol || '₹',
    );

    const driverEarn = computed(() => props.earnings?.driver || null);
    const storeEarn = computed(() => props.earnings?.store || null);
    const adminEarn = computed(() => props.earnings?.admin || null);

    const money = (value) => {
      const n = Number(value || 0);
      return `${currency.value}${n.toFixed(2)}`;
    };

    const discountTotal = computed(() => {
      const o = props.order || {};
      return (
        Number(o.discount || 0) +
        Number(o.promo_discount_amount || 0) +
        Number(o.offer_discount_amount || 0)
      );
    });

    const customerLabel = computed(
      () =>
        props.order?.customer_name ||
        props.order?.user?.name ||
        props.order?.user?.mobile ||
        'Customer',
    );

    const timelineTone = (label) => {
      const e = String(label || '').toLowerCase();
      if (e.includes('cancel')) return 'bg-danger';
      if (e.includes('deliver') || e.includes('complete')) return 'bg-success';
      if (e.includes('accept') || e.includes('start') || e.includes('arriv')) return 'bg-primary';
      return 'bg-secondary';
    };

    const guardDemo = () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return true;
      }
      return false;
    };

    const reload = () => {
      router.reload({ only: ['order', 'trip', 'timeline', 'earnings', 'applied_settings', 'actions'] });
    };

    const runKitchenAction = async (action, title) => {
      if (guardDemo()) return;
      const result = await Swal.fire({
        title,
        input: 'text',
        inputLabel: 'Audit note (optional)',
        showCancelButton: true,
        confirmButtonText: 'Confirm',
      });
      if (!result.isConfirmed) return;

      busy.value = true;
      try {
        const response = await axios.post(
          `/food-delivery/admin/orders/${props.order.id}/${action}`,
          { note: result.value?.trim() || null },
        );
        Swal.fire('Success', response.data?.successMessage || 'Updated.', 'success');
        reload();
      } catch (error) {
        Swal.fire(
          'Error',
          error.response?.data?.message ||
            error.response?.data?.alertMessage ||
            'Unable to update order.',
          'error',
        );
      } finally {
        busy.value = false;
      }
    };

    const cancelOrder = async () => {
      if (guardDemo()) return;
      const result = await Swal.fire({
        title: 'Cancel this order?',
        input: 'text',
        inputLabel: 'Reason (optional)',
        showCancelButton: true,
        confirmButtonText: 'Cancel order',
        confirmButtonColor: '#f46a6a',
      });
      if (!result.isConfirmed) return;

      busy.value = true;
      try {
        const response = await axios.post(
          `/food-delivery/admin/orders/${props.order.id}/cancel`,
          { reason: result.value?.trim() || null },
        );
        Swal.fire('Success', response.data?.successMessage || 'Cancelled.', 'success');
        reload();
      } catch (error) {
        Swal.fire(
          'Error',
          error.response?.data?.message ||
            error.response?.data?.alertMessage ||
            'Unable to cancel.',
          'error',
        );
      } finally {
        busy.value = false;
      }
    };

    const searchDrivers = async () => {
      try {
        const response = await axios.get('/food-delivery/admin/orders/eligible-drivers', {
          params: {
            search: driverSearch.value,
            order_id: props.order.id,
          },
        });
        driverOptions.value = response.data?.drivers || [];
      } catch (_) {
        driverOptions.value = [];
      }
    };

    const openAssignModal = async () => {
      if (guardDemo()) return;
      showAssignModal.value = true;
      selectedDriverId.value = '';
      driverSearch.value = '';
      await searchDrivers();
    };

    const assignDriver = async () => {
      if (!selectedDriverId.value) {
        Swal.fire('Error', 'Select a driver.', 'error');
        return;
      }
      busy.value = true;
      try {
        await axios.post(`/food-delivery/admin/orders/${props.order.id}/assign-driver`, {
          driver_id: selectedDriverId.value,
        });
        showAssignModal.value = false;
        Swal.fire('Success', 'Driver assigned.', 'success');
        reload();
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to assign.', 'error');
      } finally {
        busy.value = false;
      }
    };

    const unassignDriver = async () => {
      if (guardDemo()) return;
      const result = await Swal.fire({
        title: 'Unassign current driver?',
        showCancelButton: true,
        confirmButtonText: 'Unassign',
      });
      if (!result.isConfirmed) return;
      busy.value = true;
      try {
        await axios.post(`/food-delivery/admin/orders/${props.order.id}/unassign-driver`);
        Swal.fire('Success', 'Driver unassigned.', 'success');
        reload();
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to unassign.', 'error');
      } finally {
        busy.value = false;
      }
    };

    const redispatch = async () => {
      if (guardDemo()) return;
      const result = await Swal.fire({
        title: 'Redispatch this order?',
        text: 'Restarts driver search for this order.',
        showCancelButton: true,
        confirmButtonText: 'Redispatch',
      });
      if (!result.isConfirmed) return;
      busy.value = true;
      try {
        await axios.post(`/food-delivery/admin/orders/${props.order.id}/redispatch`);
        Swal.fire('Success', 'Driver search restarted.', 'success');
        reload();
      } catch (error) {
        Swal.fire('Error', error.response?.data?.message || 'Unable to redispatch.', 'error');
      } finally {
        busy.value = false;
      }
    };

    return {
      busy,
      money,
      currency,
      driverEarn,
      storeEarn,
      adminEarn,
      discountTotal,
      customerLabel,
      timelineTone,
      runKitchenAction,
      cancelOrder,
      driverSearch,
      driverOptions,
      selectedDriverId,
      showAssignModal,
      searchDrivers,
      openAssignModal,
      assignDriver,
      unassignDriver,
      redispatch,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="`Order ${order.order_no}`" />
    <PageHeader
      :title="`Order ${order.order_no}`"
      pageTitle="Food Delivery"
      pageLink="/food-delivery/admin/orders"
    />

    <div class="d-flex flex-wrap gap-2 mb-3">
      <Link href="/food-delivery/admin/orders" class="btn btn-sm btn-light">Back to list</Link>
      <button
        v-if="actions.can_accept"
        class="btn btn-sm btn-outline-success"
        :disabled="busy"
        @click="runKitchenAction('accept', 'Accept order on behalf of store?')"
      >
        Accept
      </button>
      <button
        v-if="actions.can_mark_preparing"
        class="btn btn-sm btn-outline-info"
        :disabled="busy"
        @click="runKitchenAction('mark-preparing', 'Mark preparing?')"
      >
        Preparing
      </button>
      <button
        v-if="actions.can_mark_ready"
        class="btn btn-sm btn-outline-primary"
        :disabled="busy"
        @click="runKitchenAction('mark-ready', 'Mark ready for pickup?')"
      >
        Ready
      </button>
      <button
        v-if="actions.can_assign_driver"
        class="btn btn-sm btn-outline-primary"
        :disabled="busy"
        @click="openAssignModal"
      >
        {{ trip?.driver ? 'Reassign' : 'Assign' }}
      </button>
      <button
        v-if="actions.can_unassign_driver"
        class="btn btn-sm btn-outline-warning"
        :disabled="busy"
        @click="unassignDriver"
      >
        Unassign
      </button>
      <button
        v-if="actions.can_redispatch"
        class="btn btn-sm btn-outline-secondary"
        :disabled="busy"
        @click="redispatch"
      >
        Redispatch
      </button>
      <button
        v-if="actions.can_cancel"
        class="btn btn-sm btn-outline-danger"
        :disabled="busy"
        @click="cancelOrder"
      >
        Cancel
      </button>
      <a
        v-if="actions.can_download_customer_invoice && actions.customer_invoice_url"
        :href="actions.customer_invoice_url"
        class="btn btn-sm btn-outline-success"
        target="_blank"
      >
        Invoice
      </a>
      <a
        v-if="actions.can_download_driver_invoice && actions.driver_invoice_url"
        :href="actions.driver_invoice_url"
        class="btn btn-sm btn-outline-success"
        target="_blank"
      >
        Driver invoice
      </a>
    </div>

    <div class="row g-3">
      <div class="col-lg-8">
        <div class="card mb-3">
          <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between gap-2">
              <div>
                <h5 class="mb-1">{{ order.order_no }}</h5>
                <div class="text-muted small">{{ order.created_at || '—' }}</div>
                <div v-if="trip?.timezone || applied_settings?.timezone" class="text-muted small">
                  Timezone: {{ trip?.timezone || applied_settings?.timezone }}
                </div>
              </div>
              <div class="text-end">
                <span class="badge bg-secondary-subtle text-secondary">{{ order.status_label }}</span>
                <div class="text-muted small mt-1 text-capitalize">
                  {{ String(order.order_channel || '').replaceAll('_', ' ') }}
                  ·
                  {{ String(order.order_type || '').replaceAll('_', ' ') }}
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header"><strong>Items</strong></div>
          <div class="card-body p-0">
            <div class="table-responsive">
              <table class="table mb-0 align-middle">
                <thead>
                  <tr>
                    <th>Item</th>
                    <th class="text-end">Qty</th>
                    <th class="text-end">Amount</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="item in order.items || []" :key="item.id">
                    <td>
                      <div>{{ item.name }}</div>
                      <small v-if="item.notes" class="text-muted">{{ item.notes }}</small>
                    </td>
                    <td class="text-end">{{ item.quantity }}</td>
                    <td class="text-end">{{ money(item.line_total) }}</td>
                  </tr>
                  <tr v-if="!(order.items || []).length">
                    <td colspan="3" class="text-center text-muted py-3">No items</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header"><strong>Bill</strong></div>
          <div class="card-body">
            <div class="d-flex justify-content-between py-1"><span>Subtotal</span><span>{{ money(order.base_price) }}</span></div>
            <div class="d-flex justify-content-between py-1"><span>Delivery fee</span><span>{{ money(order.delivery_fee) }}</span></div>
            <div v-if="discountTotal > 0" class="d-flex justify-content-between py-1"><span>Discount</span><span>-{{ money(discountTotal) }}</span></div>
            <div v-if="Number(order.service_tax) > 0" class="d-flex justify-content-between py-1"><span>Tax</span><span>{{ money(order.service_tax) }}</span></div>
            <div v-if="Number(order.convenience_fee) > 0" class="d-flex justify-content-between py-1"><span>Convenience</span><span>{{ money(order.convenience_fee) }}</span></div>
            <hr />
            <div class="d-flex justify-content-between fw-semibold"><span>Total</span><span>{{ money(order.total_price) }}</span></div>
            <div class="d-flex justify-content-between py-1 text-muted"><span>Store net</span><span>{{ money(order.store_net_amount || order.store_price) }}</span></div>
            <div class="d-flex justify-content-between py-1 text-muted"><span>Admin commission (store)</span><span>{{ money(order.admin_commission_amount) }}</span></div>
            <div class="mt-2 small text-muted text-uppercase">
              {{ order.payment_method || '—' }} · {{ order.is_paid ? 'Paid' : 'Unpaid' }}
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header">
            <strong>How driver earnings are calculated</strong>
          </div>
          <div v-if="!driverEarn" class="card-body text-muted">No driver earnings breakdown yet.</div>
          <div v-else class="card-body">
            <p class="text-muted small mb-3">
              Driver pay comes only from the <strong>delivery fee</strong> (not the food subtotal).
            </p>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">1</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Customer paid delivery fee</div>
                  <div class="d-flex justify-content-between align-items-baseline mt-1">
                    <span class="text-muted small">Starting amount</span>
                    <span class="fs-5 fw-semibold">{{ money(driverEarn.delivery_fee) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">2</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Split delivery fee between driver &amp; platform</div>
                  <div class="text-muted small mb-2">{{ driverEarn.steps?.split }}</div>
                  <div class="row g-2">
                    <div class="col-sm-6">
                      <div class="earn-box earn-box--driver">
                        <div class="small text-muted">Driver share ({{ driverEarn.driver_share_percent }}%)</div>
                        <div class="fw-semibold">{{ money(driverEarn.gross_driver_share) }}</div>
                      </div>
                    </div>
                    <div class="col-sm-6">
                      <div class="earn-box">
                        <div class="small text-muted">Platform share ({{ driverEarn.platform_share_percent }}%)</div>
                        <div class="fw-semibold">{{ money(driverEarn.platform_delivery_share) }}</div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">3</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">
                    Deduct admin commission from driver’s share
                    <span
                      v-if="driverEarn.subscription_commission_waived"
                      class="badge bg-success-subtle text-success ms-1"
                    >waived</span>
                  </div>
                  <div class="text-muted small mb-2">{{ driverEarn.steps?.commission }}</div>
                  <div class="d-flex flex-wrap gap-3 small">
                    <div>
                      <span class="text-muted">Driver share</span>
                      <div>{{ money(driverEarn.gross_driver_share) }}</div>
                    </div>
                    <div class="text-muted align-self-end">−</div>
                    <div>
                      <span class="text-muted">Admin commission</span>
                      <div class="text-danger">{{ money(driverEarn.admin_commission_from_driver) }}</div>
                    </div>
                    <div class="text-muted align-self-end">=</div>
                    <div>
                      <span class="text-muted">Net delivery earnings</span>
                      <div class="fw-semibold">{{ money(driverEarn.net_driver_earnings) }}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">4</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Add tips (if any)</div>
                  <div class="text-muted small mb-2">{{ driverEarn.steps?.total }}</div>
                  <div class="d-flex flex-wrap gap-3 small">
                    <div>
                      <span class="text-muted">Net earnings</span>
                      <div>{{ money(driverEarn.net_driver_earnings) }}</div>
                    </div>
                    <div class="text-muted align-self-end">+</div>
                    <div>
                      <span class="text-muted">Tips</span>
                      <div>{{ money(driverEarn.driver_tips) }}</div>
                    </div>
                    <div class="text-muted align-self-end">=</div>
                    <div>
                      <span class="text-muted">Driver receives</span>
                      <div class="fs-5 fw-semibold text-success">{{ money(driverEarn.driver_total_with_tips) }}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header">
            <strong>How store earnings are calculated</strong>
          </div>
          <div v-if="!storeEarn" class="card-body text-muted">No store earnings breakdown yet.</div>
          <div v-else class="card-body">
            <p class="text-muted small mb-3">
              Store pay comes from the <strong>food subtotal</strong> only — not delivery fee, tax, or tips.
            </p>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">1</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Food items subtotal</div>
                  <div class="d-flex justify-content-between align-items-baseline mt-1">
                    <span class="text-muted small">{{ storeEarn.steps?.start }}</span>
                    <span class="fs-5 fw-semibold">{{ money(storeEarn.food_subtotal) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">2</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Deduct platform commission on food</div>
                  <div class="text-muted small mb-1">{{ storeEarn.steps?.commission }}</div>
                  <div class="text-muted small mb-2">
                    Source: {{ storeEarn.commission_source }} · {{ storeEarn.commission_label }}
                  </div>
                  <div class="d-flex flex-wrap gap-3 small">
                    <div>
                      <span class="text-muted">Food subtotal</span>
                      <div>{{ money(storeEarn.food_subtotal) }}</div>
                    </div>
                    <div class="text-muted align-self-end">−</div>
                    <div>
                      <span class="text-muted">Platform commission</span>
                      <div class="text-danger">{{ money(storeEarn.admin_commission) }}</div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">3</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Deduct discounts (promo / offer)</div>
                  <div class="text-muted small mb-2">{{ storeEarn.steps?.discounts }}</div>
                  <div class="row g-2">
                    <div class="col-sm-6">
                      <div class="earn-box">
                        <div class="small text-muted">Promo discount</div>
                        <div class="fw-semibold text-danger">−{{ money(storeEarn.promo_discount) }}</div>
                      </div>
                    </div>
                    <div class="col-sm-6">
                      <div class="earn-box">
                        <div class="small text-muted">Offer discount</div>
                        <div class="fw-semibold text-danger">−{{ money(storeEarn.offer_discount) }}</div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">4</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Store receives</div>
                  <div class="text-muted small mb-2">{{ storeEarn.steps?.net }}</div>
                  <div class="d-flex justify-content-between align-items-baseline">
                    <span class="text-muted small">Payout for this order</span>
                    <span class="fs-5 fw-semibold text-success">{{ money(storeEarn.store_net) }}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header">
            <strong>How admin / platform earnings are calculated</strong>
          </div>
          <div v-if="!adminEarn" class="card-body text-muted">No admin earnings breakdown yet.</div>
          <div v-else class="card-body">
            <p class="text-muted small mb-3">
              Platform income on this order comes from several buckets — added together below.
            </p>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">1</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Commission from store (on food)</div>
                  <div class="text-muted small mb-2">{{ adminEarn.steps?.store }}</div>
                  <div class="d-flex justify-content-between">
                    <span class="text-muted small">From food subtotal</span>
                    <span class="fw-semibold">{{ money(adminEarn.from_store) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">2</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Platform share of delivery fee</div>
                  <div class="text-muted small mb-2">{{ adminEarn.steps?.delivery }}</div>
                  <div class="d-flex justify-content-between">
                    <span class="text-muted small">From delivery fee split</span>
                    <span class="fw-semibold">{{ money(adminEarn.from_delivery_fee) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">3</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Commission taken from driver’s share</div>
                  <div class="text-muted small mb-2">{{ adminEarn.steps?.driver }}</div>
                  <div class="d-flex justify-content-between">
                    <span class="text-muted small">From driver delivery share</span>
                    <span class="fw-semibold">{{ money(adminEarn.from_driver) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">4</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Convenience fee (if charged)</div>
                  <div class="text-muted small mb-2">{{ adminEarn.steps?.fees }}</div>
                  <div class="d-flex justify-content-between">
                    <span class="text-muted small">Customer convenience fee</span>
                    <span class="fw-semibold">{{ money(adminEarn.convenience_fee) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div class="earn-step mb-3">
              <div class="d-flex align-items-start gap-2">
                <span class="earn-step__num">5</span>
                <div class="flex-grow-1">
                  <div class="fw-semibold">Platform total for this order</div>
                  <div class="text-muted small mb-2">{{ adminEarn.steps?.total }}</div>
                  <div class="row g-2 mb-2">
                    <div class="col-6 col-md-3">
                      <div class="earn-box">
                        <div class="small text-muted">Store</div>
                        <div class="fw-semibold">{{ money(adminEarn.from_store) }}</div>
                      </div>
                    </div>
                    <div class="col-6 col-md-3">
                      <div class="earn-box">
                        <div class="small text-muted">Delivery</div>
                        <div class="fw-semibold">{{ money(adminEarn.from_delivery_fee) }}</div>
                      </div>
                    </div>
                    <div class="col-6 col-md-3">
                      <div class="earn-box">
                        <div class="small text-muted">Driver</div>
                        <div class="fw-semibold">{{ money(adminEarn.from_driver) }}</div>
                      </div>
                    </div>
                    <div class="col-6 col-md-3">
                      <div class="earn-box">
                        <div class="small text-muted">Convenience</div>
                        <div class="fw-semibold">{{ money(adminEarn.convenience_fee) }}</div>
                      </div>
                    </div>
                  </div>
                  <div class="d-flex justify-content-between align-items-baseline">
                    <span class="text-muted small">Admin / platform earns</span>
                    <span class="fs-5 fw-semibold text-success">{{ money(adminEarn.total_earnings) }}</span>
                  </div>
                </div>
              </div>
            </div>

            <div
              v-if="Number(adminEarn.service_tax || 0) > 0"
              class="alert alert-light border small mb-0"
            >
              <div class="fw-semibold mb-1">Not platform profit — service tax collected</div>
              <div class="d-flex justify-content-between">
                <span class="text-muted">Passed through / remitted as tax</span>
                <span>{{ money(adminEarn.service_tax) }}</span>
              </div>
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header"><strong>Applied settings</strong></div>
          <div class="card-body">
            <div
              v-if="applied_settings?.notice"
              class="alert py-2 small"
              :class="applied_settings.historical ? 'alert-warning' : 'alert-info'"
            >
              {{ applied_settings.notice }}
            </div>
            <div v-if="!(applied_settings?.items || []).length" class="text-muted">No settings snapshot.</div>
            <div v-else class="table-responsive">
              <table class="table table-sm mb-0">
                <thead>
                  <tr>
                    <th>Setting</th>
                    <th>Value</th>
                    <th>Source</th>
                    <th>Applied</th>
                    <th>Why</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, idx) in applied_settings.items" :key="idx">
                    <td>{{ item.name }}</td>
                    <td><code>{{ item.value ?? '—' }}</code></td>
                    <td class="small">{{ item.source_module }}</td>
                    <td>
                      <span class="badge" :class="item.applied ? 'bg-success' : 'bg-secondary'">
                        {{ item.applied ? 'Yes' : 'No' }}
                      </span>
                      <span
                        v-if="item.is_current_config"
                        class="badge bg-warning-subtle text-warning ms-1"
                      >current</span>
                    </td>
                    <td class="small text-muted">{{ item.why }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div v-if="order.notes || order.cancellation_reason_code" class="card mb-3">
          <div class="card-header"><strong>Notes</strong></div>
          <div class="card-body">
            <div v-if="order.cancellation_reason_code" class="mb-2">
              <span class="text-muted">Cancel code:</span> {{ order.cancellation_reason_code }}
              <span v-if="order.cancelled_at" class="text-muted"> · {{ order.cancelled_at }}</span>
            </div>
            <pre v-if="order.notes" class="mb-0 small" style="white-space: pre-wrap">{{ order.notes }}</pre>
          </div>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card mb-3">
          <div class="card-header"><strong>Store</strong></div>
          <div class="card-body">
            <div class="fw-semibold">{{ order.store?.name || '—' }}</div>
            <div class="text-muted small">{{ order.store?.phone || '' }}</div>
            <div class="mt-2">{{ order.store?.address || '' }}</div>
            <div v-if="order.store?.delivery_fee_type" class="text-muted small mt-2">
              Delivery fee type: {{ order.store.delivery_fee_type }}
            </div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header"><strong>Customer</strong></div>
          <div class="card-body">
            <div class="fw-semibold">{{ customerLabel }}</div>
            <div class="text-muted small">
              {{ order.customer_mobile || order.user?.mobile || '' }}
            </div>
            <div class="text-muted small">{{ order.user?.email || '' }}</div>
            <div v-if="order.delivery_address" class="mt-2">{{ order.delivery_address }}</div>
          </div>
        </div>

        <div class="card mb-3">
          <div class="card-header d-flex justify-content-between align-items-center">
            <strong>Delivery trip</strong>
            <span v-if="trip" class="badge bg-secondary-subtle text-secondary">{{ trip.status_label }}</span>
          </div>
          <div class="card-body">
            <template v-if="trip">
              <div class="mb-3">
                <div class="text-muted small">Request</div>
                <code>{{ trip.request_number || trip.id }}</code>
              </div>

              <div class="mb-3">
                <div class="text-muted small">Driver</div>
                <div class="fw-semibold">{{ trip.driver?.name || 'Unassigned' }}</div>
                <div class="text-muted small">{{ trip.driver?.mobile || '' }}</div>
                <div v-if="trip.driver?.email" class="text-muted small">{{ trip.driver.email }}</div>
                <div v-if="trip.driver?.rating" class="text-muted small">Rating {{ trip.driver.rating }}</div>
                <div v-if="trip.driver" class="text-muted small">
                  Subscribed: {{ trip.driver.is_subscribed ? 'Yes' : 'No' }}
                </div>
              </div>

              <div
                v-if="trip.driver?.car_number || trip.driver?.vehicle_type_name || trip.driver?.car_make_name"
                class="mb-3"
              >
                <div class="text-muted small">Vehicle</div>
                <div>
                  {{
                    [trip.driver?.vehicle_type_name, trip.driver?.car_make_name, trip.driver?.car_model_name]
                      .filter(Boolean)
                      .join(' · ') || '—'
                  }}
                </div>
                <div class="text-muted small">
                  <span v-if="trip.driver?.car_number">{{ trip.driver.car_number }}</span>
                  <span v-if="trip.driver?.car_color"> · {{ trip.driver.car_color }}</span>
                </div>
              </div>

              <div v-if="trip.pick_address" class="mb-3">
                <div class="text-muted small">Pickup (store)</div>
                <div>{{ trip.pick_address }}</div>
                <div v-if="trip.pick_lat" class="text-muted small">
                  {{ trip.pick_lat }}, {{ trip.pick_lng }}
                </div>
              </div>

              <div v-if="trip.drop_address || order.delivery_address" class="mb-3">
                <div class="text-muted small">Drop (customer)</div>
                <div>{{ trip.drop_address || order.delivery_address }}</div>
                <div v-if="trip.drop_lat" class="text-muted small">
                  {{ trip.drop_lat }}, {{ trip.drop_lng }}
                </div>
              </div>

              <div class="mb-3">
                <div class="text-muted small mb-1">Timeline</div>
                <ul v-if="(timeline || []).length" class="food-timeline list-unstyled mb-0">
                  <li v-for="(event, idx) in timeline" :key="idx" class="food-timeline-item">
                    <div class="dot" :class="timelineTone(event.label)"></div>
                    <div>
                      <div class="fw-semibold">{{ event.label }}</div>
                      <div class="small text-muted">{{ event.occurred_at || '—' }}</div>
                    </div>
                  </li>
                </ul>
                <template v-else>
                  <div class="small d-flex justify-content-between py-1"><span class="text-muted">Created</span><span>{{ trip.created_at || '—' }}</span></div>
                  <div class="small d-flex justify-content-between py-1"><span class="text-muted">Accepted</span><span>{{ trip.accepted_at || '—' }}</span></div>
                  <div class="small d-flex justify-content-between py-1"><span class="text-muted">Arrived store</span><span>{{ trip.arrived_at || '—' }}</span></div>
                  <div class="small d-flex justify-content-between py-1"><span class="text-muted">Trip started</span><span>{{ trip.trip_start_time || '—' }}</span></div>
                  <div class="small d-flex justify-content-between py-1"><span class="text-muted">Completed</span><span>{{ trip.completed_at || '—' }}</span></div>
                  <div v-if="trip.cancelled_at" class="small d-flex justify-content-between py-1"><span class="text-muted">Cancelled</span><span>{{ trip.cancelled_at }}</span></div>
                </template>
              </div>

              <div class="mb-3">
                <div class="text-muted small mb-1">Trip metrics</div>
                <div class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Distance</span>
                  <span>{{ trip.total_distance != null && trip.total_distance !== '' ? `${trip.total_distance} km` : '—' }}</span>
                </div>
                <div class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Duration</span>
                  <span>{{ trip.total_time != null && trip.total_time !== '' ? `${trip.total_time} min` : '—' }}</span>
                </div>
                <div v-if="trip.ride_otp" class="small d-flex justify-content-between py-1">
                  <span class="text-muted">OTP</span>
                  <span><code>{{ trip.ride_otp }}</code></span>
                </div>
                <div class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Trip paid</span>
                  <span>{{ trip.is_paid ? 'Yes' : 'No' }}</span>
                </div>
              </div>

              <div v-if="trip.bill || driverEarn" class="mb-3">
                <div class="text-muted small mb-1">Trip bill (driver)</div>
                <div class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Gross delivery share</span>
                  <span>{{ money(driverEarn?.gross_driver_share ?? trip.bill?.base_price) }}</span>
                </div>
                <div class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Admin from driver</span>
                  <span class="text-danger">−{{ money(driverEarn?.admin_commission_from_driver ?? trip.bill?.admin_commission_from_driver) }}</span>
                </div>
                <div class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Net driver share</span>
                  <span class="fw-semibold">{{ money(driverEarn?.net_driver_earnings ?? trip.bill?.driver_commision) }}</span>
                </div>
                <div class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Platform delivery share</span>
                  <span>{{ money(driverEarn?.platform_delivery_share ?? trip.bill?.admin_commision) }}</span>
                </div>
                <div v-if="Number(driverEarn?.driver_tips || trip.bill?.tips || 0) > 0" class="small d-flex justify-content-between py-1">
                  <span class="text-muted">Tips</span>
                  <span>{{ money(driverEarn?.driver_tips ?? trip.bill?.tips) }}</span>
                </div>
                <div class="small d-flex justify-content-between py-1 fw-semibold">
                  <span>Driver receives</span>
                  <span>{{ money(driverEarn?.driver_total_with_tips ?? trip.bill?.driver_commision) }}</span>
                </div>
              </div>

              <a
                v-if="trip.track_url"
                :href="trip.track_url"
                class="btn btn-sm btn-outline-secondary"
                target="_blank"
              >Live track</a>
            </template>
            <div v-else class="text-muted">No trip linked yet.</div>
          </div>
        </div>

        <div v-if="!trip && (timeline || []).length" class="card mb-3">
          <div class="card-header"><strong>Timeline</strong></div>
          <div class="card-body">
            <ul class="food-timeline list-unstyled mb-0">
              <li v-for="(event, idx) in timeline" :key="idx" class="food-timeline-item">
                <div class="dot" :class="timelineTone(event.label)"></div>
                <div>
                  <div class="fw-semibold">{{ event.label }}</div>
                  <div class="small text-muted">{{ event.occurred_at || '—' }}</div>
                </div>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </div>

    <div
      v-if="showAssignModal"
      class="modal fade show d-block"
      tabindex="-1"
      style="background: rgba(0,0,0,.45)"
    >
      <div class="modal-dialog">
        <div class="modal-content">
          <div class="modal-header">
            <h5 class="modal-title">Assign driver</h5>
            <button type="button" class="btn-close" @click="showAssignModal = false"></button>
          </div>
          <div class="modal-body">
            <input
              v-model="driverSearch"
              type="text"
              class="form-control mb-2"
              placeholder="Search drivers..."
              @keyup.enter="searchDrivers"
            />
            <button class="btn btn-sm btn-light mb-3" @click="searchDrivers">Search</button>
            <select v-model="selectedDriverId" class="form-select">
              <option value="">Select driver</option>
              <option v-for="d in driverOptions" :key="d.id" :value="d.id">
                {{ d.name }} · {{ d.mobile }}
              </option>
            </select>
          </div>
          <div class="modal-footer">
            <button class="btn btn-light" @click="showAssignModal = false">Close</button>
            <button class="btn btn-primary" :disabled="busy" @click="assignDriver">Assign</button>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>

<style scoped>
.food-timeline-item {
  position: relative;
  padding-left: 1.5rem;
  padding-bottom: 1rem;
  border-left: 2px solid #e9ecef;
  margin-left: 0.35rem;
}
.food-timeline-item:last-child {
  border-left-color: transparent;
  padding-bottom: 0;
}
.dot {
  position: absolute;
  left: -0.45rem;
  top: 0.25rem;
  width: 0.75rem;
  height: 0.75rem;
  border-radius: 50%;
}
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
  padding: 0.75rem 1rem;
}
.earn-box--driver {
  background: #f0f9f4;
  border-color: #c6e9d4;
}
</style>
