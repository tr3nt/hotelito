import { computed, onMounted } from 'vue';
import { useTheme } from 'vuetify';

const STORAGE_KEY = 'hotelito_theme';
const LIGHT_THEME = 'hotelitoLight';
const DARK_THEME = 'hotelitoTheme';

/**
 * Composable for managing app-wide theme preference with localStorage persistence.
 * Reads the saved preference on mount and applies it to Vuetify's theme system.
 */
export function useAppTheme() {
    const theme = useTheme();
    let isInitialized = false;

    /**
     * Returns the user's saved theme preference or the default ('light').
     */
    function getSavedTheme() {
        if (typeof window !== 'undefined' && window.localStorage) {
            return window.localStorage.getItem(STORAGE_KEY) || LIGHT_THEME;
        }

        return LIGHT_THEME;
    }

    /**
     * Saves the theme preference to localStorage and applies it.
     */
    function applyTheme(themeName) {
        if (typeof window !== 'undefined' && window.localStorage) {
            window.localStorage.setItem(STORAGE_KEY, themeName);
        }

        theme.global.name.value = themeName;
    }

    /**
     * Toggles between light and dark themes.
     */
    function toggleTheme() {
        const newTheme = theme.global.name.value === LIGHT_THEME ? DARK_THEME : LIGHT_THEME;

        applyTheme(newTheme);
    }

    /**
     * Computed: true if currently in dark mode.
     */
    const isDark = computed(() => theme.global.name.value === DARK_THEME);

    /**
     * Initialize the theme from localStorage on component mount (client-side only).
     * This runs once per page to avoid re-applying on every Inertia navigation.
     */
    onMounted(() => {
        if (!isInitialized) {
            const savedTheme = getSavedTheme();

            applyTheme(savedTheme);
            isInitialized = true;
        }
    });

    return {
        isDark,
        toggleTheme,
    };
}
