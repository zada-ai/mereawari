import axios from 'axios';
import { router } from '@inertiajs/vue3';

export async function switchActiveStoreBranch(storeId) {
  if (!storeId) {
    return;
  }

  await axios.post('/food-delivery/store/branches/switch', { store_id: storeId });

  window.dispatchEvent(new CustomEvent('food-store-branch-changed', {
    detail: { storeId: Number(storeId) },
  }));

  router.visit(`${window.location.pathname}${window.location.search}`, {
    preserveScroll: true,
    preserveState: false,
    replace: true,
  });
}
