<script>
import { Head, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, computed } from 'vue';
import axios from 'axios';

export default {
  components: { Layout, PageHeader, Head },
  props: {
    owner: Object,
    countries: Array,
    default_country_id: Number,
    default_dial_code: String,
    default_flag: String,
    app_for: String,
  },
  setup(props) {
    const form = ref({
      name: props.owner?.user?.name || props.owner?.owner_name || '',
      email: props.owner?.user?.email || props.owner?.email || '',
      mobile: props.owner?.user?.mobile || props.owner?.mobile || '',
      password: '',
      country: props.owner?.user?.country || props.default_country_id,
      company_name: props.owner?.company_name || '',
    });
    const errors = ref({});
    const successMessage = ref('');
    const alertMessage = ref('');
    const searchQuery = ref('');
    const selectedCountry = ref(
      props.countries?.find((c) => c.id === form.value.country) || {
        dial_code: props.default_dial_code,
        flag: props.default_flag,
      }
    );

    const filteredCountries = computed(() =>
      (props.countries || []).filter((c) =>
        c.name?.toLowerCase().includes(searchQuery.value.toLowerCase())
      )
    );

    const selectCountry = (country) => {
      selectedCountry.value = country;
      form.value.country = country.id;
    };

    const handleSubmit = async () => {
      errors.value = {};
      if (!props.owner && !form.value.password) {
        errors.value.password = ['Password is required.'];
        return;
      }
      try {
        const url = props.owner?.id
          ? `/food-delivery/admin/store-owners/update/${props.owner.id}`
          : '/food-delivery/admin/store-owners/store';
        const payload = { ...form.value };
        if (props.owner && !payload.password) delete payload.password;
        const response = await axios.post(url, payload);
        if (response.status === 201) {
          successMessage.value = response.data.successMessage;
          setTimeout(() => router.get('/food-delivery/admin/store-owners'), 800);
        }
      } catch (error) {
        if (error.response?.status === 403) {
          alertMessage.value = error.response.data.alertMessage || 'Not authorised.';
        } else if (error.response?.status === 422) {
          errors.value = error.response.data.errors || {};
        } else {
          alertMessage.value = 'Failed to save store owner.';
        }
      }
    };

    return {
      form, errors, successMessage, alertMessage, searchQuery, selectedCountry, filteredCountries, selectCountry, handleSubmit,
    };
  },
};
</script>

<template>
  <Layout>
    <Head :title="owner ? 'Edit Store Owner' : 'Add Store Owner'" />
    <PageHeader
      :title="owner ? 'Edit Store Owner' : 'Add Store Owner'"
      pageTitle="Store Owners"
      pageLink="/food-delivery/admin/store-owners"
    />

    <BCard>
      <BCardBody>
        <form @submit.prevent="handleSubmit">
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label">Name <span class="text-danger">*</span></label>
              <input v-model="form.name" type="text" class="form-control" />
              <span v-for="(e, i) in errors.name || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Company name</label>
              <input v-model="form.company_name" type="text" class="form-control" />
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Email</label>
              <input v-model="form.email" type="email" class="form-control" />
              <span v-for="(e, i) in errors.email || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Mobile <span class="text-danger">*</span></label>
              <div class="input-group" data-input-flag>
                <button class="btn btn-light border dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                  <img
                    v-if="selectedCountry?.flag"
                    :src="selectedCountry.flag"
                    alt="flag"
                    height="20"
                    class="country-flagimg rounded"
                  />
                  <span class="ms-2 country-codeno">{{ selectedCountry?.dial_code }}</span>
                </button>
                <input v-model="form.mobile" type="text" class="form-control rounded-end flag-input" placeholder="Enter number" />
                <div class="dropdown-menu w-100">
                  <div class="p-2 px-3 pt-1 searchlist-input">
                    <input
                      v-model="searchQuery"
                      type="text"
                      class="form-control form-control-sm border search-countryList"
                      placeholder="Search country name or code"
                    />
                  </div>
                  <ul class="list-unstyled dropdown-menu-list mb-0" style="max-height: 200px; overflow-y: auto;">
                    <li v-for="country in filteredCountries" :key="country.id">
                      <a href="#" class="dropdown-item notify-item language py-2" @click.prevent="selectCountry(country)">
                        <img :src="country.flag" alt="flag" class="me-2 rounded" height="18" />
                        <span class="align-middle">{{ country.name }} {{ country.dial_code }}</span>
                      </a>
                    </li>
                  </ul>
                </div>
              </div>
              <span v-for="(e, i) in errors.mobile || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label">Password <span v-if="!owner" class="text-danger">*</span></label>
              <input v-model="form.password" type="password" class="form-control" :placeholder="owner ? 'Leave blank to keep current' : ''" />
              <span v-for="(e, i) in errors.password || []" :key="i" class="text-danger">{{ e }}</span>
            </div>
            <div class="col-12 text-end">
              <button type="submit" class="btn btn-primary">{{ owner ? 'Update' : 'Save' }}</button>
            </div>
          </div>
        </form>
      </BCardBody>
    </BCard>

    <div v-if="successMessage" class="custom-alert alert alert-success">{{ successMessage }}</div>
    <div v-if="alertMessage" class="custom-alert alert alert-danger">{{ alertMessage }}</div>
  </Layout>
</template>

<style scoped>
.custom-alert { position: fixed; top: 90px; right: 20px; z-index: 1050; max-width: 500px; }
</style>
