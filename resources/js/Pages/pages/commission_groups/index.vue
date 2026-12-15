<script>
import { Head, useForm } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Swal from "sweetalert2";
import { ref, watch, onMounted } from "vue";
import axios from "axios";
import { mapGetters } from 'vuex';
import { layoutComputed } from "@/state/helpers";
import { useI18n } from 'vue-i18n';

export default {
    components: { Layout, PageHeader, Head },
    computed: {
        ...layoutComputed,
        ...mapGetters(['permissions']),
    },
    props: {
        app_for: String,
    },
    setup() {
        const { t } = useI18n();
        const form = useForm({
            name: '',
            commission_type: 1,
            commission_value: '',
        });
        const selectedGroup = ref(null);
        const groups = ref([]);
        const successMessage = ref('');
        const alertMessage = ref('');
        const perPage = ref(10);
        const currentPage = ref(1);
        const rows = ref(0);

        const fetchGroups = async () => {
            try {
                const response = await axios.get('/commission-groups/list', {
                    params: { page: currentPage.value, perPage: perPage.value },
                });
                groups.value = response.data.results;
                rows.value = response.data.paginator.total;
            } catch (error) {
                console.error(error);
            }
        };

        const flash = (success, alert) => {
            successMessage.value = success || '';
            alertMessage.value = alert || '';
            setTimeout(() => { successMessage.value = ''; alertMessage.value = ''; }, 3000);
        };

        const dismissMessage = () => { successMessage.value = ''; alertMessage.value = ''; };

        const resetForm = () => {
            form.reset();
            form.clearErrors();
            selectedGroup.value = null;
        };

        const editGroup = (group) => {
            selectedGroup.value = group;
            form.name = group.name;
            form.commission_type = group.commission_type;
            form.commission_value = group.commission_value;
            form.clearErrors();
        };

        const handleSubmit = async () => {
            const errors = {};
            if (!form.name) errors.name = t('required');
            if (form.commission_value === '' || form.commission_value === null) errors.commission_value = t('required');
            if (Object.keys(errors).length) {
                form.errors = errors;
                return;
            }
            try {
                const url = selectedGroup.value ? `/commission-groups/${selectedGroup.value.id}` : '/commission-groups';
                const response = await axios.post(url, form.data());
                flash(response.data.successMessage, response.data.alertMessage);
                resetForm();
                fetchGroups();
            } catch (error) {
                if (error.response && error.response.status === 422) {
                    form.errors = Object.fromEntries(
                        Object.entries(error.response.data.errors || {}).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v])
                    );
                } else if (error.response?.data?.alertMessage) {
                    flash('', error.response.data.alertMessage);
                } else {
                    console.error(error);
                }
            }
        };

        const hideError = (field) => { form.errors[field] = ''; };

        const deleteGroup = (group) => {
            Swal.fire({
                title: t('are_you_sure'),
                icon: "warning",
                showCancelButton: true,
                confirmButtonColor: "#34c38f",
                cancelButtonColor: "#f46a6a",
                confirmButtonText: t('yes'),
                cancelButtonText: t('cancel'),
            }).then(async (result) => {
                if (!result.isConfirmed) return;
                try {
                    const response = await axios.delete(`/commission-groups/${group.id}`);
                    flash(response.data.successMessage);
                    fetchGroups();
                } catch (error) {
                    Swal.fire(t('error'), error.response?.data?.alertMessage || '', 'error');
                }
            });
        };

        const toggleActive = async (group) => {
            try {
                await axios.post(`/commission-groups/update-status/${group.id}`, { status: !group.active });
                group.active = !group.active;
            } catch (error) {
                console.error(error);
            }
        };

        const formatRate = (group) =>
            group.commission_type == 1 ? `${group.commission_value}%` : `${group.commission_value}`;

        watch(currentPage, fetchGroups);
        onMounted(fetchGroups);

        return {
            form, groups, selectedGroup, successMessage, alertMessage, perPage, currentPage, rows,
            handleSubmit, resetForm, editGroup, deleteGroup, toggleActive, hideError, dismissMessage, formatRate,
        };
    },
};
</script>

