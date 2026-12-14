<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed, watch } from 'vue';
import axios from 'axios';

function toDatetimeLocal(value) {
  if (!value) return '';
  return String(value).replace(' ', 'T').slice(0, 16);
}

export default {
  components: { Layout, PageHeader, Head, Link },
  props: {
    offer: { type: Object, default: null },
    stores: { type: Array, default: () => [] },
    promos: { type: Array, default: () => [] },
  },
  setup(props) {
    const isEdit = computed(() => !!props.offer);

    const form = ref({
      pharmacy_store_id: props.offer?.pharmacy_store_id ?? '',
      pharmacy_promo_code_id: props.offer?.pharmacy_promo_code_id ?? '',
      title: props.offer?.title ?? '',
      description: props.offer?.description ?? '',
      starts_at: toDatetimeLocal(props.offer?.starts_at),
      ends_at: toDatetimeLocal(props.offer?.ends_at),
      active: props.offer?.active ?? true,
    });

    const errors = ref({});
    const loading = ref(false);
    const scheduleTouched = ref(isEdit.value);

    const availablePromos = computed(() =>
      props.promos.filter((p) => !p.store_id || String(p.store_id) === String(form.value.pharmacy_store_id))
    );

    const selectedPromo = computed(() =>
      availablePromos.value.find((p) => String(p.id) === String(form.value.pharmacy_promo_code_id)) || null
    );

    const discountLabel = computed(() => {
      if (!selectedPromo.value) return '—';
      return selectedPromo.value.type === 'percentage'
        ? `${selectedPromo.value.value}%`
        : `₹${selectedPromo.value.value}`;
    });

    watch(() => form.value.pharmacy_promo_code_id, (id) => {
      const promo = availablePromos.value.find((p) => String(p.id) === String(id));
      if (!promo || scheduleTouched.value) return;
      form.value.starts_at = toDatetimeLocal(promo.starts_at);
      form.value.ends_at = toDatetimeLocal(promo.ends_at);
    });

    const onScheduleInput = () => { scheduleTouched.value = true; };

    const submit = async () => {
      loading.value = true;
      errors.value = {};

      const url = isEdit.value
        ? `/pharmacy-delivery/admin/store-offers/update/${props.offer.id}`
        : '/pharmacy-delivery/admin/store-offers/store';

      try {
        const payload = {
          pharmacy_store_id: form.value.pharmacy_store_id,
          pharmacy_promo_code_id: form.value.pharmacy_promo_code_id,
          title: form.value.title,
          description: form.value.description,
          active: form.value.active ? 1 : 0,
          starts_at: form.value.starts_at || null,
          ends_at: form.value.ends_at || null,
        };

        await axios.post(url, payload);
        setTimeout(() => router.get('/pharmacy-delivery/admin/store-offers'), 800);
      } catch (error) {
        if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        }
      } finally {
        loading.value = false;
      }
    };

    return {
      form, errors, loading, isEdit, submit,
      availablePromos, selectedPromo, discountLabel, onScheduleInput,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="isEdit ? 'Edit Store Offer' : 'Add Store Offer'" />
    <PageHeader :title="isEdit ? 'Edit Store Offer' : 'Add Store Offer'" pageTitle="Pharmacy" pageLink="/pharmacy-delivery/admin/store-offers" />

    <BRow class="justify-content-center">
      <BCol lg="9">
        <div v-if="!availablePromos.length" class="alert alert-warning">
          <template v-if="!form.pharmacy_store_id">Select a store first, then pick a promo code to link.</template>
          <template v-else>
            No promo codes are usable for this store. Create a
            <Link href="/pharmacy-delivery/admin/promo-codes/create">global or store-scoped promo code</Link>
            first.
          </template>
        </div>

        <BCard>
          <BCardHeader>
            <h5 class="card-title mb-0">{{ isEdit ? 'Edit Store Offer' : 'New Store Offer' }}</h5>
          </BCardHeader>

          <BCardBody>
            <form @submit.prevent="submit">
              <div class="mb-3">
                <label class="form-label">Store <span class="text-danger">*</span></label>
                <select v-model="form.pharmacy_store_id" class="form-select">
                  <option value="" disabled>Select a store…</option>
                  <option v-for="store in stores" :key="store.id" :value="store.id">{{ store.name }}</option>
                </select>
                <div v-if="errors.pharmacy_store_id" class="invalid-feedback d-block">{{ errors.pharmacy_store_id[0] }}</div>
              </div>

              <div class="mb-3">
                <label class="form-label">Linked promo code <span class="text-danger">*</span></label>
                <select v-model="form.pharmacy_promo_code_id" class="form-select" :disabled="!availablePromos.length">
                  <option value="" disabled>Select a promo code…</option>
                  <option v-for="promo in availablePromos" :key="promo.id" :value="promo.id">
                    {{ promo.code }} — {{ promo.type === 'percentage' ? `${promo.value}%` : `₹${promo.value}` }}
                    <template v-if="!promo.active"> (inactive)</template>
                  </option>
                </select>
                <div v-if="errors.pharmacy_promo_code_id" class="invalid-feedback d-block">{{ errors.pharmacy_promo_code_id[0] }}</div>
                <div class="form-text">Customers must apply this code at checkout. Discount terms come from the promo.</div>
              </div>

              <BRow class="mb-3">
                <BCol md="8">
                  <label class="form-label">Title <span class="text-danger">*</span></label>
                  <input v-model="form.title" type="text" class="form-control" placeholder="e.g. Weekend special" />
                  <div v-if="errors.title" class="invalid-feedback d-block">{{ errors.title[0] }}</div>
                </BCol>
                <BCol md="4" class="d-flex align-items-end">
                  <div class="form-check form-switch form-switch-lg">
                    <input v-model="form.active" class="form-check-input" type="checkbox" role="switch" id="offerActive" />
                    <label class="form-check-label" for="offerActive">Active</label>
                  </div>
                </BCol>
              </BRow>

              <div class="mb-3">
                <label class="form-label">Description</label>
                <textarea v-model="form.description" class="form-control" rows="2"></textarea>
              </div>

              <BRow class="mb-3">
                <BCol md="4">
                  <label class="form-label">Discount (from promo)</label>
                  <input :value="discountLabel" type="text" class="form-control" readonly disabled />
                </BCol>
                <BCol md="4">
                  <label class="form-label">Min order (from promo)</label>
                  <input :value="selectedPromo ? (selectedPromo.min_order_value > 0 ? selectedPromo.min_order_value : '—') : '—'" type="text" class="form-control" readonly disabled />
                </BCol>
                <BCol md="4">
                  <label class="form-label">Promo code</label>
                  <input :value="selectedPromo?.code || '—'" type="text" class="form-control" readonly disabled />
                </BCol>
              </BRow>

              <BRow class="mb-4">
                <BCol md="6">
                  <label class="form-label">Display starts at</label>
                  <input v-model="form.starts_at" type="datetime-local" class="form-control" @input="onScheduleInput" />
                  <div v-if="errors.starts_at" class="invalid-feedback d-block">{{ errors.starts_at[0] }}</div>
                </BCol>
                <BCol md="6">
                  <label class="form-label">Display ends at</label>
                  <input v-model="form.ends_at" type="datetime-local" class="form-control" @input="onScheduleInput" />
                  <div v-if="errors.ends_at" class="invalid-feedback d-block">{{ errors.ends_at[0] }}</div>
                </BCol>
              </BRow>

              <div class="d-flex gap-2">
                <BButton type="submit" variant="primary" :disabled="loading || !availablePromos.length">
                  <span v-if="loading" class="spinner-border spinner-border-sm me-1"></span>
                  {{ isEdit ? 'Update' : 'Create' }} Offer
                </BButton>
                <Link href="/pharmacy-delivery/admin/store-offers">
                  <BButton variant="light">Cancel</BButton>
                </Link>
              </div>
            </form>
          </BCardBody>
        </BCard>
      </BCol>
    </BRow>
  </Layout>
</template>
