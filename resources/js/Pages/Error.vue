<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import PublicLayout from '../Layouts/PublicLayout.vue';
import BrandLogo from '../Components/BrandLogo.vue';
import LinkBtn from '../Components/LinkBtn.vue';

defineOptions({ layout: PublicLayout });

const props = defineProps({
    status: { type: Number, required: true },
});

// Friendly copy for each error. Anything else is shown as an unexpected problem.
const messages = {
    403: {
        title: 'Sin permiso',
        text: 'No tienes permiso para acceder a esta sección.',
        icon: 'mdi-lock-outline',
        color: 'accent',
    },
    404: {
        title: 'Página no encontrada',
        text: 'No encontramos la página que buscas.',
        icon: 'mdi-compass-off-outline',
        color: 'secondary',
    },
    419: {
        title: 'Sesión expirada',
        text: 'Tu sesión expiró por inactividad. Recarga la página para continuar.',
        icon: 'mdi-timer-sand',
        color: 'info',
    },
    500: {
        title: 'Algo no salió bien',
        text: 'Ocurrió un problema inesperado. Intenta de nuevo en unos momentos.',
        icon: 'mdi-alert-circle-outline',
        color: 'error',
    },
    503: {
        title: 'Mantenimiento breve',
        text: 'Hotelito está en mantenimiento breve. Volvemos enseguida.',
        icon: 'mdi-tools',
        color: 'secondary',
    },
};

const page = usePage();
const error = computed(() => messages[props.status] ?? messages[500]);

// Signed-in people go back to their panel; everybody else to the public page. Pages that fail before the session
// starts (a route that does not exist) carry no user, so they go to the public page too.
const homeUrl = computed(() => (page.props.auth?.user ? '/app' : '/'));

function reload() {
    window.location.reload();
}
</script>

<template>
    <Head :title="error.title" />
    <v-main class="error-page d-flex align-center">
        <v-container class="py-8">
            <v-row justify="center">
                <v-col cols="12" sm="10" md="7" lg="6" xl="5">
                    <div class="text-center mb-6">
                        <BrandLogo size="large" />
                    </div>
                    <v-card elevation="10" class="overflow-hidden">
                        <div class="accent-bar" aria-hidden="true" />
                        <v-card-text class="pa-6 pa-sm-10 text-center">
                            <v-avatar :color="error.color" variant="tonal" size="96" class="mb-4">
                                <v-icon :icon="error.icon" size="52" aria-hidden="true" />
                            </v-avatar>
                            <p class="text-title-large font-weight-bold text-primary mb-1" aria-hidden="true">
                                Error {{ status }}
                            </p>
                            <h1 class="text-headline-medium font-weight-bold mb-3">{{ error.title }}</h1>
                            <p class="text-body-large text-medium-emphasis mb-8" role="alert">{{ error.text }}</p>
                            <div class="d-flex flex-column flex-sm-row justify-center ga-3">
                                <LinkBtn :href="homeUrl" color="primary" variant="flat" size="x-large" prepend-icon="mdi-home-outline">
                                    Volver al inicio
                                </LinkBtn>
                                <v-btn
                                    v-if="status === 419"
                                    color="primary"
                                    variant="outlined"
                                    size="x-large"
                                    prepend-icon="mdi-refresh"
                                    @click="reload"
                                >
                                    Recargar página
                                </v-btn>
                            </div>
                        </v-card-text>
                    </v-card>
                </v-col>
            </v-row>
        </v-container>
    </v-main>
</template>

<style scoped>
.error-page {
    min-height: 100vh;
    background:
        radial-gradient(circle at 8% 12%, rgba(var(--v-theme-accent), 0.18), transparent 40%),
        radial-gradient(circle at 92% 88%, rgba(var(--v-theme-secondary), 0.18), transparent 45%),
        linear-gradient(135deg, rgba(var(--v-theme-primary), 0.08) 0%, rgb(var(--v-theme-background)) 55%, rgba(var(--v-theme-secondary), 0.08) 100%);
}

.accent-bar {
    height: 8px;
    background: linear-gradient(
        90deg,
        rgb(var(--v-theme-primary)) 0%,
        rgb(var(--v-theme-accent)) 50%,
        rgb(var(--v-theme-secondary)) 100%
    );
}
</style>
