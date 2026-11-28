import { defineStore } from 'pinia';

/**
 * UI-only state for the authenticated layout (sidebar). Never store server data here.
 */
export const useUiStore = defineStore('ui', {
    state: () => ({
        sidebarOpen: false,
    }),

    actions: {
        toggleSidebar() {
            this.sidebarOpen = !this.sidebarOpen;
        },

        closeSidebar() {
            this.sidebarOpen = false;
        },
    },
});
