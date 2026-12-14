<script>
import { Head } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const blank = () => ({
  id: null, code: '', title: '', type: 'percentage', value: '', min_order_value: 0, max_discount_amount: '', total_uses_limit: '', per_user_limit: 1,
  seller_id: '', discount_target: 'order', starts_at: '', ends_at: '', active: true, show_as_offer: false, products: [], category_ids: [],
});

export default {
  components: { Layout, PageHeader, Head },
  props: { sellers: { type: Array, default: () => [] }, categories: { type: Array, default: () => [] }, can: { type: Object, default: () => ({}) }, app_for: String },
  data() {
    return { rows: [], loading: true, q: '', form: null, saving: false, errors: {}, productQuery: '', productResults: [] };
  },
  mounted() {
    this.load();
  },
  methods: {
    async load() {
      this.loading = true;
      try {
        this.rows = (await axios.get('/ecommerce/admin/promo-codes/list', { params: { q: this.q || undefined } })).data.data;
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
      this.form = { ...blank(), ...row, seller_id: row.seller_id || '', max_discount_amount: row.max_discount_amount ?? '', total_uses_limit: row.total_uses_limit ?? '', title: row.title || '', products: [...row.products], category_ids: [...row.category_ids] };
    },
    async searchProducts() {
      if (this.productQuery.length < 2) return (this.productResults = []);
      const { data } = await axios.get('/ecommerce/admin/promo-codes/products', { params: { q: this.productQuery, seller_id: this.form.seller_id || undefined } });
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
        seller_id: f.seller_id || null, discount_target: f.discount_target, starts_at: f.starts_at || null, ends_at: f.ends_at || null,
        active: !!f.active, show_as_offer: !!f.show_as_offer && !!f.seller_id, product_ids: f.products.map((p) => p.id), category_ids: f.category_ids,
      };
      try {
        const url = f.id ? `/ecommerce/admin/promo-codes/update/${f.id}` : '/ecommerce/admin/promo-codes/store';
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
        await axios.post(`/ecommerce/admin/promo-codes/toggle/${row.id}`);
        await this.load();
      } catch (e) {
        Swal.fire('Error', e.response?.data?.alertMessage || 'Could not change.', 'error');
      }
    },
    async remove(row) {
      const ok = await Swal.fire({ title: `Delete ${row.code}?`, icon: 'warning', showCancelButton: true });
      if (!ok.isConfirmed) return;
      try {
        await axios.delete(`/ecommerce/admin/promo-codes/delete/${row.id}`);
        await this.load();
      } catch (e) {
        Swal.fire('Cannot delete', e.response?.data?.alertMessage || 'Could not delete.', 'info');
      }
    },
    describe(r) {
      const v = r.type === 'percentage' ? `${Number(r.value)}%` : Number(r.value).toFixed(2);
      return `${v} off${r.type === 'percentage' && r.max_discount_amount ? ` (up to ${r.max_discount_amount})` : ''}${r.min_order_value > 0 ? ` · min ${r.min_order_value}` : ''}`;
    },
    err(k) {
      return (this.errors[k] || [])[0];
    },
  },
};
</script>

