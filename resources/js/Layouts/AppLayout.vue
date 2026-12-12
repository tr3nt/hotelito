<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import AiAssistantWidget from '../Components/AiAssistantWidget.vue';
import GlobalSnackbar from '../Components/GlobalSnackbar.vue';
import { useUiStore } from '../Stores/ui';
import { usePermissions } from '../utils/permissions';
import { useAppTheme } from '../composables/useAppTheme';
import { useExternalBookingPolling } from '../composables/useExternalBookingPolling';

const page = usePage();
const ui = useUiStore();
const { mdAndUp, smAndUp } = useDisplay();
const { isDark, toggleTheme } = useAppTheme();

const user = computed(() => page.props.auth.user);
const hotel = computed(() => page.props.auth.hotel);
const can = usePermissions();

// Bookings that arrive on their own (the hotel's website or Telegram) warn the front desk and refresh the live pages.
const LIVE_PAGES = ['/app/reservations', '/app/space-bookings', '/app/dashboard'];
const externalNotice = ref({ visible: false, text: '', url: null });
let visiting = false;
let reloadPending = false;
const removeVisitListeners = [];

function sourcePhrase(item) {
    return item.source === 'public_api' ? `desde el ${item.source_label}` : `desde ${item.source_label}`;
}

function noticeText(items) {
    if (items.length === 1) {
        const [item] = items;

        return item.type === 'reservation'
            ? `Nueva reservación ${sourcePhrase(item)}: ${item.title}`
            : `Nueva solicitud de evento ${sourcePhrase(item)}: ${item.title}`;
    }

    const sources = [...new Set(items.map((item) => item.source_label))].join(' / ');

    return `Llegaron ${items.length} nuevas solicitudes externas (${sources})`;
}

function isLivePage() {
    const path = page.url.split('?')[0];

    return path === '/app' || LIVE_PAGES.some((live) => path === live || path.startsWith(`${live}/`));
}

/**
 * Reloads the page's data in place: scroll, open dialogs and what is being typed stay as they are. If the person is in
 * the middle of another visit (saving a form), it waits for it to end instead of interrupting it.
 */
function refreshLivePage() {
    if (!isLivePage()) {
        return;
    }

    if (visiting) {
        reloadPending = true;

        return;
    }

    router.reload({ preserveScroll: true, preserveState: true });
}

function handleExternalBookings(items) {
    externalNotice.value = { visible: true, text: noticeText(items), url: items[0].url };
    window.dispatchEvent(new CustomEvent('hotelito:external-bookings-updated', { detail: items }));
    refreshLivePage();
}

function viewExternalNotice() {
    externalNotice.value.visible = false;

    if (externalNotice.value.url) {
        router.visit(externalNotice.value.url);
    }
}

useExternalBookingPolling({
    enabled: () => can.value.access_front_desk === true,
    onItems: handleExternalBookings,
});

onMounted(() => {
    removeVisitListeners.push(
        router.on('start', () => {
            visiting = true;
        }),
        router.on('finish', () => {
            visiting = false;

            if (reloadPending) {
                reloadPending = false;
                refreshLivePage();
            }
        }),
    );
});

onUnmounted(() => removeVisitListeners.forEach((remove) => remove()));

const navItems = computed(() => [
    {
        title: 'Inicio',
        icon: 'mdi-home-outline',
        href: '/app/dashboard',
        active: page.url.startsWith('/app/dashboard'),
        soon: false,
        visible: can.value.access_front_desk === true,
    },
    {
        title: 'Habitaciones',
        icon: 'mdi-bed-double-outline',
        href: '/app/rooms',
        active: ['/app/rooms', '/app/room-types', '/app/spaces', '/app/space-types'].some((path) => page.url.startsWith(path)),
        soon: false,
        visible: can.value.access_front_desk === true,
    },
    {
        title: 'Limpieza',
        icon: 'mdi-broom',
        href: '/app/housekeeping',
        active: page.url.startsWith('/app/housekeeping'),
        soon: false,
        visible: can.value.access_housekeeping_board === true,
    },
    {
        title: 'Reservas',
        icon: 'mdi-calendar-month-outline',
        href: '/app/reservations',
        active: page.url.startsWith('/app/reservations'),
        soon: false,
        visible: can.value.access_front_desk === true,
    },
    {
        // Events only show up once the hotel has registered a space to rent.
        title: 'Eventos',
        icon: 'mdi-party-popper',
        href: '/app/space-bookings',
        active: page.url.startsWith('/app/space-bookings'),
        soon: false,
        visible: can.value.access_front_desk === true && hotel.value?.has_spaces === true,
    },
    {
        title: 'Huéspedes',
        icon: 'mdi-account-group-outline',
        href: '/app/guests',
        active: page.url.startsWith('/app/guests'),
        soon: false,
        visible: can.value.access_front_desk === true,
    },
    {
        title: 'Caja / Finanzas',
        icon: 'mdi-cash-register',
        href: '/app/payments',
        active: ['/app/payments', '/app/expenses', '/app/balance', '/app/cash-shifts'].some((path) => page.url.startsWith(path)),
        soon: false,
        visible: can.value.access_front_desk === true,
    },
    {
        title: 'Facturas',
        icon: 'mdi-file-document-multiple-outline',
        href: '/app/invoices',
        active: ['/app/invoices', '/app/cfdi-pdf'].some((path) => page.url.startsWith(path)),
        soon: false,
        visible: can.value.access_invoices === true,
    },
    {
        title: 'Asistente IA',
        icon: 'mdi-robot-outline',
        href: '/app/ai-receptionist',
        active: page.url.startsWith('/app/ai-receptionist'),
        soon: false,
        visible: can.value.access_front_desk === true,
    },
    {
        title: 'Personal',
        icon: 'mdi-badge-account-outline',
        href: '/app/staff',
        active: page.url.startsWith('/app/staff'),
        soon: false,
        visible: can.value.manage_staff === true,
    },
    {
        title: 'Equipo',
        icon: 'mdi-account-group-outline',
        href: '/app/team',
        active: page.url.startsWith('/app/team'),
        soon: false,
        visible: can.value.manage_team === true,
    },
    {
        title: 'Configuración',
        icon: 'mdi-cog-outline',
        href: '/app/settings',
        active: page.url.startsWith('/app/settings'),
        soon: false,
        visible: can.value.manage_settings === true,
    },
].filter((item) => item.visible !== false));

