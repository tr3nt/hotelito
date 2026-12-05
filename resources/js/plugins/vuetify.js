import 'vuetify/styles';
import '@mdi/font/css/materialdesignicons.css';
import { createVuetify } from 'vuetify';
import { es } from 'vuetify/locale';
import { aliases, mdi } from 'vuetify/iconsets/mdi';

/**
 * Hotelito light theme, inspired by Pueblos Mágicos de México.
 * Every brand color keeps a contrast ratio >= 4.5:1 against white text (WCAG AA).
 */
export const hotelitoLight = {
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

/**
 * Hotelito dark theme: comfortable for extended viewing, avoids pure black.
 * Uses slightly lighter primary and secondary for legibility.
 */
export const hotelitoTheme = {
    dark: true,
    colors: {
        primary: '#E84B70', // Lighter bugambilia
        secondary: '#14B8A6', // Lighter turquesa
        accent: '#D97706', // Brighter cempasúchil
        background: '#121214',
        surface: '#1C1C20',
        'surface-variant': '#27272C',
        'on-background': '#F5F3F0',
        'on-surface': '#F5F3F0',
        success: '#66BB6A',
        warning: '#FFA726',
        error: '#EF5350',
        info: '#42A5F5',
        platform: '#134E4A',
        'platform-accent': '#5EEAD4',
        grey: '#9E9E9E', // Lighter grey for visibility on dark backgrounds
    },
    variables: {
        'medium-emphasis-opacity': 0.7,
        'high-emphasis-opacity': 0.9,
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
        defaultTheme: 'hotelitoLight',
        themes: { hotelitoLight, hotelitoTheme },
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
