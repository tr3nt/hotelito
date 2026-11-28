import { defineStore } from 'pinia';

/**
 * UI-only store for global snackbar notifications.
 * Server data must never be stored here; it comes from Inertia props.
 */
export const useNotificationStore = defineStore('notification', {
    state: () => ({
        visible: false,
        message: '',
        color: 'info',
        icon: 'mdi-information-outline',
        timeout: 5000,
        // Changes on every call so a new message restarts the snackbar timer.
        key: 0,
    }),

    actions: {
        show({ message, color = 'info', icon = 'mdi-information-outline', timeout = 5000 }) {
            this.message = message;
            this.color = color;
            this.icon = icon;
            this.timeout = timeout;
            this.key += 1;
            this.visible = true;
        },

        success(message, options = {}) {
            this.show({ message, color: 'success', icon: 'mdi-check-circle-outline', ...options });
        },

        error(message, options = {}) {
            this.show({ message, color: 'error', icon: 'mdi-alert-circle-outline', ...options });
        },

        warning(message, options = {}) {
            this.show({ message, color: 'warning', icon: 'mdi-alert-outline', ...options });
        },

        info(message, options = {}) {
            this.show({ message, color: 'info', icon: 'mdi-information-outline', ...options });
        },

        close() {
            this.visible = false;
        },
    },
});
