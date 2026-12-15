<script>
import GroceryPosLayout from '../../../Components/GroceryPosLayout.vue';
import GroceryPosMenuGrid from '../../../Components/GroceryPosMenuGrid.vue';
import GroceryPosCartPanel from '../../../Components/GroceryPosCartPanel.vue';
import SpSpinner from '../../../../../../FoodDelivery/resources/js/Components/store-ui/SpSpinner.vue';
import { ref, onMounted, onUnmounted } from 'vue';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import { useGroceryPosCart } from '../../../composables/useGroceryPosCart.js';

export default {
  components: { GroceryPosLayout, GroceryPosMenuGrid, GroceryPosCartPanel, SpSpinner },
  props: {
    store: Object,
    storePortal: Object,
    paymentMethods: Array,
    app_for: String,
  },
  setup(props) {
    const categories = ref([]);
    const loading = ref(true);
    const search = ref('');
    const activeCategoryId = ref(null);

    const cart = useGroceryPosCart();

    const fetchCatalog = async () => {
      loading.value = true;
      try {
        const response = await axios.get('/grocery-delivery/store/pos/catalog');
        categories.value = response.data.categories || [];
      } catch (error) {
        Swal.fire('Error', error.response?.data?.alertMessage || 'Unable to load catalog.', 'error');
      } finally {
        loading.value = false;
      }
    };

    const handleSelectItem = (product) => {
      cart.addLine({
        grocery_product_id: product.id,
        name: product.name,
        image_url: product.image_url,
        quantity: 1,
        unit_price: Number(product.effective_price ?? product.price ?? 0),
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

    const onBranchChanged = () => {
      cart.clearCart();
      fetchCatalog();
    };

    onMounted(() => {
      fetchCatalog();
      window.addEventListener('grocery-store-branch-changed', onBranchChanged);
    });

    onUnmounted(() => {
      window.removeEventListener('grocery-store-branch-changed', onBranchChanged);
    });

    return {
      categories,
      loading,
      search,
      activeCategoryId,
      ...cart,
      handleSelectItem,
      handleSubmit,
    };
  },
};
</script>

<template>
  <GroceryPosLayout :store="store" :store-portal="storePortal" title="POS">
    <SpSpinner v-if="loading" large />
    <div v-else class="fd-pos__body">
      <GroceryPosMenuGrid
        :categories="categories"
        :search="search"
        :active-category-id="activeCategoryId"
        @update:search="search = $event"
        @select-category="activeCategoryId = $event"
        @select-item="handleSelectItem"
      />

      <GroceryPosCartPanel
        :lines="lines"
        :totals="totals"
        :quoting="quoting"
        :submitting="submitting"
        :payment-methods="paymentMethods"
        :payment-method="paymentMethod"
        :customer-name="customerName"
        :customer-mobile="customerMobile"
        :notes="notes"
        @update:payment-method="paymentMethod = $event"
        @update:customer-name="customerName = $event"
        @update:customer-mobile="customerMobile = $event"
        @update:notes="notes = $event"
        @update-quantity="updateQuantity"
        @remove-line="removeLine"
        @clear="clearCart"
        @submit="handleSubmit"
      />
    </div>
  </GroceryPosLayout>
</template>
