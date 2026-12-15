import './bootstrap';
import './zonewise'; // ZONEWISE
import '../scss/config/default/app.scss';
import '@vueform/slider/themes/default.css';
import '../scss/mermaid.min.css';
import 'leaflet/dist/leaflet.css';

import { createApp, h } from 'vue';
import { createInertiaApp , router} from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { ZiggyVue } from 'ziggy-js';
import BootstrapVueNext from 'bootstrap-vue-next';
import vClickOutside from "click-outside-vue3";
import VueApexCharts from "vue3-apexcharts";
import VueFeather from 'vue-feather';
import VueTheMask from 'vue-the-mask';
import { ref, onMounted } from "vue";
import AOS from 'aos';
import 'aos/dist/aos.css';

import store from "./state/store";
import i18n, { initI18n } from './i18n';
import CookieConsent from './Components/CookieConsent.vue';
import { refreshCsrfToken, setCsrfToken } from './lib/webHttp.js';

AOS.init({
    easing: 'ease-out-back',
    duration: 1000
});

router.on('error', (event) => {
    const status = event?.detail?.response?.status;
    // Missing page chunks should surface in the console — avoid reload loops.
    if (status === 404 || status === 403) {
        return;
    }
    window.location.reload();
});

function syncCsrfToken(token) {
    if (!token) {
        return;
    }

    setCsrfToken(token);

    const meta = document.head.querySelector('meta[name="csrf-token"]');
    if (meta) {
        meta.setAttribute('content', token);
    }
}

router.on('success', (event) => {
    syncCsrfToken(event.detail.page.props.csrf_token);
});

router.on('invalid', async (event) => {
    if (event.detail.response?.status === 419) {
        await refreshCsrfToken(true);
    }
});


async function bootstrap() {

    const selectedLanguageCode = ref(i18n.global.locale);
    const currentLocale = localStorage.getItem('locale') || window.defaultLocale;
    selectedLanguageCode.value = currentLocale;
    localStorage.setItem('locale', currentLocale);
    
    const body = document.body;

    // Fetch permissions before initializing the app
    // await store.dispatch('fetchPermissions');
    await initI18n(currentLocale);

    // Realtime Database is authenticated: wait (max 8s) for the layout's Firebase sign-in before pages query it.
    if (window.firebaseAuthReady) {
        await Promise.race([window.firebaseAuthReady, new Promise((resolve) => setTimeout(resolve, 8000))]);
    }

    createInertiaApp({
        title: title => {
            // Public landing pages (see app.blade.php) show the site name, not the admin panel's.
            if (window.landingPageTitle) {
                return title && title !== window.landingPageTitle ? `${title} | ${window.landingSiteName}` : window.landingPageTitle;
            }

            if (window.customerSiteName) {
                return title ? `${title} | ${window.customerSiteName}` : window.customerSiteName;
            }

            return title ? `${title} | Admin-Panel` : 'Admin-Panel';
        },
        resolve: (name) => resolvePageComponent(
            `./Pages/${name}.vue`,
            import.meta.glob('./Pages/**/*.vue'),
        ),
        setup({ el, App, props, plugin }) {
            syncCsrfToken(props.initialPage?.props?.csrf_token);

            return createApp({ render: () => h(App, props) })
                .use(plugin)
                .use(store)
                .use(i18n)
                .use(ZiggyVue)
                .use(BootstrapVueNext)
                .use(VueApexCharts)
                .use(VueTheMask)
                .use(vClickOutside)
                .component(VueFeather.type, VueFeather)
                .component('CookieConsent', CookieConsent)
                .mount(el);
                
        },
        progress: {
            color: '#4B5563',
        },
    });
}

bootstrap();
