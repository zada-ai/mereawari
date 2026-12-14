<script>
import { Head, Link } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
import Pagination from "@/Components/Pagination.vue";
import axios from "axios";
import { ref, onMounted } from "vue";
import searchbar from "@/Components/widgets/searchbar.vue";

export default {
    components: {
        Head,
        Layout,
        PageHeader,
        Pagination,
        searchbar,
        Link,
    },
    setup() {
        const results = ref([]);
        const paginator = ref({});
        const searchTerm = ref("");

        const fetchData = async (page = 1) => {
            try {
                const response = await axios.get('/recent-document-drivers/list', { params: { page, search: searchTerm.value } });
                results.value = response.data.results;
                paginator.value = response.data.paginator;
            } catch (error) {
                console.error('Error fetching recent document drivers', error);
            }
        };

        const handlePageChanged = (page) => {
            fetchData(page);
        };

        const fetchSearch = async (value) => {
            searchTerm.value = value;
            fetchData();
        };

        onMounted(() => {
            fetchData();
        });

        return { results, paginator, handlePageChanged, fetchSearch };
    }
};
</script>

<template>
    <Layout>
        <Head title="Recent Document Drivers" />
        <PageHeader title="Recent Document Drivers" :pageTitle="'Recent Document Drivers'" />

        <BRow>
            <BCol lg="12">
                <BCard no-body id="tasksList">
                    <BCardHeader class="border-0">
                        <BRow class="g-2">
                            <BCol md="auto" class="ms-auto">
                                <div class="d-flex align-items-center gap-2">
                                    <searchbar @search="fetchSearch"></searchbar>
                                </div>
                            </BCol>
                        </BRow>
                    </BCardHeader>

                    <BCardBody class="border border-dashed border-end-0 border-start-0">
                        <div class="table-responsive">
                            <table class="table align-middle table-nowrap">
                                <thead class="table-active">
                                    <tr>
                                        <th scope="col">{{$t('name')}}</th>
                                        <th scope="col">{{$t('service_location')}}</th>
                                        <th scope="col">{{$t('mobile_number')}}</th>
                                        <th scope="col">{{$t('transport_type')}}</th>
                                        <th scope="col">{{$t('document_view')}}</th>
                                        <th scope="col">{{$t('approved_status')}}</th>
                                        <th scope="col">{{$t('rating')}}</th>
                                        <th scope="col">{{$t('signed_at')}}</th>
                                        <th scope="col">{{$t('action')}}</th>
                                    </tr>
                                </thead>
                                <tbody v-if="results.length > 0">
                                    <tr v-for="item in results" :key="item.id">
                                        <td>{{ item.name }}</td>
                                        <td>{{ item.service_location_name }}</td>
                                        <td>{{ item.mobile_number }}</td>
                                        <td class="text-wrap">
                                            <span v-if="item.transport_type === 'taxi'">{{ $t('taxi') }} - {{ item.vehicle_type_name }}</span>
                                            <span v-else-if="item.transport_type === 'delivery'">{{ $t('delivery') }} - {{ item.vehicle_type_name }}</span>
                                            <span v-else>{{ $t('all') }} - {{ item.vehicle_type_name }}</span>
                                        </td>
                                        <td>
                                            <a :href="`/approved-drivers/document/${item.id}`" target="_blank">
                                                <i class="bx bxs-file text-primary" style="font-size: 35px"></i>
                                            </a>
                                        </td>
                                        <td>
                                            <template v-if="item.approve == 1">
                                                <span class="badge bg-success text-uppercase">{{$t('approved')}}</span>
                                            </template>
                                            <template v-else>
                                                <span class="badge bg-danger text-uppercase">{{$t('disapproved')}}</span>
                                            </template>
                                        </td>
                                        <td>
                                            <i v-for="n in 5" :key="n"
                                               :class="{
                                                    'bx bxs-star text-warning': n <= Math.floor(item.rating),
                                                    'bx bxs-star-half text-warning': n === Math.ceil(item.rating) && item.rating % 1 !== 0,
                                                    'bx bx-star text-muted': n > item.rating
                                                }"
                                                class="align-center me-2"></i>
                                        </td>
                                        <td>{{ item.converted_created_at }}</td>
                                        <td>
                                            <Link :href="`/approved-drivers/view_profile/${item.id}`" class="btn btn-sm btn-soft-info">{{$t('view')}}</Link>
                                        </td>
                                    </tr>
                                </tbody>
                                <tbody v-else>
                                    <tr>
                                        <td colspan="9" class="text-center">No results found</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <Pagination :paginator="paginator" @page-changed="handlePageChanged" />
                    </BCardBody>
                </BCard>
            </BCol>
        </BRow>
    </Layout>
</template>
