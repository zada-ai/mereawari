import { ref, computed } from 'vue';
import axios from 'axios';

const basePath = '/pharmacy-delivery/store/pos';

export function usePharmacyPosCart() {
  const lines = ref([]);
  const paymentMethod = ref('cash');
  const customerName = ref('');
  const customerMobile = ref('');
  const notes = ref('');
  const totals = ref(null);
  const quoting = ref(false);
  const submitting = ref(false);

  const itemCount = computed(() => lines.value.reduce((sum, line) => sum + line.quantity, 0));

  const addLine = (payload) => {
    const key = String(payload.pharmacy_product_id);
    const existing = lines.value.find((line) => line.key === key);

    if (existing) {
      existing.quantity += payload.quantity || 1;
    } else {
      lines.value.push({
        key,
        pharmacy_product_id: payload.pharmacy_product_id,
        name: payload.name,
        image_url: payload.image_url,
        quantity: payload.quantity || 1,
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
    pharmacy_product_id: line.pharmacy_product_id,
    quantity: line.quantity,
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
          items: buildItemsPayload(),
        });
        totals.value = response.data.totals;
        const pricedLines = response.data.lines || [];
        lines.value = lines.value.map((line) => {
          const priced = pricedLines.find((entry) => entry.pharmacy_product_id === line.pharmacy_product_id);
          if (!priced) return line;
          return {
            ...line,
            unit_price: priced.unit_price,
            line_total: priced.line_total,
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
        payment_method: paymentMethod.value,
        customer_name: customerName.value || null,
        customer_mobile: customerMobile.value || null,
        notes: notes.value || null,
        items: buildItemsPayload(),
      });
      clearCart();
      customerName.value = '';
      customerMobile.value = '';
      notes.value = '';
      return response.data;
    } finally {
      submitting.value = false;
    }
  };

  return {
    lines,
    paymentMethod,
    customerName,
    customerMobile,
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
