import { onBeforeUnmount, onMounted } from 'vue';

/**
 * Re-run `fn` every `seconds` while the tab is visible, and once when it becomes visible again. This is the website's
 * stand-in for the app's Firebase order feed: the browser has no Firebase login, so order screens ask the API (the order
 * is always re-read from it either way). A failing refresh is the caller's to swallow.
 */
export function usePolling(fn, seconds = 20) {
  let timer = null;
  const tick = () => { if (document.visibilityState === 'visible') fn(); };
  const onVisible = () => { if (document.visibilityState === 'visible') fn(); };

  onMounted(() => {
    timer = setInterval(tick, Math.max(5, seconds) * 1000);
    document.addEventListener('visibilitychange', onVisible);
  });
  onBeforeUnmount(() => {
    clearInterval(timer);
    document.removeEventListener('visibilitychange', onVisible);
  });
}
