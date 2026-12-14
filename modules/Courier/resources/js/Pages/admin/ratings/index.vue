<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    ratings: { type: Object, required: true },
    drivers: { type: Array, default: () => [] },
    stars: { type: Number, default: null },
  },
  setup(props) {
    const filter = (value) => router.get('/courier/admin/ratings', value ? { stars: value } : {}, { preserveState: true });
    const page = (n) => router.get('/courier/admin/ratings', { ...(props.stars ? { stars: props.stars } : {}), page: n }, { preserveState: true });
    const stars = (n) => '★'.repeat(n) + '☆'.repeat(5 - n);

    return { filter, page, starText: stars };
  },
};
</script>

<template>
  <Layout>
    <Head title="Courier Ratings" />
    <PageHeader title="Ratings" pageTitle="Courier" pageLink="/courier/admin/dashboard" />

    <div class="row g-3">
      <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
          <div class="card-header d-flex align-items-center justify-content-between">
            <h6 class="mb-0">Customer ratings <small class="text-muted">({{ ratings.total }})</small></h6>
            <div class="btn-group btn-group-sm">
              <button class="btn" :class="!stars ? 'btn-primary' : 'btn-light'" @click="filter(null)">All</button>
              <button v-for="n in [1, 2, 3, 4, 5]" :key="n" class="btn" :class="stars === n ? 'btn-primary' : 'btn-light'" @click="filter(n)">{{ n }}★</button>
            </div>
          </div>
          <div class="card-body">
            <div class="table-responsive">
              <table class="table align-middle">
                <thead class="table-active"><tr><th>Job</th><th>Driver</th><th>Rating</th><th>Feedback</th><th>When</th></tr></thead>
                <tbody v-if="ratings.data.length">
                  <tr v-for="r in ratings.data" :key="r.id">
                    <td><Link :href="`/courier/admin/orders/view/${r.order_id}`">{{ r.order_no }}</Link><div class="small text-muted">{{ r.customer }}</div></td>
                    <td>{{ r.driver || '—' }}</td>
                    <td class="text-warning text-nowrap">{{ starText(r.stars) }}</td>
                    <td><span v-if="r.comment">{{ r.comment }}</span><div v-if="r.tags.length" class="small text-muted">{{ r.tags.join(', ') }}</div></td>
                    <td class="small text-muted text-nowrap">{{ r.at }}</td>
                  </tr>
                </tbody>
                <tbody v-else><tr><td colspan="5" class="text-center py-4 text-muted">No ratings yet.</td></tr></tbody>
              </table>
            </div>
            <div v-if="ratings.last_page > 1" class="d-flex gap-2 justify-content-end">
              <button class="btn btn-light btn-sm" :disabled="ratings.current_page <= 1" @click="page(ratings.current_page - 1)">Previous</button>
              <span class="small align-self-center">{{ ratings.current_page }} / {{ ratings.last_page }}</span>
              <button class="btn btn-light btn-sm" :disabled="ratings.current_page >= ratings.last_page" @click="page(ratings.current_page + 1)">Next</button>
            </div>
          </div>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
          <div class="card-header"><h6 class="mb-0">Drivers, lowest average first</h6></div>
          <div class="card-body">
            <table class="table table-sm mb-0">
              <tbody v-if="drivers.length">
                <tr v-for="d in drivers" :key="d.driver_id"><td>{{ d.name }}</td><td class="text-end text-nowrap">{{ d.average }} ★ <small class="text-muted">({{ d.total }})</small></td></tr>
              </tbody>
              <tbody v-else><tr><td class="text-muted">Nothing yet.</td></tr></tbody>
            </table>
            <small class="text-muted d-block mt-2">Courier jobs only.</small>
          </div>
        </div>
      </div>
    </div>
  </Layout>
</template>
