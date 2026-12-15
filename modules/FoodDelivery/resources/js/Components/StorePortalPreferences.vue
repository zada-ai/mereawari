<script setup>
import { onMounted } from 'vue';
import { BDropdown } from 'bootstrap-vue-next';
import { useStorePortalPreferences } from '../composables/useStorePortalPreferences.js';

const emit = defineEmits(['theme-change']);

const {
  languages,
  selectedLanguageCode,
  isDark,
  initPreferences,
  setLanguage,
  toggleTheme,
  languageFlag,
} = useStorePortalPreferences();

onMounted(async () => {
  await initPreferences();
  emit('theme-change', isDark.value);
});

const handleToggleTheme = () => {
  toggleTheme();
  emit('theme-change', isDark.value);
};
</script>

<template>
  <div class="fd-store-portal__prefs">
    <BDropdown
      v-if="languages?.length"
      variant="link"
      toggle-class="fd-store-portal__pref-btn"
      menu-class="fd-store-portal__pref-menu"
      no-caret
      end
    >
      <template #button-content>
        <span class="fd-store-portal__pref-btn-icon fd-store-portal__pref-btn-icon--lang" aria-hidden="true">
          <i class="ri-translate-2"></i>
        </span>
        <span class="visually-hidden">Language</span>
      </template>

      <button
        v-for="language in languages"
        :key="language.code"
        type="button"
        class="fd-store-portal__pref-menu-item"
        :class="{ 'fd-store-portal__pref-menu-item--active': selectedLanguageCode === language.code }"
        @click="setLanguage(language.code)"
      >
        <img :src="languageFlag(language.code)" alt="" class="fd-store-portal__pref-flag" />
        <span>{{ language.label }}</span>
        <i v-if="selectedLanguageCode === language.code" class="ri-check-line fd-store-portal__pref-check"></i>
      </button>
    </BDropdown>

    <button
      type="button"
      class="fd-store-portal__pref-btn"
      :title="isDark ? 'Switch to light mode' : 'Switch to dark mode'"
      @click="handleToggleTheme"
    >
      <span class="fd-store-portal__pref-btn-icon" aria-hidden="true">
        <i :class="isDark ? 'ri-sun-line' : 'ri-moon-line'"></i>
      </span>
      <span class="visually-hidden">Toggle theme</span>
    </button>
  </div>
</template>
