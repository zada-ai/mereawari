let loadPromise = null;

/**
 * Loads the Google Maps JS API (with the `places` library) at most once per
 * page session, regardless of how many components request it.
 */
export function loadGoogleMaps(apiKey) {
  if (window.google?.maps?.places) {
    return Promise.resolve(window.google);
  }

  if (loadPromise) {
    return loadPromise;
  }

  loadPromise = new Promise((resolve, reject) => {
    const script = document.createElement('script');
    script.src = `https://maps.googleapis.com/maps/api/js?key=${encodeURIComponent(apiKey)}&libraries=places`;
    script.async = true;
    script.defer = true;
    script.onload = () => resolve(window.google);
    script.onerror = (error) => {
      loadPromise = null;
      reject(error);
    };
    document.head.appendChild(script);
  });

  return loadPromise;
}
