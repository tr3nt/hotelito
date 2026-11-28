<script setup>
import { watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { storeToRefs } from 'pinia';
import { useNotificationStore } from '../Stores/notification';

const notifications = useNotificationStore();
const { visible, message, color, icon, timeout, key } = storeToRefs(notifications);

// Show Laravel flash messages (session `success` / `error`) shared by Inertia on every response.
const page = usePage();

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.error) {
            notifications.error(flash.error);
        } else if (flash?.success) {
            notifications.success(flash.success);
        }
    },
    { immediate: true },
);
</script>

<template>
    <v-snackbar
        :key="key"
        v-model="visible"
        :color="color"
        :timeout="timeout"
        location="bottom"
        multi-line
        elevation="6"
    >
        <div class="d-flex align-center ga-3">
            <v-icon :icon="icon" />
            <span class="text-body-large">{{ message }}</span>
        </div>

        <template #actions>
            <v-btn variant="text" @click="notifications.close()">Entendido</v-btn>
        </template>
    </v-snackbar>
</template>
