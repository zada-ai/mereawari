import { router } from '@inertiajs/vue3';
import { ecommerceApi } from './ecommerceApi.js';

// A package a courier is, or soon will be, carrying: the live track page has something to show (the app's isTrackable).
export const TRACKABLE = ['packed', 'awaiting_courier', 'courier_assigned', 'out_for_delivery'];
export const isTrackable = (sub) => TRACKABLE.includes(sub.status);

/**
 * Put an order (or one of its packages) back in the cart, then show the cart. What could not be added is said in the toast:
 * the server tops up what is left in stock and names the rest.
 */
export async function buyAgain(shell, orderId, subOrderId = null) {
  try {
    const { data } = await ecommerceApi.post(`/orders/${orderId}/buy-again`, subOrderId ? { sub_order_id: subOrderId } : {});
    if (data?.cart_item_count !== undefined) shell.cartItemCount.value = Number(data.cart_item_count);
    const added = data?.added?.length || 0;
    const skipped = data?.skipped || [];
    if (!added) {
      shell.notify(skipped[0] ? `${skipped[0].name}: ${skipped[0].reason}` : 'Nothing could be added', 'error');

      return false;
    }
    shell.notify(skipped.length ? `${added} added, ${skipped.length} could not be (${skipped[0].name}: ${skipped[0].reason})` : `${added} item${added === 1 ? '' : 's'} added to your cart`, 'success');
    router.visit('/ecommerce/cart');

    return true;
  } catch (e) {
    if (e.unauthenticated) shell.requestLogin(); else shell.notify(e.message, 'error');

    return false;
  }
}

/** The invoice is a short-lived signed web page: ask for the link, open it in a new tab (print or save as PDF). */
export async function openInvoice(shell, orderId) {
  const tab = window.open('', '_blank');
  try {
    const { data } = await ecommerceApi.get(`/orders/${orderId}/invoice-link`);
    if (tab) tab.location = data.url; else window.location.href = data.url;
  } catch (e) {
    tab?.close();
    shell.notify(e.message, 'error');
  }
}

export async function copyText(shell, text, message = 'Order ID copied') {
  try {
    await navigator.clipboard.writeText(text);
    shell.notify(message, 'success');
  } catch {
    shell.notify(text, 'info');
  }
}
