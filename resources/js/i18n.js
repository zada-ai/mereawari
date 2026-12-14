import { createI18n } from 'vue-i18n';

const i18n = createI18n({
  legacy: false, // Use Composition API mode
  globalInjection: true, // Allow $t to be used globally
  locale: 'en', // Default locale
  fallbackLocale: 'en', // Fallback locale
  messages: {}, // Initial empty messages
});

const files = import.meta.glob('/lang/*/*.json', { eager: false });

/**
 * Load locale messages dynamically.
 * @param {string} locale - The locale to load messages for.
 */

async function fetchLocaleBundle(locale) {
  const [errorMessages, pagesNames, successMessages, viewPages_1, viewPages_2, viewPages_3] =
    await Promise.all([
      fetch(`/lang/${locale}/error_messages.json`).then((r) => r.json()),
      fetch(`/lang/${locale}/pages_names.json`).then((r) => r.json()),
      fetch(`/lang/${locale}/success_messages.json`).then((r) => r.json()),
      fetch(`/lang/${locale}/view_pages_1.json`).then((r) => r.json()),
      fetch(`/lang/${locale}/view_pages_2.json`).then((r) => r.json()),
      fetch(`/lang/${locale}/view_pages_3.json`).then((r) => r.json()),
    ]);

  return {
    ...errorMessages,
    ...pagesNames,
    ...successMessages,
    ...viewPages_1,
    ...viewPages_2,
    ...viewPages_3,
  };
}

async function loadLocaleMessages(locale) {
  try {
    // Always keep English loaded so fallbackLocale can resolve new keys
    // (e.g. gods_eye_*) when a non-en locale file is older/incomplete.
    if (locale !== 'en') {
      const enMessages = i18n.global.getLocaleMessage('en');
      if (!enMessages || !Object.keys(enMessages).length) {
        i18n.global.setLocaleMessage('en', await fetchLocaleBundle('en'));
      }
    }

    const combinedMessages = await fetchLocaleBundle(locale);
    i18n.global.setLocaleMessage(locale, combinedMessages);
  } catch (error) {
    console.error(`Error loading messages for locale "${locale}":`, error);
  }
}

/**
 * Initialize i18n with the specified locale.
 * @param {string} locale - The locale to initialize.
 */
async function initI18n(locale) {
  await loadLocaleMessages(locale); // Load the messages
  i18n.global.locale.value = locale; // Set the locale
}

/**
 * Handle dynamic locale changes reactively.
 */
function setupLocaleReactivity() {
  const localeWatcher = new MutationObserver(async () => {
    const currentLocale = i18n.global.locale.value;
    if (!i18n.global.getLocaleMessage(currentLocale)) {
      await loadLocaleMessages(currentLocale);
    }
  });

  localeWatcher.observe(document.documentElement, { attributes: true, attributeFilter: ['lang'] });
}

setupLocaleReactivity(); // Ensure messages are updated when locale changes dynamically

export default i18n;
export { loadLocaleMessages, initI18n };
