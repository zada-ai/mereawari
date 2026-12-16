<script>
import { Link, Head, useForm,router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Pagination from "@/Components/Pagination.vue";
import Swal from "sweetalert2";
import { ref } from "vue";
import axios from "axios";
import Multiselect from "@vueform/multiselect";
import flatPickr from "vue-flatpickr-component";
import { useI18n } from 'vue-i18n';

export default {
    components: {
        Layout,
        PageHeader,
        Head,
        Pagination,
        Multiselect,
        flatPickr,
        Link,
    },
    props: {
        successMessage: String,
        alertMessage: String,
        app_for: String,
        user_type: String,
    },
    setup(props) {
        const { t } = useI18n();
        const searchTerm = ref("");
        const filter = useForm({ all: "", limit: 10 });
        const results = ref([]);
        const paginator = ref({});
        const paginatorOption = ref([10, 25, 50, 100, 200, 500]);
        const successMessage = ref(props.successMessage || '');
        const alertMessage = ref(props.alertMessage || '');

        // ✅ Modal states
        const isModalOpen = ref(false);
        const selectedRequest = ref(null);
        const actionReason = ref(''); 
        const additionalConment = ref(''); 

        const dismissMessage = () => {
            successMessage.value = "";
            alertMessage.value = "";
        };

        const fetchDatas = async (page = 1) => {
            try {
                const params = filter.data();
                params.search = searchTerm.value;
                params.page = page;
                params.user_type = props.user_type;
                const response = await axios.get(`/recharge-request-drivers/list`, { params });
                results.value = response.data.results;
                paginator.value = response.data.paginator;
            } catch (error) {
                console.error(t('error_fetching_recharge_requests'), error);
            }
        };

        const handlePageChanged = async (page) => {
            localStorage.setItem("recharge-request/list", page);
            fetchDatas(page);
        };

        const SerialNumber = (index) => {
            return ((paginator.value.current_page - 1) * paginator.value.per_page) + index + 1;
        };

        // ✅ Approve/Reject API call
        const updateStatus = async (id, status) => {
            try {
                const response = await axios.post(`/recharge-request-drivers/update-status`, {
                    id,
                    status,
                    reason: actionReason.value   // send reason
                });
                Swal.fire("Success", response.data.message, "success");
                fetchDatas();
                closeModal();
            } catch (error) {
                Swal.fire("Error", "Something went wrong", "error");
            }
        };

        const viewProfile = async (result) => {
            let url = '';

            if (result.type === 'owners') {
                url = `/manage-owners/view-profile/${result.owner_id}`;
            } else if (result.type === 'user') {
                url = `/users/view-profile/${result.customer_id}`;
            } else {
                url = `/approved-drivers/view-profile/${result.driver_id}`;
            }
            router.get(url);
        };

 
        const openModal = (request) => {
            selectedRequest.value = request;
            actionReason.value = request.reason_for_approve_disapprove || ''; // preload
            additionalConment.value = request.additional_comment || ''; // preload
            isModalOpen.value = true;
        };

        const closeModal = () => {
            isModalOpen.value = false;
            selectedRequest.value = null;
            actionReason.value = ''; // reset on close
            additionalConment.value = ''; // reset on close
        };

        return {
            results,
            viewProfile,
            successMessage,
            alertMessage,
            dismissMessage,
            SerialNumber,
            paginator,
            fetchDatas,
            filter,
            handlePageChanged,
            paginatorOption,
            selectedRequest,
            isModalOpen,
            openModal,
            closeModal,
            updateStatus,
            additionalConment,
            actionReason   // ✅ keep as ref
        };
    },
    mounted() {
        this.fetchDatas();
        const savedPage = localStorage.getItem("recharge-request/list");
        if (savedPage) {
            this.handlePageChanged(Number(savedPage));
        } else {
            this.handlePageChanged(1);
        }
    },
};
</script>

<template>
    <Layout>
        <Head title="Recharge Requests" />
        <PageHeader title="Recharge Requests" pageTitle="Recharge Requests" />

        <BRow>
            <BCol lg="12">
                <BCard no-body>
                    <BCardBody>
                        <div class="table-responsive">
                            <table class="table align-middle table-nowrap">
                                <thead class="table-active">
                                    <tr>
                                        <th>#</th>
                                        <th>{{$t("date")}}</th>
                                        <th>{{$t("name")}}</th>
                                        <th>{{$t("mobile_number")}}</th>
                                        <th>{{$t("requested_amount")}}</th>
                                        <th>{{$t("status")}}</th>
                                        <th>{{$t("action")}}</th>
                                    </tr>
                                </thead>
                                <tbody v-if="results.length > 0">
                                    <tr v-for="(result, index) in results" :key="result.id">
                                        <td>{{ SerialNumber(index) }}</td>
                                        <td>{{ result.created_at }}</td>
                                        <td>
                                            <a href="#" @click.prevent="viewProfile(result)">
                                                {{ result.name }}
                                            </a>
                                        </td>
                                        <td>{{ result.mobile }}</td>
                                        <td>{{ result.amount }}</td>
                                        <td>
                                            <BBadge :variant="result.status === 'approved' ? 'success' : result.status === 'pending' ? 'warning' : 'danger'">
                                                {{ result.status }}
                                            </BBadge>
                                        </td>
                                        <td>
                                            <div class="dropdown">
                                                <a class="text-reset" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                                    <span class="text-muted fs-18"><i class="mdi mdi-dots-vertical"></i></span>
                                                </a>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li>
                                                        <a class="dropdown-item" href="javascript:void(0)" @click="openModal(result)">
                                                            <i class="bx bx-radio-circle-marked align-center text-muted me-2"></i>
                                                            {{ $t("view_in_details") }}
                                                        </a>
                                                    </li>
                                                </ul>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                                <tbody v-else>
                                    <tr>
                                        <td colspan="7" class="text-center">
                                            <h5>{{$t("no_data_found")}}</h5>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </BCardBody>
                </BCard>
            </BCol>
        </BRow>

        <!-- ✅ Modal -->
        <BModal
            v-model="isModalOpen"
            size="lg"
            hide-footer
            scrollable
            :no-enforce-focus="true"
            :no-body-scroll="true"
            centered
        >
            <template #modal-title>
                {{$t("recharge_request_details")}}
            </template>

            <div v-if="selectedRequest">
                <p><strong>{{$t("name")}}:</strong> {{ selectedRequest.name }}</p>
                <p><strong>{{$t("mobile_number")}}:</strong> {{ selectedRequest.mobile }}</p>
                <p><strong>{{$t("requested_amount")}}:</strong> {{ selectedRequest.amount }}</p>
                <p>
                    <strong>{{$t("status")}}:</strong>
                    <BBadge :variant="selectedRequest.status === 'approved' ? 'success' : selectedRequest.status === 'pending' ? 'warning' : 'danger'">
                        {{ selectedRequest.status }}
                    </BBadge>
                </p>

                <div class="text-center">
                    <img  
                        :src="selectedRequest.payment_receipt"  
                        alt="Receipt" 
                        class="img-fluid rounded border" 
                        style="max-height:400px;" 
                    />
                </div>

                   <!-- Reason textarea -->
                <div class="mb-3">
                    <label for="reason" class="form-label">Addition Comment from User</label>
                    <textarea 
                        v-model="additionalConment" 
                        id="reason" 
                        rows="3" 
                        class="form-control" 
                        disabled
                        placeholder="Enter Reason">
                    </textarea>
                </div>
                <!-- Reason textarea -->
                <div class="mb-3">
                    <label for="reason" class="form-label">{{$t("reason")}}</label>
                    <textarea 
                        v-model="actionReason" 
                        id="reason" 
                        rows="3" 
                        class="form-control" 
                        placeholder="Enter Reason"
                        
                        >
                    </textarea>
                </div>

                <!-- ✅ Buttons only if pending -->
                <div class="mt-3 text-center">
                    <button class="btn btn-success me-2" @click="updateStatus(selectedRequest.id, 'approved')">
                        {{$t("approve")}}
                    </button>
                    <button class="btn btn-danger" @click="updateStatus(selectedRequest.id, 'rejected')">
                        {{$t("reject")}}
                    </button>
                </div>

                <!-- Always show close -->
                <div class="mt-2 text-center">
                    <button class="btn btn-secondary" @click="closeModal">
                        {{$t("close")}}
                    </button>
                </div>
            </div>
        </BModal>
    </Layout>
</template>