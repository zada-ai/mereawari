import { ref, computed } from 'vue';
import axios from 'axios';

const basePath = '/food-delivery/store/pos';

export function usePosCart() {
  const lines = ref([]);
  const orderType = ref('dine_in');
  const paymentMethod = ref('cash');
  const customerName = ref('');
  const customerMobile = ref('');
  const tableNumber = ref('');
  const deliveryAddress = ref('');
  const notes = ref('');
  const totals = ref(null);
  const quoting = ref(false);
  const submitting = ref(false);

  const itemCount = computed(() => lines.value.reduce((sum, line) => sum + line.quantity, 0));

  const addLine = (payload) => {
    const key = lineKey(payload);
    const existing = lines.value.find((line) => line.key === key);

    if (existing) {
      existing.quantity += payload.quantity || 1;
    } else {
      lines.value.push({
        key,
        food_menu_item_id: payload.food_menu_item_id,
        name: payload.name,
        image_url: payload.image_url,
        food_type: payload.food_type,
        quantity: payload.quantity || 1,
        variant_option_ids: payload.variant_option_ids || [],
        addons: payload.addons || [],
        variant_labels: payload.variant_labels || [],
        addon_labels: payload.addon_labels || [],
        unit_price: payload.unit_price,
      });
    }

    refreshQuote();
  };

  const updateQuantity = (key, quantity) => {
    const line = lines.value.find((entry) => entry.key === key);
    if (!line) return;

    if (quantity < 1) {
      removeLine(key);
      return;
    }

    line.quantity = quantity;
    refreshQuote();
  };

  const removeLine = (key) => {
    lines.value = lines.value.filter((line) => line.key !== key);
    refreshQuote();
  };

  const clearCart = () => {
    lines.value = [];
    totals.value = null;
  };

  const buildItemsPayload = () => lines.value.map((line) => ({
    food_menu_item_id: line.food_menu_item_id,
    quantity: line.quantity,
    variant_option_ids: line.variant_option_ids,
    addons: line.addons,
  }));

  let quoteTimer = null;

  const refreshQuote = () => {
    if (!lines.value.length) {
      totals.value = null;
      return;
    }

    clearTimeout(quoteTimer);
    quoteTimer = setTimeout(async () => {
      quoting.value = true;
      try {
        const response = await axios.post(`${basePath}/quote`, {
          order_type: orderType.value,
          items: buildItemsPayload(),
        });
        totals.value = response.data.totals;
        const pricedLines = response.data.lines || [];
        lines.value = lines.value.map((line) => {
          const priced = pricedLines.find((entry) => entry.food_menu_item_id === line.food_menu_item_id
            && JSON.stringify(entry.variations) === JSON.stringify({
              variant_option_ids: line.variant_option_ids,
              addons: line.addons,
            }));
          if (!priced) return line;
          return {
            ...line,
            unit_price: priced.unit_price,
            line_total: priced.line_total,
            variant_labels: priced.variant_labels,
            addon_labels: priced.addon_labels,
          };
        });
      } catch {
        totals.value = null;
      } finally {
        quoting.value = false;
      }
    }, 250);
  };

  const submitOrder = async () => {
    submitting.value = true;
    try {
      const response = await axios.post(`${basePath}/orders`, {
        order_type: orderType.value,
        payment_method: paymentMethod.value,
        customer_name: customerName.value || null,
        customer_mobile: customerMobile.value || null,
        table_number: tableNumber.value || null,
        delivery_address: deliveryAddress.value || null,
        notes: notes.value || null,
        items: buildItemsPayload(),
      });
      clearCart();
      customerName.value = '';
      customerMobile.value = '';
      tableNumber.value = '';
      deliveryAddress.value = '';
      notes.value = '';
      return response.data;
    } finally {
      submitting.value = false;
    }
  };

  return {
    lines,
    orderType,
    paymentMethod,
    customerName,
    customerMobile,
    tableNumber,
    deliveryAddress,
    notes,
    totals,
    quoting,
    submitting,
    itemCount,
    addLine,
    updateQuantity,
    removeLine,
    clearCart,
    refreshQuote,
    submitOrder,
  };
}

function lineKey(payload) {
  return `${payload.food_menu_item_id}:${JSON.stringify({
    variant_option_ids: (payload.variant_option_ids || []).slice().sort(),
    addons: (payload.addons || []).map((a) => `${a.id}x${a.qty || 1}`).sort(),
  })}`;
}
