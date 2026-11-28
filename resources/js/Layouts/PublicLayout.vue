<script setup>
import GlobalSnackbar from '../Components/GlobalSnackbar.vue';
</script>

<template>
    <v-app>
        <slot />
        <GlobalSnackbar />
    </v-app>
</template>
