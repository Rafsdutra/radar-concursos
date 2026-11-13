import '@fontsource-variable/manrope';
import '@fontsource-variable/sora';
import '../css/app.css';

import { createInertiaApp } from '@inertiajs/vue3';
import PrimeVue from 'primevue/config';
import ConfirmationService from 'primevue/confirmationservice';
import ToastService from 'primevue/toastservice';
import Tooltip from 'primevue/tooltip';
import { createApp, h, type DefineComponent } from 'vue';
import { ZiggyVue } from 'ziggy-js';

import { setupEcho } from './lib/echo';
import { ptBR } from './lib/primevue-pt-br';
import { registerServiceWorker } from './lib/push';
import { BRAND_COLOR, EditalRadarTheme } from './lib/theme';

const appName = import.meta.env.VITE_APP_NAME || 'EditalRadar';

setupEcho();
registerServiceWorker();

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob<DefineComponent>('./Pages/**/*.vue');
        const page = pages[`./Pages/${name}.vue`];
        if (!page) throw new Error(`Página Inertia não encontrada: ${name}`);
        return page();
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .use(ZiggyVue)
            .use(PrimeVue, {
                theme: {
                    preset: EditalRadarTheme,
                    options: { darkModeSelector: '.dark', cssLayer: false },
                },
                locale: ptBR,
                ripple: true,
            })
            .use(ToastService)
            .use(ConfirmationService)
            .directive('tooltip', Tooltip)
            .mount(el);
    },
    progress: { color: BRAND_COLOR },
});
