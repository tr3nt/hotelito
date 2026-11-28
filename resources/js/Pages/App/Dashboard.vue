<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';

defineOptions({ layout: AppLayout });

const props = defineProps({
    stats: { type: Object, required: true },
});

const page = usePage();

const firstName = computed(() => page.props.auth.user.name.split(' ')[0]);
const hotelName = computed(() => page.props.auth.hotel.name);

const kpis = computed(() => [
    {
        title: 'Habitaciones activas',
        value: String(props.stats.active_rooms),
        icon: 'mdi-bed-double-outline',
        color: 'primary',
    },
    {
        title: 'Check-ins hoy',
        value: String(props.stats.check_ins_today),
        icon: 'mdi-login',
        color: 'secondary',
    },
    {
        title: 'Ocupación del día',
        value: `${props.stats.occupancy_percent}%`,
        icon: 'mdi-chart-donut',
        color: 'accent',
    },
    {
        title: 'Huéspedes registrados',
        value: String(props.stats.registered_guests),
        icon: 'mdi-account-group-outline',
        color: 'info',
    },
]);
</script>

<template>
    <Head title="Inicio" />

    <div>
        <h1 class="text-headline-large font-weight-bold mb-1">¡Hola, {{ firstName }}!</h1>
        <p class="text-title-large font-weight-regular text-medium-emphasis mb-8">
            Te damos la bienvenida a {{ hotelName }}
        </p>

        <v-row>
            <v-col v-for="kpi in kpis" :key="kpi.title" cols="12" sm="6" lg="3">
                <v-card :color="kpi.color" variant="flat" class="h-100 pa-2">
                    <v-card-item>
                        <template #prepend>
                            <v-avatar color="white" rounded="lg" size="48">
                                <v-icon :icon="kpi.icon" :color="kpi.color" size="28" />
                            </v-avatar>
                        </template>
                    </v-card-item>
                    <v-card-text>
                        <div class="text-display-small font-weight-bold">{{ kpi.value }}</div>
                        <div class="text-title-medium">{{ kpi.title }}</div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-card class="mt-8 welcome-card" variant="flat" border>
            <v-card-text class="pa-6 pa-md-8 d-flex flex-column flex-md-row align-md-center ga-6">
                <v-avatar color="primary" rounded="xl" size="72" class="flex-shrink-0">
                    <v-icon icon="mdi-flag-checkered" color="white" size="40" />
                </v-avatar>
                <div>
                    <h2 class="text-headline-small font-weight-bold mb-2">Empecemos a preparar tu hotel</h2>
                    <p class="text-body-large text-medium-emphasis">
                        El siguiente paso es dar de alta tus habitaciones, con su nombre, capacidad y tarifa.
                        En cuanto las tengas, podrás registrar reservaciones y ver todo en el calendario.
                    </p>
                </div>
            </v-card-text>
        </v-card>
    </div>
</template>

<style scoped>
.welcome-card {
    background: linear-gradient(
        135deg,
        rgba(var(--v-theme-accent), 0.1) 0%,
        rgb(var(--v-theme-surface)) 55%,
        rgba(var(--v-theme-secondary), 0.12) 100%
    );
}
</style>
