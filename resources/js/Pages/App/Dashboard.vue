<script setup>
import { computed } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import LinkBtn from '../../Components/LinkBtn.vue';
import { formatMoney } from '../../utils/format';

defineOptions({ layout: AppLayout });

const props = defineProps({
    stats: { type: Object, required: true },
    arrivals: { type: Array, required: true },
    departures: { type: Array, required: true },
});

const page = usePage();

const firstName = computed(() => page.props.auth.user.name.split(' ')[0]);
const hotelName = computed(() => page.props.auth.hotel.name);

const roomsDetail = computed(() => {
    if (props.stats.active_rooms === 0) {
        return 'Aún no has agregado habitaciones';
    }

    return [
        `${props.stats.available_rooms} disponibles`,
        `${props.stats.cleaning_rooms} en limpieza`,
        `${props.stats.maintenance_rooms} en mantenimiento`,
    ].join(' · ');
});

const guestsDetail = computed(() => {
    if (props.stats.registered_guests === 0) {
        return 'Aún no has registrado huéspedes';
    }

    return props.stats.vip_guests === 1 ? '1 es VIP' : `${props.stats.vip_guests} son VIP`;
});

const checkInsDetail = computed(() => {
    if (props.stats.check_ins_today === 0) {
        return 'Hoy no llega nadie';
    }

    return props.stats.check_ins_today === 1 ? 'Llega 1 reserva hoy' : `Llegan ${props.stats.check_ins_today} reservas hoy`;
});

const occupancyDetail = computed(() => {
    const rooms = props.stats.occupied_rooms;

    return rooms === 1 ? '1 habitación ocupada esta noche' : `${rooms} habitaciones ocupadas esta noche`;
});

const incomeDetail = computed(
    () => `Cobrado ${formatMoney(props.stats.collected_today)} · Devuelto ${formatMoney(props.stats.refunded_today)}`,
);

const kpis = computed(() => [
    {
        title: 'Habitaciones activas',
        value: String(props.stats.active_rooms),
        detail: roomsDetail.value,
        icon: 'mdi-bed-double-outline',
        color: 'primary',
    },
    {
        title: 'Check-ins hoy',
        value: String(props.stats.check_ins_today),
        detail: checkInsDetail.value,
        icon: 'mdi-login',
        color: 'secondary',
    },
    {
        title: 'Ocupación del día',
        value: `${props.stats.occupancy_percent}%`,
        detail: occupancyDetail.value,
        icon: 'mdi-chart-donut',
        color: 'accent',
    },
    {
        title: 'Ingresos de hoy',
        value: formatMoney(props.stats.income_today),
        detail: incomeDetail.value,
        icon: 'mdi-cash-multiple',
        color: 'success',
        // Long amounts need a smaller number to fit five cards in a row.
        compact: true,
    },
    {
        title: 'Huéspedes registrados',
        value: String(props.stats.registered_guests),
        detail: guestsDetail.value,
        icon: 'mdi-account-group-outline',
        color: 'info',
    },
]);

const movements = computed(() => [
    {
        title: 'Llegadas de hoy',
        icon: 'mdi-login',
        color: 'secondary',
        empty: 'No hay llegadas programadas para hoy.',
        items: props.arrivals,
    },
    {
        title: 'Salidas de hoy',
        icon: 'mdi-logout',
        color: 'primary',
        empty: 'No hay salidas programadas para hoy.',
        items: props.departures,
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
            <v-col v-for="kpi in kpis" :key="kpi.title" cols="12" sm="6" lg>
                <v-card :color="kpi.color" variant="flat" class="h-100 pa-2">
                    <v-card-item>
                        <template #prepend>
                            <v-avatar color="white" rounded="lg" size="48">
                                <v-icon :icon="kpi.icon" :color="kpi.color" size="28" />
                            </v-avatar>
                        </template>
                    </v-card-item>
                    <v-card-text>
                        <div class="font-weight-bold" :class="kpi.compact ? 'text-headline-medium' : 'text-display-small'">{{ kpi.value }}</div>
                        <div class="text-title-medium">{{ kpi.title }}</div>
                        <div v-if="kpi.detail" class="text-body-medium mt-1">{{ kpi.detail }}</div>
                    </v-card-text>
                </v-card>
            </v-col>
        </v-row>

        <v-card v-if="stats.active_rooms === 0" class="mt-8 welcome-card" variant="flat" border>
            <v-card-text class="pa-6 pa-md-8 d-flex flex-column flex-md-row align-md-center ga-6">
                <v-avatar color="primary" rounded="xl" size="72" class="flex-shrink-0">
                    <v-icon icon="mdi-flag-checkered" color="white" size="40" />
                </v-avatar>
                <div>
                    <h2 class="text-headline-small font-weight-bold mb-2">Empecemos a preparar tu hotel</h2>
                    <p class="text-body-large text-medium-emphasis mb-4">
                        El siguiente paso es dar de alta tus habitaciones, con su nombre, capacidad y tarifa.
                        En cuanto las tengas, podrás registrar reservaciones y ver todo en el calendario.
                    </p>
                    <LinkBtn href="/app/rooms" color="primary" variant="flat" size="large" prepend-icon="mdi-bed-double-outline">
                        Agregar habitaciones
                    </LinkBtn>
                </div>
            </v-card-text>
        </v-card>

        <v-card v-else class="mt-8" variant="flat" border>
            <v-card-item class="pa-6 pb-2">
                <v-card-title class="text-headline-small font-weight-bold">Llegadas y salidas de hoy</v-card-title>
                <template #append>
                    <LinkBtn href="/app/reservations" variant="tonal" color="primary" prepend-icon="mdi-calendar-month-outline">
                        Ver calendario
                    </LinkBtn>
                </template>
            </v-card-item>
            <v-card-text class="px-6 pb-6">
                <v-row>
                    <v-col v-for="group in movements" :key="group.title" cols="12" md="6">
                        <h3 class="text-title-medium font-weight-bold mb-2">
                            <v-icon :icon="group.icon" :color="group.color" class="mr-1" />
                            {{ group.title }} ({{ group.items.length }})
                        </h3>
                        <p v-if="group.items.length === 0" class="text-body-large text-medium-emphasis">
                            {{ group.empty }}
                        </p>
                        <v-list v-else lines="two" class="pa-0" bg-color="transparent">
                            <v-list-item
                                v-for="reservation in group.items"
                                :key="reservation.id"
                                class="px-0"
                                :title="reservation.guest?.full_name"
                                :subtitle="`Habitación ${reservation.room?.name} · ${reservation.code}`"
                                @click="router.visit('/app/reservations')"
                            >
                                <template #append>
                                    <v-chip :color="reservation.status_color" variant="flat" size="small" class="font-weight-bold">
                                        {{ reservation.status_label }}
                                    </v-chip>
                                </template>
                            </v-list-item>
                        </v-list>
                    </v-col>
                </v-row>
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