<template>
    <Layout>
        <Head title="Commission Groups" />
        <PageHeader :title="$t('commission_groups')" :pageTitle="$t('commission_groups')" />
        <BRow>
            <BCol lg="12">
                <BCard no-body>
                    <BCardHeader class="border-0">
                        <form @submit.prevent="handleSubmit" @keydown="hideError">
                            <BRow>
                                <BCol md="4">
                                    <div class="form-group mt-3">
                                        <label class="form-label">{{ $t('name') }}<span class="text-danger">*</span></label>
                                        <input type="text" v-model="form.name" class="form-control"
                                            :class="{ 'is-invalid': form.errors.name }" @focus="hideError('name')" />
                                        <div v-if="form.errors.name" class="text-danger">{{ form.errors.name }}</div>
                                    </div>
                                </BCol>
                                <BCol md="3">
                                    <div class="form-group mt-3">
                                        <label class="form-label">{{ $t('commission_type') }}<span class="text-danger">*</span></label>
                                        <select v-model="form.commission_type" class="form-select">
                                            <option :value="1">{{ $t('percentage') }}</option>
                                            <option :value="2">{{ $t('fixed_amount') }}</option>
                                        </select>
                                    </div>
                                </BCol>
                                <BCol md="2">
                                    <div class="form-group mt-3">
                                        <label class="form-label">{{ $t('commission_value') }}<span class="text-danger">*</span></label>
                                        <input type="number" min="0" step="0.01" v-model="form.commission_value" class="form-control"
                                            :class="{ 'is-invalid': form.errors.commission_value }" @focus="hideError('commission_value')" />
                                        <div v-if="form.errors.commission_value" class="text-danger">{{ form.errors.commission_value }}</div>
                                    </div>
                                </BCol>
                                <BCol md="3">
                                    <div class="mt-4">
                                        <button type="submit" class="btn btn-success m-2 float-start"
                                            :disabled="app_for == 'demo' || !permissions.includes('edit-driver')">
                                            {{ selectedGroup ? $t('update') : $t('create') }}
                                        </button>
                                        <button v-if="selectedGroup" type="button" @click="resetForm" class="btn btn-secondary m-2 float-start">
                                            {{ $t('cancel') }}
                                        </button>
                                    </div>
                                </BCol>
                            </BRow>
                        </form>
                    </BCardHeader>
                </BCard>

                <BCard>
                    <BCardBody class="border border-dashed border-end-0 border-start-0">
                        <div class="table-responsive table-card mb-4">
                            <table class="table table-bordered align-middle table-nowrap mb-0 overflow-auto">
                                <thead class="table-light">
                                    <tr>
                                        <th>{{ $t('s_no') }}</th>
                                        <th>{{ $t('name') }}</th>
                                        <th>{{ $t('commission_value') }}</th>
                                        <th>{{ $t('drivers_count') }}</th>
                                        <th>{{ $t('status') }}</th>
                                        <th>{{ $t('action') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(group, index) in groups" :key="group.id">
                                        <td>{{ (currentPage - 1) * perPage + index + 1 }}</td>
                                        <td>{{ group.name }}</td>
                                        <td>{{ formatRate(group) }}</td>
                                        <td>{{ group.drivers_count }}</td>
                                        <td>
                                            <div class="form-check form-switch form-switch-lg" :class="{ 'form-switch-success': group.active }">
                                                <input class="form-check-input" type="checkbox" role="switch"
                                                    :disabled="!permissions.includes('edit-driver')"
                                                    @click.prevent="toggleActive(group)" :checked="group.active">
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex" v-if="permissions.includes('edit-driver')">
                                                <BButton @click.prevent="editGroup(group)" class="btn btn-soft-warning btn-sm m-2"
                                                    v-b-tooltip.hover :title="$t('edit')">
                                                    <i class='bx bxs-edit-alt bx-xs'></i>
                                                </BButton>
                                                <BButton @click.prevent="deleteGroup(group)" class="btn btn-soft-danger btn-sm m-2"
                                                    v-b-tooltip.hover :title="$t('delete')">
                                                    <i class='bx bx-trash bx-xs'></i>
                                                </BButton>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </BCardBody>
                </BCard>
            </BCol>
        </BRow>

        <div class="d-flex justify-content-sm-end">
            <b-pagination v-model="currentPage" :total-rows="rows" :per-page="perPage" align="right"></b-pagination>
        </div>

        <div v-if="successMessage" class="custom-alert alert alert-success alert-border-left fade show">
            <div class="alert-content">
                <i class="ri-notification-off-line me-3 align-middle"></i> <strong>Success</strong> - {{ successMessage }}
                <button type="button" class="btn-close btn-close-success" @click="dismissMessage"></button>
            </div>
        </div>
        <div v-if="alertMessage" class="custom-alert alert alert-danger alert-border-left fade show">
            <div class="alert-content">
                <i class="ri-notification-off-line me-3 align-middle"></i> <strong>Alert</strong> - {{ alertMessage }}
                <button type="button" class="btn-close btn-close-danger" @click="dismissMessage"></button>
            </div>
        </div>
    </Layout>
</template>

<style>
.custom-alert {
    max-width: 600px;
    float: right;
    position: fixed;
    top: 90px;
    right: 20px;
}
</style>
