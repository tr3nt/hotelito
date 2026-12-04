<script setup>
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { usePermissions } from '../utils/permissions';

defineProps({
    current: { type: String, required: true },
});

const can = usePermissions();

// The spaces for events live here too, but only who manages rooms (owners and managers) sees their tabs.
const sections = computed(() => [
    { value: 'rooms', title: 'Habitaciones', icon: 'mdi-bed-double-outline', href: '/app/rooms' },
    { value: 'room-types', title: 'Tipos de habitación', icon: 'mdi-shape-outline', href: '/app/room-types' },
    { value: 'seasonal-rates', title: 'Temporadas', icon: 'mdi-calendar-star', href: '/app/seasonal-rates' },
    { value: 'spaces', title: 'Espacios', icon: 'mdi-domain', href: '/app/spaces', visible: can.value.manage_rooms === true },
    { value: 'space-types', title: 'Tipos de espacio', icon: 'mdi-shape-plus-outline', href: '/app/space-types', visible: can.value.manage_rooms === true },
].filter((section) => section.visible !== false));
</script>

<template>
    <v-tabs
        :model-value="current"
        color="primary"
        align-tabs="start"
        class="mb-6 border-b"
        aria-label="Secciones de habitaciones"
    >
        <v-tab
            v-for="section in sections"
            :key="section.value"
            :value="section.value"
            :href="section.href"
            :prepend-icon="section.icon"
            class="text-title-medium"
            @click.prevent="router.visit(section.href)"
        >
            {{ section.title }}
        </v-tab>
    </v-tabs>
</template>
