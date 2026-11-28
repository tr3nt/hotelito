import 'vuetify/styles';
import '@mdi/font/css/materialdesignicons.css';
import { createVuetify } from 'vuetify';
import { es } from 'vuetify/locale';
import { aliases, mdi } from 'vuetify/iconsets/mdi';

/**
 * Hotelito light theme, inspired by Pueblos Mágicos de México.
 * Every brand color keeps a contrast ratio >= 4.5:1 against white text (WCAG AA).
 */
export const hotelitoTheme = {
    dark: false,
    colors: {
        primary: '#C23B5A', // Bugambilia
        secondary: '#0F766E', // Turquesa Talavera
        accent: '#B45309', // Cempasúchil (darkened from #D97706 to pass AA with white text)
        background: '#FAF8F5', // Crema
        surface: '#FFFFFF',
        'surface-variant': '#F3EDE6',
        'on-background': '#2B1D1A',
        'on-surface': '#2B1D1A',
        success: '#2E7D32',
        warning: '#8F5B00',
        error: '#C62828',
        info: '#1565C0',
        platform: '#134E4A', // Deep teal of the platform superadmin panel, to tell it apart from a hotel panel
        'platform-accent': '#5EEAD4', // Light turquoise for the "IT" of the wordmark on the dark platform bar
        grey: '#616161', // "Fuera de servicio"; dark enough for AA with white text
    },
    variables: {
        // Slightly stronger secondary text so it stays readable on cream backgrounds.
        'medium-emphasis-opacity': 0.75,
        'high-emphasis-opacity': 0.95,
    },
};

export default createVuetify({
    locale: {
        locale: 'es',
        fallback: 'es',
        messages: { es },
    },
    icons: {
        defaultSet: 'mdi',
        aliases,
        sets: { mdi },
    },
    theme: {
        defaultTheme: 'hotelitoTheme',
        themes: { hotelitoTheme },
    },
    // Friendly rounded shapes applied consistently across the app.
    defaults: {
        VCard: { rounded: 'xl' },
        VBtn: { rounded: 'lg', class: 'text-none font-weight-bold', style: 'letter-spacing: 0' },
        VChip: { rounded: 'lg' },
        VTextField: { variant: 'outlined', rounded: 'lg', color: 'primary' },
        VSelect: { variant: 'outlined', rounded: 'lg', color: 'primary' },
        VTextarea: { variant: 'outlined', rounded: 'lg', color: 'primary' },
        VCheckbox: { color: 'primary' },
        VSnackbar: { rounded: 'lg' },
        VAlert: { rounded: 'lg' },
    },
});