<template>
  <Layout>
    <Head title="Promo Codes" />
    <PageHeader title="Promo Codes" pageTitle="Ecommerce" pageLink="/ecommerce/admin/dashboard" />

    <div class="alert alert-info">
      Customers type a code at checkout. <strong>The seller pays for the discount</strong> (their payout is lower; the platform's commission stays on the full price), for a marketplace-wide code too.
      A seller's own code can be shown as an <strong>Offers</strong> badge on their page.
    </div>

    <BCard no-body v-if="form">
      <BCardHeader><h5 class="mb-0">{{ form.id ? 'Edit code' : 'New code' }}</h5></BCardHeader>
      <BCardBody>
        <div class="row g-3">
          <div class="col-md-3">
            <label class="form-label">Code</label>
            <input v-model="form.code" class="form-control text-uppercase" :class="{ 'is-invalid': err('code') }" maxlength="30" />
            <div class="invalid-feedback">{{ err('code') }}</div>
          </div>
          <div class="col-md-3">
            <label class="form-label">Type</label>
            <select v-model="form.type" class="form-select">
              <option value="percentage">Percentage</option>
              <option value="flat">Flat amount</option>
            </select>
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
            <label class="form-label">Seller</label>
            <select v-model="form.seller_id" class="form-select">
              <option value="">Every seller (marketplace-wide)</option>
              <option v-for="s in sellers" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Discount applies to</label>
            <select v-model="form.discount_target" class="form-select">
              <option value="order">The whole basket</option>
              <option value="items">Only the chosen items below</option>
            </select>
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
          <div class="col-md-3 d-flex align-items-end gap-3">
            <div class="form-check form-switch"><input id="pc-active" v-model="form.active" type="checkbox" class="form-check-input" /><label for="pc-active" class="form-check-label">Active</label></div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Offer text <small class="text-muted">(shown with the Offers badge)</small></label>
            <input v-model="form.title" class="form-control" maxlength="120" placeholder="e.g. 10% off above 500" />
            <div class="form-check form-switch mt-2">
              <input id="pc-offer" v-model="form.show_as_offer" type="checkbox" class="form-check-input" :disabled="!form.seller_id" />
              <label for="pc-offer" class="form-check-label">Show as an offer on the seller's page <small class="text-muted">(needs a seller)</small></label>
            </div>
            <div class="text-danger small">{{ err('show_as_offer') }}</div>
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
              <span v-if="!form.products.length && !form.category_ids.length" class="text-muted small">No restriction: every item counts.</span>
            </div>
            <input v-model="productQuery" class="form-control" placeholder="Search products to add" @input="searchProducts" />
            <div v-if="productResults.length" class="list-group mt-1">
              <button v-for="p in productResults" :key="p.id" type="button" class="list-group-item list-group-item-action" @click="addProduct(p)">{{ p.name }}</button>
            </div>
            <div class="text-danger small">{{ err('product_ids') }}</div>
          </div>
        </div>
        <div class="mt-3 d-flex gap-2">
          <button class="btn btn-primary" :disabled="saving" @click="save">Save code</button>
          <button class="btn btn-light" @click="form = null">Cancel</button>
        </div>
      </BCardBody>
    </BCard>

    <BCard no-body>
      <BCardHeader class="d-flex flex-wrap gap-2 align-items-center">
        <h5 class="mb-0 me-auto">Codes</h5>
        <input v-model="q" class="form-control form-control-sm w-auto" placeholder="Search code" @keyup.enter="load" />
        <button v-if="can.finance" class="btn btn-sm btn-primary" @click="openNew">New code</button>
      </BCardHeader>
      <BCardBody class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>Code</th><th>Discount</th><th>Seller</th><th>Applies to</th><th class="text-end">Used</th><th class="text-end">Given</th><th>Status</th><th></th></tr></thead>
          <tbody>
            <tr v-if="loading"><td colspan="8" class="text-center text-muted py-3">Loading&hellip;</td></tr>
            <tr v-else-if="!rows.length"><td colspan="8" class="text-center text-muted py-3">No codes yet.</td></tr>
            <tr v-for="r in rows" :key="r.id">
              <td><code>{{ r.code }}</code><span v-if="r.show_as_offer" class="badge bg-success-subtle text-success ms-1">Offer</span></td>
              <td>{{ describe(r) }}</td>
              <td>{{ r.seller_name || 'Every seller' }}</td>
              <td class="small">{{ r.discount_target === 'items' ? 'Chosen items' : 'Whole basket' }}<span v-if="r.products.length || r.category_ids.length" class="text-muted"> · {{ r.products.length }} products, {{ r.category_ids.length }} categories</span></td>
              <td class="text-end">{{ r.uses }}<span v-if="r.total_uses_limit"> / {{ r.total_uses_limit }}</span></td>
              <td class="text-end">{{ r.discount_given.toFixed(2) }}</td>
              <td><span class="badge" :class="r.running ? 'bg-success' : r.active ? 'bg-warning' : 'bg-secondary'">{{ r.running ? 'Running' : r.active ? 'Scheduled / ended' : 'Off' }}</span></td>
              <td class="text-end text-nowrap">
                <template v-if="can.finance">
                  <button class="btn btn-sm btn-outline-primary me-1" @click="edit(r)">Edit</button>
                  <button class="btn btn-sm btn-outline-secondary me-1" @click="toggle(r)">{{ r.active ? 'Switch off' : 'Switch on' }}</button>
                  <button class="btn btn-sm btn-outline-danger" @click="remove(r)">Delete</button>
                </template>
              </td>
            </tr>
          </tbody>
        </table>
      </BCardBody>
    </BCard>
  </Layout>
</template>