function logout() {
    router.post('/logout');
}
</script>

<template>
    <v-app>
        <v-navigation-drawer
            :model-value="mdAndUp || ui.sidebarOpen"
            :permanent="mdAndUp"
            :temporary="!mdAndUp"
            width="280"
            border="e"
            aria-label="Menú principal"
            @update:model-value="ui.sidebarOpen = $event"
        >
            <div class="pa-5 pb-4">
                <div class="d-flex align-center ga-3">
                    <div
                        v-if="hotel?.logo_url"
                        class="hotel-logo d-flex align-center justify-center rounded-lg border bg-surface flex-shrink-0"
                    >
                        <img :src="hotel.logo_url" :alt="`Logo de ${hotel.name}`" class="hotel-logo__image">
                    </div>
                    <v-avatar v-else color="primary" rounded="lg" size="48">
                        <v-icon icon="mdi-bed-double-outline" color="white" size="28" />
                    </v-avatar>
                    <div class="min-width-0">
                        <div class="text-title-medium font-weight-bold text-wrap">{{ hotel?.name }}</div>
                        <div class="text-body-medium text-medium-emphasis">
                            <v-icon icon="mdi-map-marker-outline" size="16" />
                            {{ hotel?.city }}, {{ hotel?.state }}
                        </div>
                    </div>
                </div>
            </div>

            <v-divider />

            <v-list nav class="pa-3" density="comfortable">
                <template v-for="item in navItems" :key="item.title">
                    <v-list-item
                        v-if="!item.soon"
                        :prepend-icon="item.icon"
                        :title="item.title"
                        :active="item.active"
                        color="primary"
                        rounded="lg"
                        class="mb-1"
                        @click="router.visit(item.href); ui.closeSidebar()"
                    />

                    <!-- Upcoming sections: visible but not navigable yet -->
                    <v-list-item
                        v-else
                        :prepend-icon="item.icon"
                        rounded="lg"
                        class="mb-1 nav-soon"
                        aria-disabled="true"
                        tabindex="-1"
                    >
                        <v-list-item-title class="text-wrap">{{ item.title }}</v-list-item-title>
                        <template #append>
                            <v-chip color="accent" variant="flat" size="small" class="font-weight-bold">Pronto</v-chip>
                        </template>
                    </v-list-item>
                </template>
            </v-list>
        </v-navigation-drawer>

        <v-app-bar flat border="b" color="surface" height="72">
            <v-app-bar-nav-icon
                v-if="!mdAndUp"
                aria-label="Abrir menú"
                @click="ui.toggleSidebar()"
            />

            <v-app-bar-title v-if="!mdAndUp" class="text-title-medium font-weight-bold">
                {{ hotel?.name }}
            </v-app-bar-title>
            <v-spacer />

            <div v-if="smAndUp" class="text-right mr-4">
                <div class="text-body-large font-weight-bold">{{ user?.name }}</div>
                <v-chip color="secondary" variant="flat" size="x-small" class="font-weight-bold">
                    {{ user?.role_label }}
                </v-chip>
            </div>

            <v-btn
                icon
                variant="text"
                :aria-label="isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                class="mr-2"
                @click="toggleTheme"
            >
                <v-icon :icon="isDark ? 'mdi-weather-sunny' : 'mdi-weather-night'" />
                <v-tooltip activator="parent" location="bottom">
                    {{ isDark ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro' }}
                </v-tooltip>
            </v-btn>

            <v-btn
                variant="outlined"
                color="primary"
                class="mr-3"
                prepend-icon="mdi-logout"
                @click="logout"
            >
                Cerrar sesión
            </v-btn>
        </v-app-bar>

        <v-main>
            <v-container class="py-6 py-md-8">
                <slot />
            </v-container>
        </v-main>

        <!-- Floating AI assistant, available in the whole panel for the front desk. -->
        <AiAssistantWidget v-if="can.access_front_desk === true" />
        <GlobalSnackbar />
        <v-snackbar
            v-model="externalNotice.visible"
            :timeout="8000"
            color="secondary"
            location="top right"
            multi-line
            data-testid="external-booking-notice"
        >
            <div class="d-flex align-center ga-3">
                <v-icon icon="mdi-bell-ring-outline" />
                <span class="text-body-large">{{ externalNotice.text }}</span>
            </div>
            <template #actions>
                <v-btn variant="text" @click="viewExternalNotice">Ver</v-btn>
                <v-btn icon="mdi-close" variant="text" aria-label="Cerrar aviso" @click="externalNotice.visible = false" />
            </template>
        </v-snackbar>
    </v-app>
</template>

<style scoped>
.nav-soon {
    cursor: default;
    pointer-events: none;
}

.min-width-0 {
    min-width: 0;
}

/* The hotel's own logo takes the place of the Hotelito icon: same height, a little wider for horizontal logos. */
.hotel-logo {
    height: 48px;
    min-width: 48px;
    max-width: 96px;
    padding: 4px;
    overflow: hidden;
}

.hotel-logo__image {
    max-width: 100%;
    max-height: 100%;
    object-fit: contain;
    border-radius: 6px;
}
</style>
