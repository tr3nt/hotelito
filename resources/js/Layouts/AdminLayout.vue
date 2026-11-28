<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useDisplay } from 'vuetify';
import BrandMark from '../Components/BrandMark.vue';
import GlobalSnackbar from '../Components/GlobalSnackbar.vue';
import { useUiStore } from '../Stores/ui';

const page = usePage();
const ui = useUiStore();
const { mdAndUp, smAndUp } = useDisplay();

const user = computed(() => page.props.auth.user);

const navItems = computed(() => [
    {
        title: 'Resumen',
        icon: 'mdi-view-dashboard-outline',
        href: '/admin/dashboard',
        active: page.url.startsWith('/admin/dashboard'),
    },
    {
        title: 'Hoteles',
        icon: 'mdi-domain',
        href: '/admin/hotels',
        active: page.url.startsWith('/admin/hotels'),
    },
]);

function logout() {
    router.post('/logout');
}
</script>

<template>
    <v-app>
        <!-- A deep teal bar and the "Superadmin" chip make it obvious this is the platform panel, not a hotel. -->
        <v-app-bar flat color="platform" height="72">
            <v-app-bar-nav-icon v-if="!mdAndUp" aria-label="Abrir menú" @click="ui.toggleSidebar()" />
            <div class="d-flex align-center ga-3 ml-2 ml-md-4">
                <BrandMark :size="40" />
                <span class="text-title-large font-weight-bold" aria-label="Hotelito">
                    <span aria-hidden="true">Hotel<span class="font-weight-black text-platform-accent">IT</span>o</span>
                </span>
                <v-chip color="white" variant="flat" size="small" class="font-weight-bold text-platform" prepend-icon="mdi-shield-crown-outline">
                    Superadmin
                </v-chip>
            </div>
            <v-spacer />
            <div v-if="smAndUp" class="text-right mr-4">
                <div class="text-body-large font-weight-bold">{{ user?.name }}</div>
                <div class="text-body-medium">Administración de la plataforma</div>
            </div>
            <v-btn variant="outlined" class="mr-3" prepend-icon="mdi-logout" @click="logout">Cerrar sesión</v-btn>
        </v-app-bar>

        <v-navigation-drawer
            :model-value="mdAndUp || ui.sidebarOpen"
            :permanent="mdAndUp"
            :temporary="!mdAndUp"
            width="260"
            border="e"
            aria-label="Menú de la plataforma"
            @update:model-value="ui.sidebarOpen = $event"
        >
            <v-list nav class="pa-3" density="comfortable">
                <v-list-item
                    v-for="item in navItems"
                    :key="item.title"
                    :prepend-icon="item.icon"
                    :title="item.title"
                    :active="item.active"
                    color="platform"
                    rounded="lg"
                    class="mb-1"
                    @click="router.visit(item.href); ui.closeSidebar()"
                />
            </v-list>
        </v-navigation-drawer>

        <v-main>
            <v-container class="py-6 py-md-8">
                <slot />
            </v-container>
        </v-main>

        <GlobalSnackbar />
    </v-app>
</template>
