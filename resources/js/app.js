import { createInertiaApp } from '@inertiajs/vue3';
import { createPinia } from 'pinia';
import 'driver.js/dist/driver.css';
import vuetify from './plugins/vuetify';

const appName = import.meta.env.VITE_APP_NAME || 'Hotelito';

createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue');
        return pages[`./Pages/${name}.vue`]();
    },
    withApp(app) {
        app.use(createPinia());
        app.use(vuetify);
    },
    progress: {
        color: '#C23B5A',
    },
});
