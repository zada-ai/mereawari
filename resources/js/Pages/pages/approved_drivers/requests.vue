<script>
import { Link, Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import PageHeader from "@/Components/page-header.vue";
export default {
    props: {
        walletRequests: Array,
    },
    components: {
        Layout,
        PageHeader,
        Head,
        Link,
    },
    mounted() {
    console.log("Received wallet requests:", this.walletRequests);
},
    methods: {
        formatDate(date) {
            return new Date(date).toLocaleDateString();
        },
        updateStatus(id, status) {
        if (!confirm(`Are you sure you want to ${status} this request?`)) return;

        router.post(`/wallet-requests/${id}/update`, { status }, {
            onSuccess: () => {
                alert("Wallet request updated successfully!");
            }
        });
    }
    }
};
</script>

<template>
    <Layout>

        <Head title="Franchisers Wallet Requests" />
        <PageHeader :title="$t('Franchisers Wallet Requests')" :pageTitle="$t('Franchisers Wallet Requests')" />

        <BRow>
            <BCol lg="12">
                <BCard no-body id="walletRequestsList">
                    <BCardBody class="border border-dashed border-end-0 border-start-0">
                        <div class="table-responsive">
                            <table class="table align-middle position-relative table-nowrap">
                                <thead class="table-active">
                                    <tr>
                                        <th scope="col">{{$t("Amount")}}</th>
                                        <th scope="col">{{$t("Request Date")}}</th>
                                        <th scope="col">{{$t("Status")}}</th>
                                        <th scope="col">{{$t("Franchiser")}}</th>
                                        <th scope="col">{{$t("Actions")}}</th> <!-- Added Actions Column -->
                                    </tr>
                                </thead>
                                <tbody v-if="walletRequests.length > 0">
                                    <tr v-for="(request, index) in walletRequests" :key="index">
                                        <td>{{ request.amount }}</td>
                                        <td>{{ formatDate(request.created_at) }}</td>
                                        <td>
                                            <BBadge v-if="request.status === 'approved'" variant="success" class="text-uppercase">
                                                {{$t("Approved")}}
                                            </BBadge>
                                            <BBadge v-else-if="request.status === 'rejected'" variant="danger" class="text-uppercase">
                                                {{$t("Rejected")}}
                                            </BBadge>
                                            <BBadge v-else variant="warning" class="text-uppercase">
                                                {{$t("Pending")}}
                                            </BBadge>
                                        </td>
                                        <td>{{ request.franchiser ? request.franchiser.name : $t("N/A") }}</td>
                                        <td>
                                            <BButton v-if="request.status === 'pending'" variant="success" @click="updateStatus(request.id, 'approved')">
                                                {{$t("Approve")}}
                                            </BButton>
                                            <BButton v-if="request.status === 'pending'" variant="danger" @click="updateStatus(request.id, 'rejected')">
                                                {{$t("Reject")}}
                                            </BButton>
                                        </td>
                                    </tr>
                                </tbody>
                                
                                <tbody v-else>
                                    <tr>
                                        <td colspan="3" class="text-center">
                                            <img src="@assets/images/search-file.gif" alt="Loading..." style="width:100px" />
                                            <h5>{{$t("No wallet requests found")}}</h5>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </BCardBody>
                </BCard>
            </BCol>
        </BRow>
    </Layout>
</template>

