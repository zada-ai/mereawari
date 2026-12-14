import { onMounted, onUnmounted, ref } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

/**
 * Shared by the seller sales pages: a paged list from a `data/*` endpoint with a tab, counts, reload when the branch
 * changes, and one helper that runs an action and shows the server's refusal in plain words.
 */
export function useSellerList(url, firstTab) {
  const items = ref([]);
  const meta = ref({ current_page: 1, last_page: 1, total: 0, counts: {} });
  const tab = ref(firstTab);
  const loading = ref(true);
  const busyId = ref(null);

  const load = async (page = 1) => {
    loading.value = true;
    try {
      const { data } = await axios.get(url, { params: { tab: tab.value, page } });
      items.value = data.data;
      meta.value = data.meta;
    } catch (error) {
      Swal.fire('Error', error.response?.data?.message || 'Unable to load.', 'error');
    } finally {
      loading.value = false;
    }
  };

  const setTab = (name) => {
    tab.value = name;
    load(1);
  };

  const message = (error) => error.response?.data?.message || Object.values(error.response?.data?.errors || {})[0]?.[0] || 'Something went wrong.';

  /** POST [path]; on success reload the list, on refusal show why (and reload: the state may have moved on). */
  const act = async (id, path, body = {}) => {
    busyId.value = id;
    try {
      await axios.post(path, body);
    } catch (error) {
      await Swal.fire('Not possible', message(error), 'warning');
    } finally {
      busyId.value = null;
      await load(meta.value.current_page);
    }
  };

  /** Ask for a short text, then [act] with it under [field]. */
  const actWithText = async (id, path, field, title, minLength = 3) => {
    const result = await Swal.fire({
      title,
      input: 'textarea',
      inputValidator: (v) => ((v || '').trim().length < minLength ? `Write at least ${minLength} characters.` : undefined),
      showCancelButton: true,
    });
    if (result.isConfirmed) await act(id, path, { [field]: result.value.trim() });
  };

  const onBranchChanged = () => load(1);

  onMounted(() => {
    load(1);
    window.addEventListener('ecommerce-store-branch-changed', onBranchChanged);
  });
  onUnmounted(() => window.removeEventListener('ecommerce-store-branch-changed', onBranchChanged));

  return { items, meta, tab, loading, busyId, load, setTab, act, actWithText };
}
