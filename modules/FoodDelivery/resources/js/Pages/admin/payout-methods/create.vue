<script>
import { Head, Link, router } from '@inertiajs/vue3';
import Layout from '@/Layouts/main.vue';
import PageHeader from '@/Components/page-header.vue';
import { ref, reactive } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';
import { debounce } from 'lodash';

export default {
  components: { Layout, PageHeader, Head, Link },
  props: { app_for: String },
  setup(props) {
    const fields = ref([
      { id: Date.now(), input_field_name: '', placeholder: '', isRequired: false, method: '', input_field_type: 'text' },
    ]);
    const errors = reactive({});

    const addField = debounce(() => {
      fields.value.push({
        id: Date.now(),
        input_field_name: '',
        input_field_type: 'text',
        placeholder: '',
        isRequired: false,
        method: '',
      });
    }, 300);

    const removeField = (index) => fields.value.splice(index, 1);

    const validateFields = () => {
      let isValid = true;
      Object.keys(errors).forEach((k) => delete errors[k]);

      fields.value.forEach((field, index) => {
        if (!field.input_field_name) {
          errors[`input_field_name_${index}`] = 'Field name is required.';
          isValid = false;
        }
        if (!field.input_field_type) {
          errors[`input_field_type_${index}`] = 'Field type is required.';
          isValid = false;
        }
        if (!field.method) {
          errors.method = 'Method name is required.';
          isValid = false;
        }
      });

      return isValid;
    };

    const submitForm = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      if (!validateFields()) {
        Swal.fire('Error', 'Please fix the errors before submitting.', 'error');
        return;
      }

      try {
        await axios.post('/food-delivery/admin/payout-methods/store', {
          method: fields.value[0].method,
          fields: fields.value.map(({ method, ...field }) => field),
        });
        Swal.fire('Success', 'Payout method created.', 'success');
        router.get('/food-delivery/admin/payout-methods');
      } catch (e) {
        Swal.fire('Error', e.response?.data?.message || 'Create failed.', 'error');
      }
    };

    return { fields, errors, addField, removeField, submitForm };
  },
};
</script>

<template>
  <Layout>
    <Head title="Add Payout Method" />
    <PageHeader title="Add Payout Method" pageTitle="Store Payout Methods" pageLink="/food-delivery/admin/payout-methods" />

    <BCard>
      <BCardHeader class="border-0">
        <BButton variant="primary" @click="addField"><i class="ri-add-line me-1"></i> Add field</BButton>
      </BCardHeader>
      <BCardBody>
        <div class="row mb-3">
          <div class="col-sm-4">
            <label class="form-label">Method name</label>
            <input v-model="fields[0].method" type="text" class="form-control" placeholder="e.g. bank_transfer" />
            <span v-if="errors.method" class="text-danger small">{{ errors.method }}</span>
          </div>
        </div>

        <div
          v-for="(field, index) in fields"
          :key="field.id"
          class="row bg-light rounded p-3 mb-3 align-items-end"
        >
          <div class="col-12 text-end">
            <i v-if="fields.length > 1" class="bx bx-trash text-danger fs-22 btn" @click="removeField(index)"></i>
          </div>
          <div class="col-md-3">
            <label class="form-label">Field type</label>
            <select v-model="field.input_field_type" class="form-select">
              <option value="text">Text</option>
              <option value="number">Number</option>
              <option value="email">Email</option>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label">Field name</label>
            <input v-model="field.input_field_name" type="text" class="form-control" placeholder="account_number" />
            <span v-if="errors[`input_field_name_${index}`]" class="text-danger small">{{ errors[`input_field_name_${index}`] }}</span>
          </div>
          <div class="col-md-3">
            <label class="form-label">Placeholder</label>
            <input v-model="field.placeholder" type="text" class="form-control" />
          </div>
          <div class="col-md-3">
            <div class="form-check mt-4">
              <input v-model="field.isRequired" class="form-check-input" type="checkbox" />
              <label class="form-check-label">Required</label>
            </div>
          </div>
        </div>

        <BButton variant="primary" @click="submitForm">Save method</BButton>
        <Link href="/food-delivery/admin/payout-methods" class="btn btn-light ms-2">Cancel</Link>
      </BCardBody>
    </BCard>
  </Layout>
</template>
