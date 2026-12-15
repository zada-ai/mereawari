<script>
import PharmacyStorePortalLayout from '../../../Components/PharmacyStorePortalLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import axios from 'axios';
import SpFormPageTemplate from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormPageTemplate.vue';
import SpFormField from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormField.vue';
import SpFormActions from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpFormActions.vue';
import SpButton from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpButton.vue';
import SpSwitch from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSwitch.vue';
import SpCard from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpCard.vue';
import SpAlert from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpAlert.vue';

function toDatetimeLocal(value) {
  if (!value) return '';
  return String(value).replace(' ', 'T').slice(0, 16);
}

export default {
  components: {
    PharmacyStorePortalLayout, Head, Link,
    SpFormPageTemplate, SpFormField, SpFormActions, SpButton, SpSwitch, SpCard, SpAlert,
  },
  props: {
    offer: { type: Object, default: null },
    promos: { type: Array, default: () => [] },
    storePortal: Object,
    app_for: String,
  },
  setup(props) {
    const isEdit = computed(() => !!props.offer);
    const BASE = '/pharmacy-delivery/store/offers';
    const form = ref({
      pharmacy_promo_code_id: props.offer?.pharmacy_promo_code_id ?? '',
      title: props.offer?.title ?? '',
      description: props.offer?.description ?? '',
      discount_type: props.offer?.discount_type ?? 'percentage',
      discount_value: props.offer?.discount_value ?? '',
      min_order_value: props.offer?.min_order_value ?? '',
      starts_at: toDatetimeLocal(props.offer?.starts_at),
      ends_at: toDatetimeLocal(props.offer?.ends_at),
      active: props.offer?.active ?? true,
    });
    const errors = ref({});
    const loading = ref(false);
    const scheduleTouched = ref(isEdit.value);

    const selectedPromo = computed(() =>
      props.promos.find((p) => String(p.id) === String(form.value.pharmacy_promo_code_id)) || null
    );

    const applyPromoFields = (promo, { hydrateSchedule }) => {
      if (!promo) return;
      form.value.discount_type = promo.type === 'flat' ? 'flat' : 'percentage';
      form.value.discount_value = promo.value;
      form.value.min_order_value = promo.min_order_value ?? 0;
      if (hydrateSchedule) {
        form.value.starts_at = promo.starts_at || '';
        form.value.ends_at = promo.ends_at || '';
      }
    };

    watch(
      () => form.value.pharmacy_promo_code_id,
      (id) => {
        const promo = props.promos.find((p) => String(p.id) === String(id));
        applyPromoFields(promo, { hydrateSchedule: !scheduleTouched.value });
      }
    );

    const onScheduleInput = () => {
      scheduleTouched.value = true;
    };

    const submit = async () => {
      loading.value = true;
      errors.value = {};
      try {
        const url = isEdit.value ? `${BASE}/update/${props.offer.id}` : `${BASE}/store`;
        const payload = {
          pharmacy_promo_code_id: form.value.pharmacy_promo_code_id,
          title: form.value.title,
          description: form.value.description,
          active: form.value.active ? 1 : 0,
          starts_at: form.value.starts_at || null,
          ends_at: form.value.ends_at || null,
        };
        await axios.post(url, payload);
        setTimeout(() => router.get(BASE), 800);
      } catch (e) {
        errors.value = e.response?.data?.errors || {};
      } finally {
        loading.value = false;
      }
    };

    const discountLabel = computed(() => {
      if (!selectedPromo.value) return '—';
      return selectedPromo.value.type === 'percentage'
        ? `${selectedPromo.value.value}%`
        : `₹${selectedPromo.value.value}`;
    });

    return {
      isEdit, form, errors, loading, submit, selectedPromo, discountLabel, onScheduleInput,
    };
  },
};
</script>

<template>
  <PharmacyStorePortalLayout :title="isEdit ? 'Edit Offer' : 'New Offer'" :storePortal="storePortal" :app_for="app_for">
    <Head :title="isEdit ? 'Edit Offer' : 'New Offer'" />
    <SpFormPageTemplate :title="isEdit ? 'Edit offer' : 'Create offer'" @submit="submit">
      <template #actions>
        <Link href="/pharmacy-delivery/store/offers" class="sp-btn sp-btn--secondary sp-btn--sm">Back to offers</Link>
      </template>

      <SpAlert v-if="!promos.length" variant="warning" title="Promo code required" class="mb-3">
        Create a promo code first, then link it to this offer.
        <Link href="/pharmacy-delivery/store/promo-codes/create" class="sp-link ms-1">Create promo code</Link>
      </SpAlert>

      <SpCard>
        <div class="row g-3">
          <div class="col-12">
            <SpFormField label="Linked promo code" required :error="errors.pharmacy_promo_code_id?.[0]">
              <select v-model="form.pharmacy_promo_code_id" class="sp-select" required :disabled="!promos.length">
                <option value="" disabled>Select a promo code…</option>
                <option v-for="promo in promos" :key="promo.id" :value="promo.id">
                  {{ promo.code }}
                  — {{ promo.type === 'percentage' ? `${promo.value}%` : `₹${promo.value}` }}
                  <template v-if="!promo.active"> (inactive)</template>
                </option>
              </select>
            </SpFormField>
            <p class="sp-caption mb-0 mt-1">
              Customers must apply this code at checkout. Discount terms come from the promo.
            </p>
          </div>

          <div class="col-md-8">
            <SpFormField label="Title" required :error="errors.title?.[0]">
              <input v-model="form.title" type="text" class="sp-input" required />
            </SpFormField>
          </div>
          <div class="col-md-4 d-flex align-items-end">
            <SpSwitch v-model="form.active" label="Active" />
          </div>
          <div class="col-12">
            <SpFormField label="Description">
              <textarea v-model="form.description" class="sp-input" rows="2" />
            </SpFormField>
          </div>

          <div class="col-md-4">
            <SpFormField label="Discount (from promo)">
              <input :value="discountLabel" type="text" class="sp-input" readonly disabled />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Min order (from promo)">
              <input
                :value="selectedPromo ? (selectedPromo.min_order_value > 0 ? selectedPromo.min_order_value : '—') : '—'"
                type="text"
                class="sp-input"
                readonly
                disabled
              />
            </SpFormField>
          </div>
          <div class="col-md-4">
            <SpFormField label="Promo code">
              <input :value="selectedPromo?.code || '—'" type="text" class="sp-input" readonly disabled />
            </SpFormField>
          </div>

          <div class="col-md-6">
            <SpFormField label="Display starts at" :error="errors.starts_at?.[0]">
              <input v-model="form.starts_at" type="datetime-local" class="sp-input" @input="onScheduleInput" />
            </SpFormField>
          </div>
          <div class="col-md-6">
            <SpFormField label="Display ends at" :error="errors.ends_at?.[0]">
              <input v-model="form.ends_at" type="datetime-local" class="sp-input" @input="onScheduleInput" />
            </SpFormField>
          </div>
        </div>
      </SpCard>

      <SpFormActions>
        <SpButton type="submit" variant="primary" size="sm" :disabled="loading || !promos.length">
          {{ loading ? 'Saving…' : 'Save offer' }}
        </SpButton>
        <Link href="/pharmacy-delivery/store/offers" class="sp-btn sp-btn--secondary sp-btn--sm">Cancel</Link>
      </SpFormActions>
    </SpFormPageTemplate>
  </PharmacyStorePortalLayout>
</template>
