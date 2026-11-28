<script setup>
import { router } from '@inertiajs/vue3';

defineProps({
    current: { type: String, required: true },
});

const sections = [
    { value: 'rooms', title: 'Habitaciones', icon: 'mdi-bed-double-outline', href: '/app/rooms' },
    { value: 'room-types', title: 'Tipos de habitación', icon: 'mdi-shape-outline', href: '/app/room-types' },
    { value: 'seasonal-rates', title: 'Temporadas', icon: 'mdi-calendar-star', href: '/app/seasonal-rates' },
];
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
