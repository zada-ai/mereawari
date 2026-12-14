<script>
import EcommerceStorePortalLayout from '../../Components/EcommerceStorePortalLayout.vue';
import { onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import SpListPageTemplate from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpListPageTemplate.vue';
import SpSpinner from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import SpEmptyState from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpEmptyState.vue';
import SpBadge from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpBadge.vue';
import SpCard from '../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';

const blank = () => ({
  id: null, code: '', title: '', type: 'percentage', value: '', min_order_value: 0, max_discount_amount: '', total_uses_limit: '', per_user_limit: 1,
  discount_target: 'order', starts_at: '', ends_at: '', active: true, show_as_offer: false, products: [], category_ids: [],
});

export default {
  components: { EcommerceStorePortalLayout, SpListPageTemplate, SpSpinner, SpEmptyState, SpBadge, SpCard },
  props: { storePortal: Object, app_for: String, categories: { type: Array, default: () => [] } },
  data() {
    return { rows: [], loading: true, form: null, saving: false, errors: {}, productQuery: '', productResults: [] };
  },
  mounted() {
    this.load();
    window.addEventListener('ecommerce-store-branch-changed', this.onBranch);
  },
  unmounted() {
    window.removeEventListener('ecommerce-store-branch-changed', this.onBranch);
  },
  methods: {
    onBranch() {
      this.form = null;
      this.load();
    },
    async load() {
      this.loading = true;
      try {
        this.rows = (await axios.get('/ecommerce/store/promo-codes/list')).data.data;
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || 'Unable to load.', 'error');
      } finally {
        this.loading = false;
      }
    },
    openNew() {
      this.errors = {};
      this.form = blank();
    },
    edit(row) {
      this.errors = {};
      this.form = { ...blank(), ...row, max_discount_amount: row.max_discount_amount ?? '', total_uses_limit: row.total_uses_limit ?? '', title: row.title || '', products: [...row.products], category_ids: [...row.category_ids] };
    },
    async searchProducts() {
      if (this.productQuery.length < 2) return (this.productResults = []);
      const { data } = await axios.get('/ecommerce/store/promo-codes/products', { params: { q: this.productQuery } });
      this.productResults = data.data.filter((p) => !this.form.products.some((x) => x.id === p.id));
    },
    addProduct(p) {
      this.form.products.push(p);
      this.productResults = [];
      this.productQuery = '';
    },
    async save() {
      if (this.app_for === 'demo') return Swal.fire('Error', 'You are not authorised', 'error');
      this.saving = true;
      this.errors = {};
      const f = this.form;
      const num = (v) => (v === '' || v === null ? null : Number(v));
      const payload = {
        code: f.code, title: f.title || null, type: f.type, value: num(f.value), min_order_value: num(f.min_order_value) ?? 0,
        max_discount_amount: f.type === 'percentage' ? num(f.max_discount_amount) : null, total_uses_limit: num(f.total_uses_limit), per_user_limit: num(f.per_user_limit) ?? 1,
        discount_target: f.discount_target, starts_at: f.starts_at || null, ends_at: f.ends_at || null,
        active: !!f.active, show_as_offer: !!f.show_as_offer, product_ids: f.products.map((p) => p.id), category_ids: f.category_ids,
      };
      try {
        const url = f.id ? `/ecommerce/store/promo-codes/update/${f.id}` : '/ecommerce/store/promo-codes/store';
        const { data } = await axios.post(url, payload);
        Swal.fire('Saved', data.successMessage || 'Saved', 'success');
        this.form = null;
        await this.load();
      } catch (e) {
        this.errors = e.response?.data?.errors || {};
        if (!Object.keys(this.errors).length) Swal.fire('Error', e.response?.data?.alertMessage || e.response?.data?.message || 'Could not save.', 'error');
      } finally {
        this.saving = false;
      }
    },
    async toggle(row) {
      try {
        await axios.post(`/ecommerce/store/promo-codes/toggle/${row.id}`);
      } catch (e) {
        Swal.fire('Error', e.response?.data?.alertMessage || e.response?.data?.message || 'Could not change.', 'error');
      }
      await this.load();
    },
    describe(r) {
      const v = r.type === 'percentage' ? `${Number(r.value)}%` : Number(r.value).toFixed(2);
      return `${v} off${r.type === 'percentage' && r.max_discount_amount ? ` (up to ${r.max_discount_amount})` : ''}${r.min_order_value > 0 ? ` · min order ${r.min_order_value}` : ''}`;
    },
    err(k) {
      return (this.errors[k] || [])[0];
    },
  },
};
</script>

