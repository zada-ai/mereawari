<script>
import { Head, useForm } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Pagination from "@/Components/Pagination.vue";
import searchbar from "@/Components/widgets/searchbar.vue";
import axios from "axios";
import { ref } from "vue";
import { useI18n } from 'vue-i18n';
import { layoutComputed } from "@/state/helpers";
import { mapGetters } from 'vuex';
import { watch, onMounted, onUnmounted } from "vue";


export default {
    components: {
        Layout,
        Head,
        PageHeader,
        Pagination,
        searchbar,
    },
    props: {
        app_for: String,
    },
    setup(props) {
        const { t } = useI18n();
        const searchTerm = ref("");
        const filter = useForm({
            limit: 10,
        });
        const results = ref([]);
        const paginator = ref({});
        const paginatorOption = ref({});
        const pollingIntervalMs = ref(10000);
        const pollTimer = ref(null);
        const isFetching = ref(false);
        const currentPage = ref(1);

        const fetchSearch = async (value) => {
            searchTerm.value = value;
            await fetchResults(1);
            restartPolling();
        };

        const fetchResults = async (page = currentPage.value) => {
            if (isFetching.value) return;
            isFetching.value = true;
            try {
                const params = filter.data();
                params.search = searchTerm.value;
                params.page = page;
                const response = await axios.get(`/driver-availability/list`, { params });
                results.value = response.data.results;
                paginator.value = response.data.paginator;
                updatePaginatorOptions(paginator.value?.total);
                currentPage.value = page;
            } catch (error) {
                console.error("Error fetching results:", error);
            } finally {
                isFetching.value = false;
            }
        };

        const updatePaginatorOptions = () => {
            paginatorOption.value = [10, 25, 50, 100, 200, 500];
        };

        const changeEntriesPerPage = async () => {
            await fetchResults(1);
            restartPolling();
        };

        const handlePageChanged = async (page) => {
            localStorage.setItem("driver-availability/list", page);
            await fetchResults(page);
            restartPolling();
        };

        const startPolling = () => {
            stopPolling();
            pollTimer.value = setInterval(() => {
                if (document.visibilityState === "visible") {
                    fetchResults(currentPage.value);
                }
            }, pollingIntervalMs.value);
        };

        const stopPolling = () => {
            if (pollTimer.value) {
                clearInterval(pollTimer.value);
                pollTimer.value = null;
            }
        };

        const restartPolling = () => {
            startPolling();
        };

        const handleVisibility = () => {
            if (document.visibilityState === "visible") {
                fetchResults(currentPage.value);
                startPolling();
            } else {
                stopPolling();
            }
        };

        watch(searchTerm, async () => {
            await fetchResults(1);
            restartPolling();
        });

        onMounted(async () => {
            const savedPage = Number(localStorage.getItem("driver-availability/list") || 1);
            await handlePageChanged(savedPage);
            startPolling();
            document.addEventListener("visibilitychange", handleVisibility);
        });

        onUnmounted(() => {
            stopPolling();
            document.removeEventListener("visibilitychange", handleVisibility);
        });

        return {
            t,
            results,
            fetchResults,
            searchTerm,
            fetchSearch,
            paginator,
            filter,
            paginatorOption,
            changeEntriesPerPage,
            handlePageChanged,
            pollingIntervalMs,
            startPolling,
            stopPolling,
        };
    },
    computed: {
        ...layoutComputed,
        ...mapGetters(['permissions']),
    },
    mounted() {},
};

</script>

<template>
    <Layout>
        <Head title="Driver Availability" />
        <PageHeader title="Driver Availability" pageTitle="Drivers" />

        <BRow>
            <BCol lg="12">
                <BCard no-body>
                    <BCardHeader class="border-0">
                        <BRow class="g-2">
                            <BCol md="3">
                                <div class="d-flex align-items-center mt-3">
                                    <label class="me-2 text-muted">{{$t("show")}}</label>
                                    <select v-model="filter.limit" @change="changeEntriesPerPage" class="form-select form-select-sm w-auto">
                                        <option v-for="option in paginatorOption" :key="option" :value="option">
                                            {{ option }}
                                        </option>
                                    </select>
                                    <label class="ms-2 text-muted">{{$t("entries")}}</label>
                                </div>
                            </BCol>
                            <BCol md="auto" class="ms-auto">
                                <searchbar @search="fetchSearch"></searchbar>
                            </BCol>
                        </BRow>
                    </BCardHeader>

                    <BCardBody class="pt-0">
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>#</th>
                                        <th>{{$t("driver")}}</th>
                                        <th>{{$t("status")}}</th>
                                        <th>{{$t("duration")}}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="(result, index) in results" :key="result.id">
                                        <td>{{ paginator.from ? paginator.from + index : index + 1 }}</td>
                                        <td>{{ result.driver?.name }}</td>
                                        <td>
                                            <span class="badge" :class="result.is_online ? 'bg-success' : 'bg-danger'">
                                                {{ result.is_online ? $t('online') : $t('offline') }}
                                            </span>
                                        </td>
                                        <td>{{ result.converted_duration_at }}</td>
                                    </tr>
                                    <tr v-if="results.length === 0">
                                        <td colspan="4" class="text-center">{{$t("no_data_found")}}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pass paginator prop and listen for correct event -->
                        <Pagination :paginator="paginator" @page-changed="handlePageChanged" />
                    </BCardBody>
                </BCard>
            </BCol>
        </BRow>
    </Layout>
</template>

<style scoped>
</style>
