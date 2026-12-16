<script>
import { Link, Head, useForm, router } from '@inertiajs/vue3';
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

        const isModalOpen = ref(false);
        const selectedRequest = ref(null);
        const actionReason = ref('');
        const dailyRemarks = ref({});
        const editingDateId = ref(null);
        const newSubmissionDate = ref({});
        const showNotificationSettings = ref(false);
        const notificationSettings = ref({
            notification_time_1: '09:00',
            notification_time_2: '15:00',
            notification_time_3: '20:00',
            is_active: true
        });

        const dismissMessage = () => {
            successMessage.value = "";
            alertMessage.value = "";
        };

        // ✅ Fetch Data (main list)
        const fetchDatas = async (page = 1) => {
            try {
                const params = filter.data();
                params.search = searchTerm.value;
                params.page = page;
                params.user_type = props.user_type;
                const response = await axios.get(`/driver-banner-promotion/list`, { params });
                results.value = response.data.results;
                paginator.value = response.data.paginator;
            } catch (error) {
                console.error(t('error_fetching_banner_promotions'), error);
            }
        };

        const handlePageChanged = async (page) => {
            localStorage.setItem("driver-banner-promotion/list", page);
            fetchDatas(page);
        };

        const SerialNumber = (index) => {
            return ((paginator.value.current_page - 1) * paginator.value.per_page) + index + 1;
        };

        // ✅ Approve / Reject entire promotion (legacy)
        const updateStatus = async (id, status) => {
            try {
                const response = await axios.post(`/driver-banner-promotion/update-status`, {
                    id,
                    status,
                    admin_remarks: actionReason.value
                });
                Swal.fire("Success", response.data.message, "success");
                fetchDatas();
                closeModal();
            } catch (error) {
                Swal.fire("Error", "Something went wrong", "error");
            }
        };

        // ✅ NEW: Approve / Reject daily banner
        const updateDailyBannerStatus = async (detailId, status, index) => {
            try {
                const remarks = dailyRemarks.value[detailId] || '';
                const response = await axios.post(`/driver-banner-promotion/update-daily-status`, {
                    detail_id: detailId,
                    status,
                    admin_remarks: remarks
                });
                Swal.fire("Success", response.data.message, "success");

                // Update the local detail status immediately
                if (selectedRequest.value && selectedRequest.value.details[index]) {
                    selectedRequest.value.details[index].status = status;
                    selectedRequest.value.details[index].admin_remarks = remarks;
                }

                // Refresh the data to get updated statistics
                fetchDatas();
            } catch (error) {
                Swal.fire("Error", error.response?.data?.message || "Something went wrong", "error");
            }
        };

        // ✅ NEW: Edit submission date for testing
        const startEditingDate = (detailId, currentDate) => {
            editingDateId.value = detailId;
            newSubmissionDate.value[detailId] = currentDate;
        };

        const cancelEditingDate = (detailId) => {
            editingDateId.value = null;
            delete newSubmissionDate.value[detailId];
        };

        const saveSubmissionDate = async (detailId, index) => {
            try {
                const response = await axios.post(`/driver-banner-promotion/edit-submission-date`, {
                    detail_id: detailId,
                    submission_date: newSubmissionDate.value[detailId]
                });
                Swal.fire("Success", response.data.message, "success");

                // Update local data
                if (selectedRequest.value && selectedRequest.value.details[index]) {
                    selectedRequest.value.details[index].submission_date = newSubmissionDate.value[detailId];
                }

                editingDateId.value = null;
                fetchDatas();
            } catch (error) {
                Swal.fire("Error", error.response?.data?.message || "Something went wrong", "error");
            }
        };

        // ✅ Notification Settings Management
        const fetchNotificationSettings = async () => {
            try {
                const response = await axios.get('/driver-banner-promotion/notification-settings');
                if (response.data.success && response.data.data) {
                    const settings = response.data.data;
                    notificationSettings.value = {
                        notification_time_1: settings.notification_time_1.substring(0, 5),
                        notification_time_2: settings.notification_time_2.substring(0, 5),
                        notification_time_3: settings.notification_time_3.substring(0, 5),
                        is_active: settings.is_active
                    };
                }
            } catch (error) {
                console.error("Error fetching notification settings:", error);
            }
        };

        const openNotificationSettings = () => {
            fetchNotificationSettings();
            showNotificationSettings.value = true;
        };

        const closeNotificationSettings = () => {
            showNotificationSettings.value = false;
        };

        const saveNotificationSettings = async () => {
            try {
                const response = await axios.post('/driver-banner-promotion/notification-settings', notificationSettings.value);
                Swal.fire("Success", response.data.message, "success");
                closeNotificationSettings();
            } catch (error) {
                Swal.fire("Error", error.response?.data?.message || "Something went wrong", "error");
            }
        };

        // Helper function to get status badge variant
        const getStatusBadgeVariant = (status) => {
            const variants = {
                'approved': 'success',
                'pending': 'warning',
                'rejected': 'danger'
            };
            return variants[status] || 'secondary';
        };

        const viewProfile = (result) => {
            let url = '';
            if (result.owner_id) {
                url = `/manage-owners/view-profile/${result.owner_id}`;
            } else {
                url = `/approved-drivers/view-profile/${result.driver_id}`;
            }
            router.get(url);
        };

        // ✅ Modal open — use already attached details
        const openModal = (request) => {
            selectedRequest.value = request;
            actionReason.value = request.admin_remarks || '';
            dailyRemarks.value = {};

            // Pre-populate existing remarks for each detail
            if (request.details) {
                request.details.forEach(detail => {
                    dailyRemarks.value[detail.id] = detail.admin_remarks || '';
                });
            }

            isModalOpen.value = true;
        };

        const closeModal = () => {
            isModalOpen.value = false;
            selectedRequest.value = null;
            actionReason.value = '';
            dailyRemarks.value = {};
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
            updateDailyBannerStatus,
            getStatusBadgeVariant,
            actionReason,
            dailyRemarks,
            editingDateId,
            newSubmissionDate,
            startEditingDate,
            cancelEditingDate,
            saveSubmissionDate,
            showNotificationSettings,
            notificationSettings,
            openNotificationSettings,
            closeNotificationSettings,
            saveNotificationSettings,
        };
    },
    mounted() {
        this.fetchDatas();
        const savedPage = localStorage.getItem("driver-banner-promotion/list");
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
        <Head title="Driver Banner Promotion" />
        <PageHeader title="Driver Banner Promotion" pageTitle="Driver Banner Promotion" />

        <BRow>
            <BCol lg="12">
                <BCard no-body>
                    <BCardHeader class="border-bottom">
                        <div class="d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">{{ $t("banner_promotions") }}</h5>
                            <button class="btn btn-sm btn-primary" @click="openNotificationSettings">
                                <i class="bx bx-bell"></i> {{ $t("notification_settings") }}
                            </button>
                        </div>
                    </BCardHeader>
                    <BCardBody>
                        <div class="table-responsive">
                            <table class="table align-middle table-nowrap">
                                <thead class="table-active">
                                    <tr>
                                        <th>#</th>
                                        <th>{{ $t("date") }}</th>
                                        <th>{{ $t("name") }}</th>
                                        <th>{{ $t("mobile_number") }}</th>
                                        <th>{{ $t("bonus_amount") }}</th>
                                        <th>{{ $t("Driver_Plan") }}</th>
                                        <th>{{ $t("banners_uploaded") }}</th>
                                        <th>{{ $t("status") }}</th>
                                        <th>{{ $t("action") }}</th>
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
                                        <td>{{ result.bonus_amount }}</td>
                                        <td>
                                            <BBadge variant="info">{{ result.banner_promotion_plan }}</BBadge>
                                        </td>
                                        <td>
                                            <div v-if="result.statistics">
                                                <span class="badge bg-primary">{{ result.statistics.total_submissions }}</span>
                                                <small class="d-block text-muted mt-1">
                                                    <span class="text-success">✓{{ result.statistics.approved_count }}</span> /
                                                    <span class="text-warning">⏳{{ result.statistics.pending_count }}</span> /
                                                    <span class="text-danger">✗{{ result.statistics.rejected_count }}</span>
                                                </small>
                                            </div>
                                            <span v-else>-</span>
                                        </td>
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
                                        <td colspan="9" class="text-center">
                                            <h5>{{ $t("no_data_found") }}</h5>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <Pagination :paginator="paginator" @page-changed="handlePageChanged" />
                    </BCardBody>
                </BCard>
            </BCol>
        </BRow>

        <!-- ✅ Modal (Popup) -->
        <BModal
            v-model="isModalOpen"
            size="lg"
            hide-footer
            scrollable
            centered
        >
            <template #modal-title>
                {{ $t("banner_promotion_details") }}
            </template>

            <div v-if="selectedRequest">
                <!-- Header Info -->
                <div class="d-flex justify-content-between mb-2">
                    <div>
                        <p><strong>{{ $t("name") }}:</strong> {{ selectedRequest.name }}</p>
                        <p><strong>{{ $t("mobile_number") }}:</strong> {{ selectedRequest.mobile }}</p>
                        <p>
                            <strong>{{ $t("status") }}:</strong>
                            <BBadge :variant="selectedRequest.status === 'approved' ? 'success' : selectedRequest.status === 'pending' ? 'warning' : 'danger'">
                                {{ selectedRequest.status }}
                            </BBadge>
                        </p>
                    </div>
                    <div>
                        <p><strong>{{ $t("bonus_amount") }}:</strong> {{ selectedRequest.bonus_amount }}</p>
                        <p><strong>{{ $t("created_at") }}:</strong> {{ selectedRequest.created_at }}</p>
                    </div>
                </div>

                <!-- Admin Remarks -->
                <div class="mb-3">
                    <label for="reason" class="form-label">{{ $t("admin_remarks") }}</label>
                    <textarea v-model="actionReason" id="reason" rows="3" class="form-control" placeholder="Enter Admin Remarks"></textarea>
                </div>

                <!-- Action Buttons -->
                <div class="mt-3 text-center">
                    <button
                        v-if="selectedRequest.status !== 'approved'"
                        class="btn btn-success me-2"
                        @click="updateStatus(selectedRequest.id, 'approved')"
                    >
                        <i class="bx bx-check"></i> {{ $t("approve") }}
                    </button>
                    <button
                        v-if="selectedRequest.status !== 'rejected'"
                        class="btn btn-danger me-2"
                        @click="updateStatus(selectedRequest.id, 'rejected')"
                    >
                        <i class="bx bx-x"></i> {{ $t("reject") }}
                    </button>
                    <button
                        v-if="selectedRequest.status !== 'pending'"
                        class="btn btn-warning me-2"
                        @click="updateStatus(selectedRequest.id, 'pending')"
                    >
                        <i class="bx bx-reset"></i> {{ $t("reset_to_pending") }}
                    </button>
                    <button class="btn btn-secondary" @click="closeModal">
                        {{ $t("close") }}
                    </button>
                </div>

                <!-- ✅ Statistics Section -->
                <div v-if="selectedRequest.statistics" class="alert alert-info mt-4">
                    <h6 class="mb-3">{{ $t("promotion_progress") }}</h6>
                    <div class="row">
                        <div class="col-md-3">
                            <p class="mb-1"><strong>{{ $t("total_submissions") }}:</strong></p>
                            <h4>{{ selectedRequest.statistics.total_submissions }}</h4>
                        </div>
                        <div class="col-md-3">
                            <p class="mb-1"><strong>{{ $t("approved") }}:</strong></p>
                            <h4 class="text-success">{{ selectedRequest.statistics.approved_count }}</h4>
                        </div>
                        <div class="col-md-3">
                            <p class="mb-1"><strong>{{ $t("pending") }}:</strong></p>
                            <h4 class="text-warning">{{ selectedRequest.statistics.pending_count }}</h4>
                        </div>
                        <div class="col-md-3">
                            <p class="mb-1"><strong>{{ $t("rejected") }}:</strong></p>
                            <h4 class="text-danger">{{ selectedRequest.statistics.rejected_count }}</h4>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="d-flex justify-content-between mb-1">
                            <span>{{ $t("progress") }}: {{ selectedRequest.statistics.approved_count }} / {{ selectedRequest.statistics.required_days }} {{ $t("days") }}</span>
                            <span>{{ selectedRequest.statistics.progress_percentage }}%</span>
                        </div>
                        <div class="progress" style="height: 25px;">
                            <div
                                class="progress-bar bg-success"
                                role="progressbar"
                                :style="{ width: selectedRequest.statistics.progress_percentage + '%' }"
                                :aria-valuenow="selectedRequest.statistics.progress_percentage"
                                aria-valuemin="0"
                                aria-valuemax="100"
                            >
                                {{ selectedRequest.statistics.progress_percentage }}%
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ✅ Daily Banner Submissions Table -->
                <div class="mt-4">
                    <h5>{{ $t("daily_banner_submissions") }}</h5>
                    <div class="table-responsive border rounded">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>#</th>
                                    <th>{{ $t("submission_date") }}</th>
                                    <th>{{ $t("image") }}</th>
                                    <th>{{ $t("status") }}</th>
                                    <th>{{ $t("admin_remarks") }}</th>
                                    <th>{{ $t("action") }}</th>
                                </tr>
                            </thead>
                            <tbody v-if="selectedRequest.details && selectedRequest.details.length > 0">
                                <tr v-for="(detail, index) in selectedRequest.details" :key="detail.id">
                                    <td>{{ index + 1 }}</td>
                                    <td>
                                        <div v-if="editingDateId === detail.id">
                                            <input
                                                type="date"
                                                v-model="newSubmissionDate[detail.id]"
                                                class="form-control form-control-sm mb-1"
                                            />
                                            <button
                                                class="btn btn-xs btn-success me-1"
                                                @click="saveSubmissionDate(detail.id, index)"
                                            >
                                                <i class="bx bx-check"></i> Save
                                            </button>
                                            <button
                                                class="btn btn-xs btn-secondary"
                                                @click="cancelEditingDate(detail.id)"
                                            >
                                                <i class="bx bx-x"></i> Cancel
                                            </button>
                                        </div>
                                        <div v-else>
                                            <strong>{{ detail.submission_date || 'N/A' }}</strong>
                                            <button
                                                class="btn btn-xs btn-link p-0 ms-2"
                                                @click="startEditingDate(detail.id, detail.submission_date)"
                                                title="Edit date for testing"
                                            >
                                                <i class="bx bx-edit-alt"></i>
                                            </button>
                                            <br>
                                            <small class="text-muted">{{ detail.created_at }}</small>
                                        </div>
                                    </td>
                                    <td>
                                        <img
                                            :src="detail.image_url"
                                            alt="Banner"
                                            class="img-thumbnail cursor-pointer"
                                            style="height:80px; width:auto;"
                                            @click="window.open(detail.image_url, '_blank')"
                                        >
                                    </td>
                                    <td>
                                        <BBadge :variant="getStatusBadgeVariant(detail.status)">
                                            {{ detail.status }}
                                        </BBadge>
                                    </td>
                                    <td>
                                        <textarea
                                            v-model="dailyRemarks[detail.id]"
                                            class="form-control form-control-sm"
                                            rows="2"
                                            :placeholder="$t('enter_remarks')"
                                            :disabled="detail.status !== 'pending'"
                                        ></textarea>
                                        <small v-if="detail.admin_remarks" class="text-muted d-block mt-1">
                                            {{ $t("previous") }}: {{ detail.admin_remarks }}
                                        </small>
                                    </td>
                                    <td>
                                        <div class="btn-group-vertical btn-group-sm">
                                            <button
                                                v-if="detail.status !== 'approved'"
                                                class="btn btn-sm btn-success mb-1"
                                                @click="updateDailyBannerStatus(detail.id, 'approved', index)"
                                            >
                                                <i class="bx bx-check"></i> {{ $t("approve") }}
                                            </button>
                                            <button
                                                v-if="detail.status !== 'rejected'"
                                                class="btn btn-sm btn-danger mb-1"
                                                @click="updateDailyBannerStatus(detail.id, 'rejected', index)"
                                            >
                                                <i class="bx bx-x"></i> {{ $t("reject") }}
                                            </button>
                                            <button
                                                v-if="detail.status !== 'pending'"
                                                class="btn btn-sm btn-warning"
                                                @click="updateDailyBannerStatus(detail.id, 'pending', index)"
                                            >
                                                <i class="bx bx-reset"></i> {{ $t("reset_to_pending") }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            <tbody v-else>
                                <tr>
                                    <td colspan="6" class="text-center">{{ $t("no_banners_uploaded") }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </BModal>

        <!-- ✅ Notification Settings Modal -->
        <BModal
            v-model="showNotificationSettings"
            size="md"
            hide-footer
            centered
        >
            <template #modal-title>
                <i class="bx bx-bell"></i> {{ $t("notification_settings") }}
            </template>

            <div>
                <p class="text-muted">{{ $t("configure_times_to_send_banner_upload_reminders") }}</p>

                <div class="mb-3">
                    <label class="form-label">
                        <i class="bx bx-time-five"></i> {{ $t("first_notification_time") }}
                    </label>
                    <input
                        type="time"
                        v-model="notificationSettings.notification_time_1"
                        class="form-control"
                    />
                </div>

                <div class="mb-3">
                    <label class="form-label">
                        <i class="bx bx-time-five"></i> {{ $t("second_notification_time") }}
                    </label>
                    <input
                        type="time"
                        v-model="notificationSettings.notification_time_2"
                        class="form-control"
                    />
                </div>

                <div class="mb-3">
                    <label class="form-label">
                        <i class="bx bx-time-five"></i> {{ $t("third_notification_time") }}
                    </label>
                    <input
                        type="time"
                        v-model="notificationSettings.notification_time_3"
                        class="form-control"
                    />
                </div>

                <div class="mb-3 form-check form-switch">
                    <input
                        type="checkbox"
                        v-model="notificationSettings.is_active"
                        class="form-check-input"
                        id="notificationActive"
                    />
                    <label class="form-check-label" for="notificationActive">
                        {{ $t("enable_automatic_notifications") }}
                    </label>
                </div>

                <div class="alert alert-info">
                    <small>
                        <i class="bx bx-info-circle"></i>
                        {{ $t("notifications_sent_three_times_daily") }}
                    </small>
                </div>

                <div class="text-end mt-3">
                    <button class="btn btn-secondary me-2" @click="closeNotificationSettings">
                        {{ $t("cancel") }}
                    </button>
                    <button class="btn btn-primary" @click="saveNotificationSettings">
                        <i class="bx bx-save"></i> {{ $t("save_settings") }}
                    </button>
                </div>
            </div>
        </BModal>
    </Layout>
</template>