<template>
  <EcommerceStorePortalLayout title="Promo codes" :store-portal="storePortal" :app_for="app_for">
    <SpListPageTemplate title="Promo codes" subtitle="Discount codes your customers type at checkout">
      <div class="alert alert-warning">
        <strong>You pay for the discount.</strong> It comes out of your earnings on each order; the platform's commission is still worked out on the full price.
        A code only works on your own products.
      </div>

      <SpCard v-if="form" class="mb-3">
        <h5 class="mb-3">{{ form.id ? 'Edit code' : 'New code' }}</h5>
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label">Code</label>
            <input v-model="form.code" class="form-control text-uppercase" :class="{ 'is-invalid': err('code') }" maxlength="30" />
            <div class="invalid-feedback">{{ err('code') }}</div>
          </div>
          <div class="col-md-3">
            <label class="form-label">Type</label>
            <select v-model="form.type" class="form-select"><option value="percentage">Percentage</option><option value="flat">Flat amount</option></select>
          </div>
          <div class="col-md-3">
            <label class="form-label">{{ form.type === 'percentage' ? 'Percent off' : 'Amount off' }}</label>
            <input v-model="form.value" type="number" min="0" step="any" class="form-control" :class="{ 'is-invalid': err('value') }" />
            <div class="invalid-feedback">{{ err('value') }}</div>
          </div>
          <div class="col-md-3" v-if="form.type === 'percentage'">
            <label class="form-label">Most it can take off</label>
            <input v-model="form.max_discount_amount" type="number" min="0" step="any" class="form-control" placeholder="No cap" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Minimum order</label>
            <input v-model="form.min_order_value" type="number" min="0" step="any" class="form-control" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Total uses</label>
            <input v-model="form.total_uses_limit" type="number" min="1" class="form-control" placeholder="Unlimited" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Uses per customer</label>
            <input v-model="form.per_user_limit" type="number" min="1" class="form-control" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Discount applies to</label>
            <select v-model="form.discount_target" class="form-select"><option value="order">All your items in the basket</option><option value="items">Only the chosen items below</option></select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Starts</label>
            <input v-model="form.starts_at" type="datetime-local" class="form-control" />
          </div>
          <div class="col-md-3">
            <label class="form-label">Ends</label>
            <input v-model="form.ends_at" type="datetime-local" class="form-control" :class="{ 'is-invalid': err('ends_at') }" />
            <div class="invalid-feedback">{{ err('ends_at') }}</div>
          </div>
          <div class="col-md-3 d-flex align-items-end">
            <div class="form-check form-switch"><input id="pc-active" v-model="form.active" type="checkbox" class="form-check-input" /><label for="pc-active" class="form-check-label">Active</label></div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Offer text <small class="text-muted">(shown with the Offers badge)</small></label>
            <input v-model="form.title" class="form-control" maxlength="120" placeholder="e.g. 10% off above 500" />
            <div class="form-check form-switch mt-2">
              <input id="pc-offer" v-model="form.show_as_offer" type="checkbox" class="form-check-input" />
              <label for="pc-offer" class="form-check-label">Show as an offer on my store page</label>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Only these categories <small class="text-muted">(a parent covers its sub-categories)</small></label>
            <select v-model="form.category_ids" multiple class="form-select" size="4">
              <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label">Only these products</label>
            <div class="d-flex flex-wrap gap-2 mb-2">
              <span v-for="p in form.products" :key="p.id" class="badge bg-primary-subtle text-primary fs-12">
                {{ p.name }} <a href="#" class="ms-1 text-danger" @click.prevent="form.products = form.products.filter((x) => x.id !== p.id)">&times;</a>
              </span>
              <span v-if="!form.products.length && !form.category_ids.length" class="text-muted small">No restriction: all your items count.</span>
            </div>
            <input v-model="productQuery" class="form-control" placeholder="Search your products to add" @input="searchProducts" />
            <div v-if="productResults.length" class="list-group mt-1">
              <button v-for="p in productResults" :key="p.id" type="button" class="list-group-item list-group-item-action" @click="addProduct(p)">{{ p.name }}</button>
            </div>
            <div class="text-danger small">{{ err('product_ids') }}</div>
          </div>
        </div>
        <div class="mt-3 d-flex gap-2">
          <button type="button" class="sp-btn sp-btn--primary" :disabled="saving" data-action="save" @click="save">Save code</button>
          <button type="button" class="sp-btn sp-btn--secondary" @click="form = null">Cancel</button>
        </div>
      </SpCard>

      <div class="d-flex justify-content-end mb-2" v-if="!form">
        <button type="button" class="sp-btn sp-btn--primary sp-btn--sm" data-action="new" @click="openNew">New code</button>
      </div>

      <SpSpinner v-if="loading" large />
      <SpEmptyState v-else-if="!rows.length" icon="ri-coupon-3-line" title="No promo codes yet" description="Create a code to give your customers a discount." />
      <div v-else class="vstack gap-2">
        <SpCard v-for="r in rows" :key="r.id">
          <div class="d-flex justify-content-between flex-wrap gap-2">
            <div>
              <div class="sp-section-title"><code>{{ r.code }}</code> <SpBadge v-if="r.show_as_offer" variant="success">Shown as an offer</SpBadge></div>
              <div>{{ describe(r) }}</div>
              <div class="sp-caption">
                {{ r.discount_target === 'items' ? 'Chosen items' : 'All your items' }}<span v-if="r.products.length || r.category_ids.length"> · {{ r.products.length }} products, {{ r.category_ids.length }} categories</span>
                <span v-if="!r.can_edit"> · made for you by the platform</span>
              </div>
            </div>
            <div class="text-end">
              <SpBadge :variant="r.running ? 'success' : r.active ? 'warning' : 'secondary'">{{ r.running ? 'Running' : r.active ? 'Scheduled / ended' : 'Off' }}</SpBadge>
              <div class="sp-caption mt-1">Used {{ r.uses }}<span v-if="r.total_uses_limit"> of {{ r.total_uses_limit }}</span> · discount given {{ r.discount_given.toFixed(2) }}</div>
            </div>
          </div>
          <div v-if="r.can_edit" class="d-flex gap-2 mt-2">
            <button type="button" class="sp-btn sp-btn--primary sp-btn--sm" data-action="edit" @click="edit(r)">Edit</button>
            <button type="button" class="sp-btn sp-btn--secondary sp-btn--sm" data-action="toggle" @click="toggle(r)">{{ r.active ? 'Switch off' : 'Switch on' }}</button>
          </div>
        </SpCard>
      </div>
    </SpListPageTemplate>
  </EcommerceStorePortalLayout>
</template>
