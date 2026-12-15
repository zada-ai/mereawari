import { ref } from 'vue';
import i18n from '@/i18n';
import { loadLocaleMessages } from '@/i18n';
import store from '@/state/store.js';

const languages = ref([]);

const FLAG_BY_CODE = {
  en: 'us',
  'en-us': 'us',
  'en-gb': 'gb',
  ar: 'sa',
  hi: 'in',
  ta: 'in',
  te: 'in',
  zh: 'cn',
  'zh-cn': 'cn',
  'zh-tw': 'tw',
  ja: 'jp',
  ko: 'kr',
  pt: 'pt',
  'pt-br': 'br',
  es: 'es',
  fr: 'fr',
  de: 'de',
  it: 'it',
};

export function languageFlag(code) {
  const normalized = String(code || '').toLowerCase();
  const flag = FLAG_BY_CODE[normalized] || normalized.split('-')[0] || 'us';

  return `/assets/images/flags/${flag}.svg`;
}

export function useStorePortalPreferences() {
  const selectedLanguageCode = ref(i18n.global.locale);
  const isDark = ref(false);

  const fetchLanguages = async () => {
    if (languages.value.length) {
      return;
    }

    let response = await fetch('/current-languages');

    if (!response.ok) {
      response = await fetch('/food-delivery/store/meta/languages');
    }

    if (!response.ok) {
      return;
    }

    const json = await response.json();

    languages.value = (json.data || []).map((language) => ({
      value: language.id,
      label: language.name,
      code: language.code,
      default: language.default_status,
      direction: language.direction,
    }));
  };

  const applyDirection = (direction) => {
    const body = document.body;
    const rtl = direction === 'rtl';

    localStorage.setItem('toggleDirection', rtl ? 'true' : 'false');

    if (rtl) {
      body.classList.add('rtl');
      body.classList.remove('ltr');
    } else {
      body.classList.add('ltr');
      body.classList.remove('rtl');
    }
  };

  const applyTheme = (mode) => {
    const theme = mode === 'dark' ? 'dark' : 'light';
    const sidebarColor = theme === 'dark' ? 'dark' : 'light';

    isDark.value = theme === 'dark';
    document.documentElement.setAttribute('data-bs-theme', theme);
    document.documentElement.setAttribute('data-sidebar', sidebarColor);
    localStorage.setItem('theme', theme);
    store.dispatch('layout/changeMode', { mode: theme });
    store.dispatch('layout/changeSidebarColor', { sidebarColor });
  };

  const initPreferences = async () => {
    await fetchLanguages();

    const currentLocale = localStorage.getItem('locale') || window.defaultLocale || 'en';
    selectedLanguageCode.value = currentLocale;

    const selectedLanguage = languages.value?.find((lang) => lang.code === currentLocale);

    if (selectedLanguage) {
      applyDirection(selectedLanguage.direction);
    }

    let theme = localStorage.getItem('theme');

    if (!theme) {
      theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    applyTheme(theme);
  };

  const setLanguage = async (locale) => {
    await loadLocaleMessages(locale);
    i18n.global.locale = locale;
    selectedLanguageCode.value = locale;
    localStorage.setItem('locale', locale);

    const selectedLanguage = languages.value?.find((lang) => lang.code === locale);

    if (selectedLanguage) {
      applyDirection(selectedLanguage.direction);
      window.location.reload();
    }
  };

  const toggleTheme = () => {
    applyTheme(isDark.value ? 'light' : 'dark');
  };

  return {
    languages,
    selectedLanguageCode,
    isDark,
    initPreferences,
    setLanguage,
    toggleTheme,
    languageFlag,
  };
}
