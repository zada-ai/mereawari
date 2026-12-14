<script>
import { Link, Head, useForm, router } from '@inertiajs/vue3';
import Layout from "@/Layouts/main.vue";
import Swal from "sweetalert2";
import PageHeader from "@/Components/page-header.vue";
export default {
    props: {
        walletRequests: Array,
        owner: Object,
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
data() {
    return {
      walletForm: {
        franchise_id: null,
        amount: '',
      },
      walletValidationMessage: '',
    };
  },
  computed: {
    isWalletAmountValid() {
      return this.walletForm.amount > 499;
    },
  },
    methods: {
        formatDate(date) {
            return new Date(date).toLocaleDateString();
        },
        handleWalletRequest() {
  if (!this.isWalletAmountValid) return;

  axios.post(`/wallet-requests`, this.walletForm)
    .then(() => {
      this.walletForm.amount = '';
      Swal.fire({
        title: 'Success!',
        text: 'Wallet request sent.',
        icon: 'success',
        confirmButtonText: 'OK'
      }).then(() => {
        location.reload(); 
      });
    })
    .catch(() => {
      Swal.fire('Error!', 'Failed to send request.', 'error');
    });
}

    }
};
</script>

<template>
    <Layout>

        <Head title="My Wallet Requests" />
        <PageHeader :title="$t('My Wallet Requests')" :pageTitle="$t('My Wallet Requests')" />

        <BRow>
            <BCol lg="12">

                <div class="row">
                    <div v-if="owner && owner.owner_type === '1'"  class="col-xl-4">
                        <div class="card card-animate">
                            <div class="card-body">
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <p class="fw-medium text-muted mb-0">{{ $t("Franchise Earnings") }}</p>
                                        <h2 class="mt-4 ff-secondary fw-semibold">
                                            <span class="counter-value" data-target="97.66">{{currencySymbol}}</span>
                                           {{ owner.owner_wallet }} </h2>  
                                          </div>
                                    <div>
                                    <div class="avatar-sm flex-shrink-0">
                                      <span class="avatar-title bg-danger-subtle rounded-circle fs-2">
                                        <i class="bx bx-money text-danger icon-lg"></i>
                                      </span>
                                    </div>
                                    </div>
                                </div>
                            </div><!-- end card body -->
                        </div> <!-- end card-->
                    </div> <!-- end col-->
                    <div class="col-xl-4">
                        <div class="card card-animate">
                          <div class="card-body">
                              <div class="d-flex align-items-center">
                                  <div class="avatar-sm flex-shrink-0">
                                      <span class="avatar-title bg-info-subtle text-info rounded-2 fs-2">
                                          <i class="ri-store-3-line"></i>
                                      </span>
                                  </div>
                                  <div class="flex-grow-1 overflow-hidden ms-3">
                                      <h4 class="text-uppercase fw-medium text-muted text-truncate mb-3">
                                          <span class="text-info">Remaining Wallet</span>
                                      </h4>
                                      <div class="d-flex align-items-center mb-3">
                                          <h4 class="fs-4 flex-grow-1 mb-0">  {{ owner.owner_wallet }}</h4>
                                          <!-- <Link href="/franchise-info" class="text-decoration-underline">{{ $t("view_details") }}</Link> -->
                                      </div>
                                  </div>
                              </div>
                          </div>
                      </div>
                      </div>
                      <div class="col-xl-4">
                        <div class="card card-animate">
                          <div class="card-body">
                              <div class="d-flex align-items-center">
                                  <div class="avatar-sm flex-shrink-0">
                                      <span class="avatar-title bg-info-subtle text-info rounded-2 fs-2">
                                          <i class="ri-store-3-line"></i>
                                      </span>
                                  </div>
                                  <div class="flex-grow-1 overflow-hidden ms-3">
                                      <h4 class="text-uppercase fw-medium text-muted text-truncate mb-3">
                                          <span class="text-info">Total Withdraw</span>
                                      </h4>
                                      <div class="d-flex align-items-center mb-3">
                                          <h4 class="fs-4 flex-grow-1 mb-0">  {{ owner.total_withdraw_amount }}</h4>
                                          <!-- <Link href="/franchise-info" class="text-decoration-underline">{{ $t("view_details") }}</Link> -->
                                      </div>
                                  </div>
                              </div>
                          </div>
                      </div>
                      </div>
                </div>
                    <form @submit.prevent="handleWalletRequest">
                      <BRow class="p-3">
                        <BCol sm="6">
                          <div class="mb-3">
                            <label for="wallet_amount" class="form-label">{{$t("amount")}} <span class="text-danger">*</span></label>
                            <small>Minimum amount you can withdraw is 500</small>
    
                            <input 
                              type="number" 
                              class="form-control" 
                              id="wallet_amount" 
                              v-model="walletForm.amount" 
                              :placeholder="$t('enter_amount')"
                              step="0.01" 
                              min="1"
                            />
                            <div v-if="walletValidationMessage" class="text-danger">{{ walletValidationMessage }}</div>
                          </div>
                        </BCol>
                        <BCol lg="12">
                          <div class="text-end">
                            <BButton type="submit" variant="primary" :disabled="!isWalletAmountValid">{{$t("submit_request")}}</BButton>
                          </div>
                        </BCol>
                      </BRow>
                    </form>
                <BCard no-body id="walletRequestsList">
                    <BCardBody class="border border-dashed border-end-0 border-start-0">
                        <div class="table-responsive">
                            <table class="table align-middle position-relative table-nowrap">
                                <thead class="table-active">
                                    <tr>
                                        <th scope="col">{{$t("Amount")}}</th>
                                        <th scope="col">{{$t("Request Date")}}</th>
                                        <th scope="col">{{$t("Status")}}</th>
                                    </tr>
                                </thead>
                                <tbody v-if="walletRequests.length > 0">
                                    <tr v-for="(request, index) in walletRequests" :key="index">
                                        <td>{{ request.amount }}</td>
                                        <td>{{ formatDate(request.created_at) }}</td>
                                        <td>
                                            <BBadge v-if="request.status === 'approved'" variant="success" class="text-uppercase">{{$t("Approved")}}</BBadge>
                                            <BBadge v-else-if="request.status === 'rejected'" variant="danger" class="text-uppercase">{{$t("Rejected")}}</BBadge>
                                            <BBadge v-else variant="warning" class="text-uppercase">{{$t("Pending")}}</BBadge>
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

