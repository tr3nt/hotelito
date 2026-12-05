<script setup>
// HotelITo logo mark: a colonial arch (Pueblo Mágico) with a lit door. Colors follow the Vuetify theme.
defineProps({
    size: { type: [Number, String], default: 40 },
});
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 64 64"
        :width="size"
        :height="size"
        aria-hidden="true"
        focusable="false"
    >
        <rect width="64" height="64" rx="16" style="fill: rgb(var(--v-theme-primary))" />
        <path d="M16 52V30a16 16 0 0 1 32 0v22z" style="fill: rgb(var(--v-theme-surface))" />
        <path d="M25 52V35a7 7 0 0 1 14 0v17z" style="fill: rgb(var(--v-theme-secondary))" />
        <circle cx="32" cy="22" r="3.5" style="fill: rgb(var(--v-theme-accent))" />
        <rect x="11" y="52" width="42" height="4.5" rx="2.25" style="fill: rgb(var(--v-theme-surface))" />
    </svg>
</template>
