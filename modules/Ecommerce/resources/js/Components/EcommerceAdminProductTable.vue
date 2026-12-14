<script>
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';

/** Admin product table (all sellers, or one seller when `storeId` is set). */
export default {
  components: { Link },
  props: {
    listUrl: { type: String, required: true },
    categories: { type: Array, default: () => [] },
    statuses: { type: Array, default: () => [] },
    storeId: { type: Number, default: null },
    appFor: { type: String, default: '' },
  },
  data() {
    return {
      products: [],
      meta: { current_page: 1, last_page: 1, total: 0 },
      loading: true,
      filters: { q: '', category_id: '', status: '' },
      timer: null,
    };
  },
  watch: {
    'filters.category_id': 'reload',
    'filters.status': 'reload',
  },
  mounted() {
    this.fetch(1);
  },
  beforeUnmount() {
    clearTimeout(this.timer);
  },
  methods: {
    reload() {
      this.fetch(1);
    },
    onSearch() {
      clearTimeout(this.timer);
      this.timer = setTimeout(() => this.fetch(1), 300);
    },
    async fetch(page) {
      this.loading = true;
      try {
        const { data } = await axios.get(this.listUrl, { params: { ...this.filters, page } });
        this.products = data.products;
        this.meta = data.meta;
      } catch (e) {
        Swal.fire('Error', 'Unable to load products.', 'error');
      } finally {
        this.loading = false;
      }
    },
    money(n) {
      return n === null || n === undefined ? '—' : Number(n).toFixed(2);
    },
    price(p) {
      return p.price_min === p.price_max ? this.money(p.price_min) : `${this.money(p.price_min)} – ${this.money(p.price_max)}`;
    },
    badge(status) {
      return { active: 'bg-success', draft: 'bg-warning', hidden: 'bg-secondary' }[status] || 'bg-secondary';
    },
    editUrl(p) {
      return `/ecommerce/admin/stores/${p.store_id}/catalog/products/edit/${p.id}`;
    },
    async setStatus(p, status) {
      if (this.appFor === 'demo') {
        Swal.fire('Error', 'You are not authorised', 'error');
        return;
      }
      const result = await Swal.fire({ title: `Set product to "${status}"?`, icon: 'question', showCancelButton: true });
      if (!result.isConfirmed) return;
      try {
        await axios.post('/ecommerce/admin/products/update-status', { id: p.id, status });
        p.status = status;
      } catch (e) {
        Swal.fire('Error', 'Could not change the status.', 'error');
      }
    },
  },
};
</script>

<template>
  <BCard no-body>
    <BCardHeader class="border-0">
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <input v-model="filters.q" type="search" class="form-control" style="max-width: 260px" placeholder="Search name or SKU" @input="onSearch" />
        <select v-model="filters.category_id" class="form-select" style="max-width: 240px">
          <option value="">All categories</option>
          <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.label }}</option>
        </select>
        <select v-model="filters.status" class="form-select" style="max-width: 160px">
          <option value="">Any status</option>
          <option v-for="s in statuses" :key="s" :value="s">{{ s }}</option>
        </select>
        <span class="text-muted ms-auto">{{ meta.total }} product{{ meta.total === 1 ? '' : 's' }}</span>
        <Link v-if="storeId" :href="`/ecommerce/admin/stores/${storeId}/catalog/products/create`">
          <BButton variant="primary"><i class="ri-add-line align-bottom me-1"></i>Add product</BButton>
        </Link>
      </div>
    </BCardHeader>
    <BCardBody class="border border-dashed border-end-0 border-start-0">
      <div class="table-responsive">
        <table class="table align-middle table-nowrap">
          <thead class="table-active">
            <tr>
              <th>Product</th>
              <th v-if="!storeId">Seller</th>
              <th>Category</th>
              <th>Variants</th>
              <th>Price</th>
              <th>Stock</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody v-if="products.length">
            <tr v-for="p in products" :key="p.id">
              <td>
                <div class="d-flex align-items-center gap-2">
                  <img v-if="p.image_url" :src="p.image_url" alt="" class="rounded" style="width: 40px; height: 40px; object-fit: cover" />
                  <div>
                    <div class="fw-medium">{{ p.name }}</div>
                    <small class="text-muted">{{ p.skus.join(', ') }}</small>
                  </div>
                </div>
              </td>
              <td v-if="!storeId">{{ p.store }}</td>
              <td>{{ p.category }}</td>
              <td>{{ p.variant_count }}</td>
              <td>{{ price(p) }}</td>
              <td :class="{ 'text-danger': p.available_total === 0 }">{{ p.available_total }}</td>
              <td><span class="badge" :class="badge(p.status)">{{ p.status }}</span></td>
              <td>
                <Link :href="editUrl(p)"><BButton class="btn btn-soft-warning btn-sm m-1"><i class="bx bxs-edit-alt"></i></BButton></Link>
                <BButton v-if="p.status !== 'hidden'" class="btn btn-soft-secondary btn-sm m-1" @click.prevent="setStatus(p, 'hidden')">Hide</BButton>
                <BButton v-else class="btn btn-soft-success btn-sm m-1" @click.prevent="setStatus(p, 'active')">Restore</BButton>
              </td>
            </tr>
          </tbody>
          <tbody v-else>
            <tr>
              <td :colspan="storeId ? 7 : 8" class="text-center py-4">
                <h5 class="text-muted mb-0">{{ loading ? 'Loading…' : 'No products found' }}</h5>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="meta.last_page > 1" class="d-flex justify-content-center gap-2 mt-3">
        <BButton size="sm" variant="light" :disabled="meta.current_page <= 1" @click="fetch(meta.current_page - 1)">Previous</BButton>
        <span class="align-self-center text-muted">Page {{ meta.current_page }} of {{ meta.last_page }}</span>
        <BButton size="sm" variant="light" :disabled="meta.current_page >= meta.last_page" @click="fetch(meta.current_page + 1)">Next</BButton>
      </div>
    </BCardBody>
  </BCard>
</template>
