<script>
import PosLayout from '../../../Components/PosLayout.vue';
import PosMenuGrid from '../../../Components/PosMenuGrid.vue';
import PosItemModal from '../../../Components/PosItemModal.vue';
import PosCartPanel from '../../../Components/PosCartPanel.vue';
import SpSpinner from '../../../Components/store-ui/SpSpinner.vue';
import { ref, onMounted, onUnmounted, watch } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import { usePosCart } from '../../../composables/usePosCart.js';

export default {
  components: { PosLayout, PosMenuGrid, PosItemModal, PosCartPanel, SpSpinner },
  props: {
    store: Object,
    storePortal: Object,
    orderTypes: Array,
    paymentMethods: Array,
    app_for: String,
  },
  setup(props) {
    const categories = ref([]);
    const loading = ref(true);
    const search = ref('');
    const activeCategoryId = ref(null);
    const selectedItem = ref(null);

    const cart = usePosCart();

    const fetchCatalog = async () => {
      loading.value = true;
      try {
        const response = await axios.get('/food-delivery/store/pos/catalog');
        categories.value = response.data.categories || [];
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Unable to load menu.', 'error');
      } finally {
        loading.value = false;
      }
    };

    const handleSelectItem = (item) => {
      if ((item.has_variants && item.variant_groups?.length) || item.addons?.length) {
        selectedItem.value = item;
        return;
      }

      cart.addLine({
        food_menu_item_id: item.id,
        name: item.name,
        image_url: item.image_url,
        food_type: item.food_type,
        quantity: 1,
        variant_option_ids: [],
        addons: [],
        unit_price: Number(item.base_price || 0),
      });
    };

    const handleSubmit = async () => {
      if (props.app_for === 'demo') {
        Swal.fire('Error', 'Not authorised in demo mode', 'error');
        return;
      }

      try {
        const result = await cart.submitOrder();
        const receipt = result.receipt_url;
        const confirm = await Swal.fire({
          title: 'Order placed',
          text: `Order #${result.order?.order_no} created successfully.`,
          icon: 'success',
          showCancelButton: true,
          confirmButtonText: 'Print receipt',
          cancelButtonText: 'New order',
        });

        if (confirm.isConfirmed && receipt) {
          router.visit(receipt);
        }
      } catch (error) {
        const message = error.response?.data?.message
          || Object.values(error.response?.data?.errors || {})?.[0]?.[0]
          || 'Unable to place order.';
        Swal.fire('Error', message, 'error');
      }
    };

    watch(() => cart.orderType.value, () => cart.refreshQuote());

    const onBranchChanged = () => {
      cart.clearCart();
      fetchCatalog();
    };

    onMounted(() => {
      fetchCatalog();
      window.addEventListener('food-store-branch-changed', onBranchChanged);
    });

    onUnmounted(() => {
      window.removeEventListener('food-store-branch-changed', onBranchChanged);
    });

    watch(
      () => props.storePortal?.currentStore?.id,
      (storeId, previousId) => {
        if (storeId && previousId && storeId !== previousId) {
          onBranchChanged();
        }
      },
    );

    return {
      categories,
      loading,
      search,
      activeCategoryId,
      selectedItem,
      ...cart,
      handleSelectItem,
      handleSubmit,
    };
  },
};
</script>

<template>
  <PosLayout :store="store" :store-portal="storePortal" title="POS">
    <SpSpinner v-if="loading" large />
    <div v-else class="fd-pos__body">
      <PosMenuGrid
        :categories="categories"
        :search="search"
        :active-category-id="activeCategoryId"
        @update:search="search = $event"
        @select-category="activeCategoryId = $event"
        @select-item="handleSelectItem"
      />

      <PosCartPanel
        :lines="lines"
        :totals="totals"
        :quoting="quoting"
        :submitting="submitting"
        :order-types="orderTypes"
        :payment-methods="paymentMethods"
        :order-type="orderType"
        :payment-method="paymentMethod"
        :customer-name="customerName"
        :customer-mobile="customerMobile"
        :table-number="tableNumber"
        :delivery-address="deliveryAddress"
        :notes="notes"
        @update:order-type="orderType = $event"
        @update:payment-method="paymentMethod = $event"
        @update:customer-name="customerName = $event"
        @update:customer-mobile="customerMobile = $event"
        @update:table-number="tableNumber = $event"
        @update:delivery-address="deliveryAddress = $event"
        @update:notes="notes = $event"
        @update-quantity="updateQuantity"
        @remove-line="removeLine"
        @clear="clearCart"
        @submit="handleSubmit"
      />
    </div>

    <PosItemModal
      :item="selectedItem"
      @close="selectedItem = null"
      @add="addLine"
    />
  </PosLayout>
</template>
